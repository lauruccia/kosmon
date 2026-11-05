<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\GiftCardSetting;
use App\Models\User;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardSettings;
use App\Services\GiftCards\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report delle gift card e opzioni: vendite, guadagni, premi, con filtri e
 * date, e il dettaglio tracciabile di ogni acquisto.
 *
 * Qui si legge soltanto (e si cambiano le opzioni): nessuna cifra viene
 * ricalcolata a parte, tutto viene dalla foto salvata sull'acquisto al momento
 * della consegna. MAI il codice della card: ne' a video ne' nel CSV.
 */
class GiftCardReportController extends Controller
{
    private const PER_PAGINA = 50;

    public function report(Request $request): View
    {
        $this->autorizza($request);

        $f = $this->filtri($request);

        $riepilogo = $this->riepilogo($this->query($f));

        $ordini = $this->query($f)
            ->with(['product', 'order.buyerUser'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGINA)
            ->withQueryString();

        return view('admin.giftcards-report', [
            'pageTitle' => 'Gift card · Report',
            'activeNav' => 'admin-giftcards',
            'f'         => $f,
            'r'         => $riepilogo,
            'ordini'    => $ordini,
            'carte'     => GiftCardProduct::query()->orderBy('external_code')->get(['id', 'external_code', 'texts']),
            'scorciatoie' => $this->scorciatoie(),
            'queryCsv'  => array_filter($f, fn ($v) => $v !== null && $v !== ''),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $this->autorizza($request);

        $f = $this->filtri($request);
        $query = $this->query($f);

        AuditLog::create([
            'actor_user_id'  => $request->user()->id,
            'event'          => 'giftcard.report_exported',
            'auditable_type' => GiftCardOrder::class,
            'auditable_id'   => null,
            'ip_address'     => $request->ip(),
            'context'        => ['filters' => array_filter($f, fn ($v) => $v !== null && $v !== ''), 'rows' => (clone $query)->count()],
        ]);

        $nome = 'gift-card-report-' . $f['da'] . '_' . $f['a'] . '.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM per Excel

            $e = fn (?int $c) => $c === null ? '' : number_format($c / 100, 2, ',', '');

            fputcsv($out, [
                'Data', 'Ora', 'Acquisto KMoney', 'Ordine fornitore', 'Gruppo fornitore', 'Cliente', 'Email cliente',
                'Card', 'Codice prodotto', 'Tipo', 'Stato', 'Valore nominale EUR', 'KY incassati', 'Costo EUR',
                'Sconto EUR', 'Premi guadagnati EUR', 'Premi usati EUR', 'Margine EUR', 'Tipo margine',
                'Tipo IVA', 'Aliquota IVA %', 'IVA contenuta EUR', 'Consegnata il', 'Rimborsata il',
            ], ';');

            $query->with(['product', 'order.buyerUser'])->orderBy('id')->chunkById(500, function ($righe) use ($out, $e): void {
                foreach ($righe as $o) {
                    $sconto = $o->cost_cents !== null && $o->status === GiftCardOrder::STATUS_COMPLETED
                        ? (int) $o->amount_cents - (int) $o->cost_cents : null;

                    fputcsv($out, [
                        $o->created_at->format('d/m/Y'), $o->created_at->format('H:i'),
                        $o->uuid, $o->external_order_number, $o->providerGroup(),
                        $o->order?->buyerUser?->name, $o->order?->buyerUser?->email,
                        $o->product?->name(), $o->product?->external_code,
                        $o->product?->value_is_variable ? 'variabile' : 'fisso', $o->status,
                        $e((int) $o->amount_cents), ky_format((int) $o->ky_charged_cents), $e($o->cost_cents),
                        $e($sconto), $e($o->reward_earned_cents), $e($o->reward_used_cents), $e($o->marginCents()),
                        $o->margin_type, $o->vat_type, $o->vat_rate_bp !== null ? number_format($o->vat_rate_bp / 100, 2, ',', '') : '',
                        $e($o->status === GiftCardOrder::STATUS_COMPLETED ? $o->vatIncludedCents() : null),
                        $o->completed_at?->format('d/m/Y H:i'), $o->refunded_at?->format('d/m/Y H:i'),
                    ], ';');
                }
            });

            fclose($out);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Il dettaglio di un acquisto: tutte le cifre e la cronologia degli eventi. */
    public function order(Request $request, GiftCardOrder $giftCardOrder): View
    {
        $this->autorizza($request);

        $giftCardOrder->load(['product.provider', 'provider', 'order.buyerUser', 'order.company']);

        $eventi = AuditLog::query()
            ->with('actor')
            ->where('auditable_type', GiftCardOrder::class)
            ->where('auditable_id', $giftCardOrder->id)
            ->orderBy('id')
            ->get();

        return view('admin.giftcards-order', [
            'pageTitle' => 'Gift card · Acquisto',
            'activeNav' => 'admin-giftcards',
            'gc'        => $giftCardOrder,
            'eventi'    => $eventi,
        ]);
    }

    // ── Opzioni ──────────────────────────────────────────────────────────

    public function settings(Request $request, GiftCardDrivers $drivers): View
    {
        $this->autorizza($request);

        $storico = AuditLog::query()
            ->with('actor')
            ->where('event', 'giftcard.setting_changed')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $venditoreId = config('giftcards.seller_company_id');

        return view('admin.giftcards-settings', [
            'pageTitle'  => 'Gift card · Opzioni',
            'activeNav'  => 'admin-giftcards',
            'storico'    => $storico,
            'venditore'  => $venditoreId ? \App\Models\Company::query()->find($venditoreId) : null,
            'fornitori'  => collect($drivers->keys())->map(function ($k) use ($drivers) {
                $d = $drivers->driver($k);

                return ['key' => $k, 'label' => (string) config("giftcards.providers.{$k}.label", $k), 'env' => $d->environment(), 'ok' => $d->isConfigured()];
            }),
            'tabellaOk'  => $this->tabellaOpzioniEsiste(),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->autorizza($request);

        if (! $this->tabellaOpzioniEsiste()) {
            return back()->with('portal_error', 'La tabella delle opzioni non esiste ancora: esegui prima lo script SQL «gift_card_opzioni».');
        }

        $nuoveEuro = trim(str_replace(',', '.', (string) $request->input('low_balance_eur')));
        $input = [
            GiftCardSettings::USE_REWARDS       => $request->boolean('use_rewards'),
            GiftCardSettings::LOW_BALANCE_CENTS => $nuoveEuro === '' ? '' : (preg_match('/^\d+(\.\d{1,2})?$/', $nuoveEuro) ? Money::scaled($nuoveEuro) : 'x'),
            GiftCardSettings::QUIET_MINUTES     => trim((string) $request->input('quiet_minutes')),
            GiftCardSettings::RECONCILE_DAYS    => trim((string) $request->input('reconcile_days')),
        ];

        // Accendere i premi muove soldi veri (meno euro escono, ma i premi si
        // consumano): serve una conferma esplicita.
        if ($input[GiftCardSettings::USE_REWARDS] && ! GiftCardSettings::useRewards() && ! $request->boolean('conferma_premi')) {
            return back()->withInput()->with('portal_error', 'Per usare i premi nei nuovi acquisti spunta la conferma.');
        }

        $cambiate = [];
        $errori = [];
        $etichette = [
            GiftCardSettings::USE_REWARDS => 'Usa i premi', GiftCardSettings::LOW_BALANCE_CENTS => 'Soglia saldo basso',
            GiftCardSettings::QUIET_MINUTES => 'Silenzio fra avvisi', GiftCardSettings::RECONCILE_DAYS => 'Giorni di riconciliazione',
        ];

        foreach ($input as $chiave => $valore) {
            try {
                if ($valore === '' || $valore === 'x') {
                    throw new InvalidArgumentException('Valore non valido.');
                }

                if (GiftCardSettings::set($chiave, $valore, $request->user(), $request->ip())) {
                    $cambiate[] = $etichette[$chiave];
                }
            } catch (InvalidArgumentException $e) {
                $errori[] = $etichette[$chiave] . ': ' . $e->getMessage();
            }
        }

        if ($errori !== []) {
            Log::info('giftcard.settings.rejected', ['by' => $request->user()->id, 'errors' => $errori]);

            return back()->withInput()->with('portal_error', implode(' ', $errori));
        }

        return back()->with('portal_success', $cambiate === [] ? 'Nessuna modifica.' : 'Opzioni salvate: ' . implode(', ', $cambiate) . '.');
    }

    // ── Dettagli ─────────────────────────────────────────────────────────

    /**
     * @return array{da: string, a: string, stato: string, card: ?int, margine: string, iva: string, q: string}
     */
    private function filtri(Request $request): array
    {
        $data = function (string $nome, string $default): string {
            $v = trim((string) request()->query($nome, ''));

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && Carbon::hasFormat($v, 'Y-m-d') ? $v : $default;
        };

        $da = $data('da', now()->startOfMonth()->toDateString());
        $a  = $data('a', now()->toDateString());

        if ($a < $da) {
            [$da, $a] = [$a, $da];
        }

        $stato = (string) $request->query('stato', 'tutti');
        $margine = (string) $request->query('margine', '');
        $iva = strtoupper((string) $request->query('iva', ''));

        return [
            'da'      => $da,
            'a'       => $a,
            'stato'   => in_array($stato, ['tutti', 'consegnate', 'aperte', 'rimborsate'], true) ? $stato : 'tutti',
            'card'    => $request->filled('card') ? (int) $request->query('card') : null,
            'margine' => in_array($margine, ['discount', 'reward'], true) ? $margine : '',
            'iva'     => in_array($iva, ['SPV', 'MPV'], true) ? $iva : '',
            'q'       => mb_substr(trim((string) $request->query('q', '')), 0, 80),
        ];
    }

    /** @param array<string, mixed> $f */
    private function query(array $f): Builder
    {
        return GiftCardOrder::query()
            ->where('created_at', '>=', $f['da'] . ' 00:00:00')
            ->where('created_at', '<=', $f['a'] . ' 23:59:59')
            ->when($f['stato'] === 'consegnate', fn ($q) => $q->where('status', GiftCardOrder::STATUS_COMPLETED))
            ->when($f['stato'] === 'rimborsate', fn ($q) => $q->where('status', GiftCardOrder::STATUS_REFUNDED))
            ->when($f['stato'] === 'aperte', fn ($q) => $q->whereIn('status', [GiftCardOrder::STATUS_PENDING, GiftCardOrder::STATUS_RESERVED, GiftCardOrder::STATUS_FAILED]))
            ->when($f['card'], fn ($q, $id) => $q->where('product_id', $id))
            ->when($f['margine'] !== '', fn ($q) => $q->where('margin_type', $f['margine']))
            ->when($f['iva'] !== '', fn ($q) => $q->where('vat_type', $f['iva']))
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $f['q']) . '%';
                $q->where(function ($w) use ($like, $f) {
                    $w->where('external_order_number', 'like', $like)
                        ->orWhereHas('order.buyerUser', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like));

                    if (preg_match('/^[0-9a-f]{4,8}$/i', $f['q'])) {
                        $w->orWhereHas('order', fn ($o) => $o->where('uuid', 'like', strtolower($f['q']) . '%'));
                    }
                });
            });
    }

    /**
     * Tutti i totali in un solo passaggio sulle righe filtrate.
     *
     * @return array<string, mixed>
     */
    private function riepilogo(Builder $query): array
    {
        $t = [
            'consegnate' => 0, 'nominale' => 0, 'ky' => 0, 'costo' => 0, 'sconto' => 0,
            'premi' => 0, 'premi_usati' => 0, 'margine' => 0, 'iva' => 0,
            'rimborsate' => 0, 'ky_rimborsati' => 0, 'aperte' => 0, 'ky_aperti' => 0, 'totale' => 0,
        ];
        $giorni = [];
        $carte  = [];
        $iva    = [];
        $tipi   = [];

        $query->with('product')->chunkById(500, function ($righe) use (&$t, &$giorni, &$carte, &$iva, &$tipi): void {
            foreach ($righe as $o) {
                $t['totale']++;

                if ($o->status === GiftCardOrder::STATUS_REFUNDED) {
                    $t['rimborsate']++;
                    $t['ky_rimborsati'] += (int) $o->ky_charged_cents;

                    continue;
                }

                if ($o->status !== GiftCardOrder::STATUS_COMPLETED) {
                    $t['aperte']++;
                    $t['ky_aperti'] += (int) $o->ky_charged_cents;

                    continue;
                }

                $nom = (int) $o->amount_cents;
                $costo = (int) $o->cost_cents;
                $sconto = $o->cost_cents !== null ? $nom - $costo : 0;
                $premi = (int) $o->reward_earned_cents;
                $margine = (int) $o->marginCents();
                $ivaC = $o->vatIncludedCents();

                $t['consegnate']++;
                $t['nominale'] += $nom;
                $t['ky'] += (int) $o->ky_charged_cents;
                $t['costo'] += $costo;
                $t['sconto'] += $sconto;
                $t['premi'] += $premi;
                $t['premi_usati'] += (int) $o->reward_used_cents;
                $t['margine'] += $margine;
                $t['iva'] += $ivaC;

                $riga = fn (array $r) => [
                    'n' => ($r['n'] ?? 0) + 1, 'nominale' => ($r['nominale'] ?? 0) + $nom, 'ky' => ($r['ky'] ?? 0) + (int) $o->ky_charged_cents,
                    'costo' => ($r['costo'] ?? 0) + $costo, 'premi' => ($r['premi'] ?? 0) + $premi,
                    'margine' => ($r['margine'] ?? 0) + $margine, 'iva' => ($r['iva'] ?? 0) + $ivaC,
                ];

                $g = $o->created_at->format('Y-m-d');
                $giorni[$g] = $riga($giorni[$g] ?? []);

                $c = (int) $o->product_id;
                $carte[$c] = $riga($carte[$c] ?? []) + ['nome' => $o->product?->name() ?? '—', 'codice' => $o->product?->external_code];

                $v = ($o->vat_type ?: '—') . '|' . (int) $o->vat_rate_bp;
                $iva[$v] = $riga($iva[$v] ?? []) + ['tipo' => $o->vat_type ?: '—', 'aliquota' => (int) $o->vat_rate_bp];

                $m = $o->margin_type ?: '—';
                $tipi[$m] = $riga($tipi[$m] ?? []);
            }
        });

        ksort($giorni);
        uasort($carte, fn ($a, $b) => $b['margine'] <=> $a['margine']);

        return ['t' => $t, 'giorni' => $giorni, 'carte' => $carte, 'iva' => $iva, 'tipi' => $tipi];
    }

    /** @return array<string, array{da: string, a: string}> */
    private function scorciatoie(): array
    {
        $oggi = now();

        return [
            'Oggi'          => ['da' => $oggi->toDateString(), 'a' => $oggi->toDateString()],
            'Ultimi 7 giorni' => ['da' => $oggi->copy()->subDays(6)->toDateString(), 'a' => $oggi->toDateString()],
            'Questo mese'   => ['da' => $oggi->copy()->startOfMonth()->toDateString(), 'a' => $oggi->toDateString()],
            'Mese scorso'   => ['da' => $oggi->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'a' => $oggi->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'Quest\'anno'   => ['da' => $oggi->copy()->startOfYear()->toDateString(), 'a' => $oggi->toDateString()],
        ];
    }

    private function tabellaOpzioniEsiste(): bool
    {
        try {
            GiftCardSetting::query()->limit(1)->get();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function autorizza(Request $request): void
    {
        abort_unless($request->user()?->hasFullBackofficeAccess(), 403);
    }
}

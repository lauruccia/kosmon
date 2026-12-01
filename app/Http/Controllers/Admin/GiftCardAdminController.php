<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseLimits;
use App\Services\GiftCards\GiftCardPurchaseService;
use App\Services\GiftCards\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Il pannello delle gift card: cosa c'e' in catalogo, cosa e' in vendita,
 * quanti euro restano presso il fornitore e come stanno andando gli acquisti.
 *
 * E' l'unico posto da cui una card entra o esce dallo shop: sul server di
 * produzione non c'e' artisan, quindi tutto cio' che prima si faceva da riga
 * di comando (sincronizzare, pubblicare) sta qui. Pubblicare, ritirare e
 * riprovare passano dagli stessi servizi usati dal resto del sistema: qui non
 * c'e' nessuna regola in piu' e nessuna in meno.
 */
class GiftCardAdminController extends Controller
{
    private const PER_PAGINA = 40;

    public function __construct(
        private readonly GiftCardDrivers $drivers,
        private readonly GiftCardPublisher $publisher,
    ) {
    }

    public function index(Request $request): View
    {
        $this->autorizza($request);

        $stato = (string) $request->query('stato', 'draft');
        $q     = trim((string) $request->query('q', ''));

        // Un fornitore alla volta per ambiente: si mostrano solo le card
        // dell'ambiente con cui il server gira adesso. Le altre (es. quelle
        // della sandbox, dopo il passaggio alla produzione) non si possono
        // pubblicare e vanno solo contate.
        $fornitori = [];
        $idAmbienteAttuale = [];
        $nascoste = 0;

        foreach ($this->drivers->keys() as $chiave) {
            $driver = $this->drivers->driver($chiave);
            $env    = $driver->environment();

            $riga = GiftCardProvider::query()->where('key', $chiave)->where('environment', $env)->first();
            if ($riga) {
                $idAmbienteAttuale[] = $riga->id;
            }

            $nascoste += GiftCardProduct::query()
                ->whereHas('provider', fn ($p) => $p->where('key', $chiave)->where('environment', '!=', $env))
                ->count();

            $fornitori[] = [
                'key'        => $chiave,
                'label'      => (string) config("giftcards.providers.{$chiave}.label", $chiave),
                'env'        => $env,
                'configured' => $driver->isConfigured(),
                'row'        => $riga,
                'saldo'      => $this->saldo($chiave, $riga, $request->boolean('aggiorna')),
            ];
        }

        $prodotti = GiftCardProduct::query()
            ->with('provider')
            ->whereIn('provider_id', $idAmbienteAttuale)
            ->when(in_array($stato, [GiftCardProduct::STATUS_DRAFT, GiftCardProduct::STATUS_PUBLISHED, GiftCardProduct::STATUS_UNAVAILABLE], true), fn ($qq) => $qq->where('status', $stato))
            ->when($q !== '', function ($qq) use ($q) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
                $qq->where(fn ($w) => $w->where('external_code', 'like', $like)->orWhere('texts', 'like', $like));
            })
            ->orderBy('external_code')
            ->paginate(self::PER_PAGINA)
            ->withQueryString();

        $conteggi = GiftCardProduct::query()
            ->whereIn('provider_id', $idAmbienteAttuale)
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $aperti = GiftCardOrder::query()
            ->whereIn('status', [GiftCardOrder::STATUS_AWAITING_PAYMENT, GiftCardOrder::STATUS_PENDING, GiftCardOrder::STATUS_RESERVED, GiftCardOrder::STATUS_FAILED])
            ->count();

        $ordini = GiftCardOrder::query()
            ->with(['product', 'order.buyerUser'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Contabilita' del mese: per tipo di IVA, solo le card consegnate.
        $contabilita = GiftCardOrder::query()
            ->where('status', GiftCardOrder::STATUS_COMPLETED)
            ->where('completed_at', '>=', now()->startOfMonth())
            ->get()
            ->groupBy(fn (GiftCardOrder $o) => ($o->vat_type ?: '—') . '|' . (int) $o->vat_rate_bp)
            ->map(fn ($righe, $k) => [
                'vat_type' => explode('|', $k)[0],
                'vat_rate' => (int) explode('|', $k)[1],
                'n'        => $righe->count(),
                'venduto'  => (int) $righe->sum('amount_cents'),
                'ky'       => (int) $righe->sum('ky_charged_cents'),
                'costo'    => (int) $righe->sum(fn ($o) => (int) $o->cost_cents),
                'premi'    => (int) $righe->sum(fn ($o) => (int) $o->reward_earned_cents),
                'margine'  => (int) $righe->sum(fn ($o) => (int) $o->marginCents()),
                'iva'      => (int) $righe->sum(fn (GiftCardOrder $o) => $o->vatIncludedCents()),
            ])
            ->values();

        return view('admin.giftcards', [
            'contabilita'     => $contabilita,
            'pageTitle'       => 'Gift card',
            'activeNav'       => 'admin-giftcards',
            'fornitori'       => $fornitori,
            'prodotti'        => $prodotti,
            'stato'           => $stato,
            'q'               => $q,
            'conteggi'        => $conteggi,
            'aperti'          => $aperti,
            'ordini'          => $ordini,
            'nascoste'        => $nascoste,
            'categorie'       => ListingCategory::query()->where('is_active', true)->whereNull('parent_id')->orderBy('name')->get(['slug', 'name']),
            'categoriaFissa'  => (string) config('giftcards.category_slug'),
        ]);
    }

    public function sync(Request $request): RedirectResponse
    {
        $this->autorizza($request);

        $messaggi = [];
        $errori   = [];

        foreach ($this->drivers->keys() as $chiave) {
            try {
                $r = app(GiftCardCatalogSync::class)->run($this->drivers->driver($chiave));
                $messaggi[] = "{$chiave}: {$r['total']} card nel catalogo, {$r['created']} nuove (in bozza), {$r['unavailable']} non più disponibili, {$r['repriced']} schede riprezzate.";
            } catch (GiftCardDriverException|RuntimeException $e) {
                $errori[] = "{$chiave}: " . $e->getMessage();
            }
        }

        $risposta = back();

        if ($messaggi) {
            $risposta->with('portal_success', implode(' ', $messaggi));
        }

        if ($errori) {
            $risposta->with('portal_error', 'Sincronizzazione non riuscita — ' . implode(' ', $errori));
        }

        return $risposta;
    }

    public function publish(Request $request, GiftCardProduct $product): RedirectResponse
    {
        $this->autorizza($request);

        try {
            $listing = $this->publisher->publish($product, $request->user(), $this->categoria($request));
        } catch (RuntimeException|GiftCardDriverException $e) {
            return back()->with('portal_error', $e->getMessage());
        }

        return back()->with('portal_success', '«' . $product->name() . '» è in vendita nello shop (' . ky_format((int) $listing->price_ky) . ' KY).');
    }

    public function publishAll(Request $request): RedirectResponse
    {
        $this->autorizza($request);

        $request->validate(['conferma' => ['accepted']], ['conferma.accepted' => 'Spunta la conferma per pubblicare tutte le bozze.']);

        $categoria = $this->categoria($request);
        $fatte     = 0;
        $saltate   = [];

        $bozze = GiftCardProduct::query()
            ->with('provider')
            ->where('status', GiftCardProduct::STATUS_DRAFT)
            ->whereHas('provider', function ($p) {
                $p->where(function ($w) {
                    foreach ($this->drivers->keys() as $chiave) {
                        $w->orWhere(fn ($x) => $x->where('key', $chiave)->where('environment', $this->drivers->driver($chiave)->environment()));
                    }
                });
            })
            ->orderBy('external_code')
            ->get();

        foreach ($bozze as $bozza) {
            try {
                $this->publisher->publish($bozza, $request->user(), $categoria);
                $fatte++;
            } catch (Throwable $e) {
                // Una card che non si pubblica non ferma le altre: si elenca.
                $saltate[] = $bozza->external_code . ' (' . $e->getMessage() . ')';
            }
        }

        $risposta = back()->with('portal_success', "{$fatte} card pubblicate.");

        if ($saltate) {
            $risposta->with('portal_error', 'Non pubblicate: ' . implode('; ', array_slice($saltate, 0, 8)) . (count($saltate) > 8 ? '…' : ''));
        }

        return $risposta;
    }

    public function unpublish(Request $request, GiftCardProduct $product): RedirectResponse
    {
        $this->autorizza($request);

        $this->publisher->unpublish($product, $request->user());

        return back()->with('portal_success', '«' . $product->name() . '» è stata tolta dallo shop e torna in bozza.');
    }

    /**
     * Percentuale in KY e limite d'acquisto di UNA card. Si cambia a card
     * pubblicata senza toccare gli acquisti gia' fatti: valgono dal prossimo.
     */
    public function productSettings(Request $request, GiftCardProduct $product): RedirectResponse
    {
        $this->autorizza($request);

        $dati = $request->validate([
            'ky_percentage' => ['required', 'integer', Rule::in(Listing::KY_PERCENTAGES)],
            'purchase_limit_count' => ['nullable', 'integer', 'min:1', 'max:999'],
            'purchase_limit_period' => ['nullable', Rule::in(array_keys(GiftCardProduct::PERIODS))],
        ], [
            'ky_percentage.in' => 'La percentuale in KY può essere 25, 50, 75 o 100.',
        ]);

        $pct = (int) $dati['ky_percentage'];
        $count = $dati['purchase_limit_count'] ?? null;
        $periodo = $dati['purchase_limit_period'] ?? null;

        // O il limite e' completo (quante volte + per quanto) o non c'e'.
        if (($count === null) !== ($periodo === null) && $count !== null) {
            return back()->withInput()->with('portal_error', 'Per limitare l\'acquisto indica quante volte e in quale periodo (o "in totale").');
        }
        if ($count === null) {
            $periodo = null;
        }

        $prima = ['ky_percentage' => $product->kyPercentage(), 'count' => $product->purchase_limit_count, 'period' => $product->purchase_limit_period];

        try {
            DB::transaction(function () use ($product, $pct, $count, $periodo) {
                if ($pct < 100 && $product->listing_id) {
                    $listing = Listing::query()->find($product->listing_id);
                    $prezzo = (int) ($listing?->price_ky ?? 0);
                    if ($listing && $listing->company) {
                        $this->publisher->assertQuotaIncassabile($listing->company, $prezzo, $pct);
                    }
                }

                $product->forceFill([
                    'ky_percentage' => $pct,
                    'purchase_limit_count' => $count,
                    'purchase_limit_period' => $periodo,
                ])->save();

                // La scheda segue subito: e' lei che decide cosa vede e paga il cliente.
                if ($product->listing_id) {
                    Listing::query()->whereKey($product->listing_id)->update([
                        'ky_percentage' => $pct,
                        'desired_ky_percentage' => $pct,
                    ]);
                }

                AuditLog::create([
                    'actor_user_id' => request()->user()?->id,
                    'event' => 'giftcard.product_settings_changed',
                    'auditable_type' => GiftCardProduct::class,
                    'auditable_id' => $product->id,
                    'context' => ['external_code' => $product->external_code, 'ky_percentage' => $pct, 'limit_count' => $count, 'limit_period' => $periodo],
                ]);
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('portal_error', $e->getMessage());
        }

        $riepilogo = $pct.'% in KY'
            .($count ? ', '.app(GiftCardPurchaseLimits::class)->etichetta((int) $count, (string) $periodo) : ', nessun limite');

        // Pulsante unico «Salva e pubblica» sulle bozze: dopo aver salvato mette in vendita.
        if ($request->boolean('pubblica') && $product->fresh()->status === GiftCardProduct::STATUS_DRAFT) {
            try {
                $listing = $this->publisher->publish($product->fresh(), $request->user(), $this->categoria($request));
            } catch (RuntimeException|GiftCardDriverException $e) {
                return back()->with('portal_error', '«'.$product->name().'»: impostazioni salvate ('.$riepilogo.'), ma la card non è stata pubblicata: '.$e->getMessage());
            }

            return back()->with('portal_success', '«'.$product->name().'» è in vendita nello shop ('.ky_format((int) $listing->price_ky).' KY; '.$riepilogo.').');
        }

        return back()->with('portal_success', '«'.$product->name().'»: impostazioni salvate ('.$riepilogo.').');
    }

    public function retry(Request $request, GiftCardOrder $giftCardOrder): RedirectResponse
    {
        $this->autorizza($request);

        try {
            $dopo = app(GiftCardPurchaseService::class)->reconcile($giftCardOrder);
        } catch (Throwable $e) {
            Log::error('giftcard.admin.retry_failed', ['gift_card_order' => $giftCardOrder->uuid, 'error' => $e->getMessage()]);

            return back()->with('portal_error', 'Non è riuscito: ' . $e->getMessage());
        }

        $esito = match ($dopo->status) {
            GiftCardOrder::STATUS_COMPLETED => 'La card è stata consegnata al cliente.',
            GiftCardOrder::STATUS_REFUNDED  => 'I KY sono stati restituiti al cliente.',
            GiftCardOrder::STATUS_AWAITING_PAYMENT => 'In attesa del pagamento in euro del cliente'.($dopo->payment_expires_at ? ' (scade alle '.$dopo->payment_expires_at->format('H:i').')' : '').'.',
            default                         => 'Ancora in corso (stato: ' . $dopo->status . ')' . ($dopo->last_error ? ' — ' . mb_substr($dopo->last_error, 0, 200) : '') . '.',
        };

        return back()->with('portal_success', $esito);
    }

    // ── Interno ──────────────────────────────────────────────────────────

    private function autorizza(Request $request): void
    {
        abort_unless($request->user()?->hasFullBackofficeAccess(), 403);
    }

    /** La categoria scelta in pagina, solo se quella del .env manca. */
    private function categoria(Request $request): ?string
    {
        if (config('giftcards.category_slug')) {
            return null; // la sceglie il publisher dal .env
        }

        $slug = trim((string) $request->input('category'));

        return $slug !== '' ? $slug : null;
    }

    /**
     * Il saldo in euro presso il fornitore. Una lettura dal vivo con un
     * tempo limite breve: se il fornitore non risponde la pagina si apre lo
     * stesso e mostra l'ultimo saldo noto.
     *
     * @return array{cents: ?int, live: bool, error: ?string, reserved: ?int, rewards: ?int, plan: ?string}
     */
    private function saldo(string $chiave, ?GiftCardProvider $riga, bool $aggiorna = false): array
    {
        // Di norma si mostra l'ultimo saldo memorizzato (lo aggiorna il
        // controllo programmato): il fornitore si interroga solo se si preme
        // «Aggiorna saldo» o se non c'e' ancora nessuna lettura.
        if (! $aggiorna && $riga && $riga->last_balance_cents !== null && $riga->last_balance_checked_at) {
            return [
                'cents' => $riga->last_balance_cents, 'live' => false, 'error' => null,
                'reserved' => $riga->last_euro_reserved_cents, 'rewards' => $riga->last_reward_balance_cents, 'plan' => $riga->plan,
                'checked_at' => $riga->last_balance_checked_at,
            ];
        }

        try {
            $driver = $this->drivers->driver($chiave);

            if (! $driver->isConfigured()) {
                return ['cents' => $riga?->last_balance_cents, 'live' => false, 'error' => 'Fornitore non configurato nel .env', 'reserved' => $riga?->last_euro_reserved_cents, 'rewards' => $riga?->last_reward_balance_cents, 'plan' => $riga?->plan];
            }

            $b = $driver->balance();

            $riga?->rememberBalance($b);

            return [
                'cents' => $b->euroAvailableCents, 'live' => true, 'error' => null,
                'reserved' => $b->euroReservedCents, 'rewards' => $b->rewardAvailableCents, 'plan' => $b->plan,
            ];
        } catch (Throwable $e) {
            return [
                'cents' => $riga?->last_balance_cents, 'live' => false, 'error' => mb_substr($e->getMessage(), 0, 200),
                'reserved' => $riga?->last_euro_reserved_cents, 'rewards' => $riga?->last_reward_balance_cents, 'plan' => $riga?->plan,
            ];
        }
    }
}

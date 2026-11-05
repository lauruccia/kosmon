<?php

namespace App\Console\Commands;

use App\Models\GiftCardOrder;
use App\Models\GiftCardProvider;
use App\Services\GiftCards\GiftCardAlerts;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\Money;
use Illuminate\Console\Command;

/**
 * php artisan giftcards:reconcile-provider [--days=35]
 *
 * Confronta i conti che il fornitore dichiara (GET /transactions) con i nostri
 * acquisti, gruppo per gruppo: numero di card, valore nominale, costo e premi.
 * Un acquisto che il fornitore ha e noi no (o viceversa) e' un buco nei conti:
 * si avvisano gli admin. NON corregge niente da solo.
 *
 * Si guardano solo i gruppi "completati": prenotazioni e annullati cambiano
 * ancora e non sono conti chiusi. I bordi della finestra (primo e ultimo
 * giorno) si ignorano perche' il fuso orario del fornitore puo' spostarli.
 */
class GiftCardsReconcileProvider extends Command
{
    protected $signature = 'giftcards:reconcile-provider {--days= : giorni indietro (default da config)}';

    protected $description = 'Riconcilia i conti del fornitore di gift card con i nostri acquisti e avvisa se non tornano.';

    public function handle(GiftCardDrivers $drivers, GiftCardAlerts $alerts): int
    {
        $giorni = max(3, (int) ($this->option('days') ?: \App\Services\GiftCards\GiftCardSettings::reconcileDays()));
        $da     = now()->subDays($giorni)->startOfDay();
        $a      = now()->endOfDay();
        $esito  = self::SUCCESS;

        foreach ($drivers->keys() as $chiave) {
            try {
                $driver = $drivers->driver($chiave);

                if (! $driver->isConfigured()) {
                    $this->line("{$chiave}: non configurato, salto.");

                    continue;
                }

                $gruppi = $driver->transactions($da->toDateString(), $a->toDateString());
            } catch (GiftCardDriverException $e) {
                $this->error("{$chiave}: {$e->getMessage()}");
                $alerts->raise(
                    'reconcile_unreadable:' . $chiave,
                    'non riesco a riconciliare i conti con il fornitore',
                    ['La lettura delle transazioni di "' . $chiave . '" non è riuscita: ' . mb_substr($e->getMessage(), 0, 300)],
                );
                $esito = self::FAILURE;

                continue;
            }

            $riga = GiftCardProvider::query()->where('key', $chiave)->where('environment', $driver->environment())->first();

            if (! $riga) {
                continue;
            }

            $problemi = $this->confronta($riga, $gruppi, $da->copy()->addDay(), $a->copy()->subDay());

            foreach ($problemi as $chiaveAvviso => $righe) {
                $alerts->raise('recon:' . $chiave . ':' . $chiaveAvviso, 'i conti con il fornitore non tornano', $righe, 720);
            }

            $riga->forceFill(['last_reconciled_at' => now()])->save();

            $this->info("{$chiave}: " . count($gruppi) . ' gruppi letti, ' . count($problemi) . ' differenze.');
        }

        return $esito;
    }

    /**
     * @param  list<\App\Services\GiftCards\ProviderTransactionGroup> $gruppi
     * @return array<string, list<string>>  chiave avviso => righe del messaggio
     */
    private function confronta(GiftCardProvider $riga, array $gruppi, \Illuminate\Support\Carbon $dal, \Illuminate\Support\Carbon $al): array
    {
        $nostri = GiftCardOrder::query()
            ->where('provider_id', $riga->id)
            ->where('status', GiftCardOrder::STATUS_COMPLETED)
            ->whereNotNull('external_order_number')
            ->get()
            ->groupBy(fn (GiftCardOrder $o) => (string) $o->providerGroup());

        $problemi = [];
        $visti    = [];

        foreach ($gruppi as $g) {
            if ($g->status !== 'completed' || $g->groupNumber === '') {
                continue;
            }

            $visti[$g->groupNumber] = true;
            $miei = $nostri->get($g->groupNumber);

            $quando = $g->createdAt ? \Illuminate\Support\Carbon::parse($g->createdAt) : null;
            $dentro = $quando === null || ($quando->betweenIncluded($dal, $al));

            if ($miei === null) {
                if ($dentro) {
                    $problemi['sconosciuto:' . $g->groupNumber] = [
                        'Il fornitore ci ha addebitato ' . $g->groupNumber . ' (' . Money::toDecimalString($g->totalClientPriceCents) . ' euro) ma da noi non risulta nessun acquisto.',
                        'Può essere un acquisto fatto fuori da KMoney (altro accesso con le stesse chiavi) o un acquisto andato perso.',
                    ];
                }

                continue;
            }

            $nostro = [
                'n'      => $miei->count(),
                'nominale' => (int) $miei->sum('amount_cents'),
                'costo'  => (int) $miei->sum(fn ($o) => (int) $o->cost_cents),
                'premi'  => (int) $miei->sum(fn ($o) => (int) $o->reward_earned_cents),
            ];

            $loro = [
                'n'      => $g->totalItems,
                'nominale' => $g->totalFaceCents,
                'costo'  => $g->totalClientPriceCents,
                'premi'  => $g->rewardEarnedCents,
            ];

            $diversi = [];
            foreach (['n' => 'numero di card', 'nominale' => 'valore nominale', 'costo' => 'costo', 'premi' => 'premi guadagnati'] as $campo => $etichetta) {
                if ($nostro[$campo] !== $loro[$campo]) {
                    $f = fn (int $v) => $campo === 'n' ? (string) $v : Money::toDecimalString($v);
                    $diversi[] = "{$etichetta}: noi {$f($nostro[$campo])}, fornitore {$f($loro[$campo])}";
                }
            }

            if ($diversi !== []) {
                $problemi['diverso:' . $g->groupNumber] = array_merge(
                    ['Il gruppo ' . $g->groupNumber . ' non torna: '],
                    array_map(fn ($d) => '- ' . $d, $diversi),
                );
            }
        }

        // I nostri acquisti completati che il fornitore non elenca.
        foreach ($nostri as $gruppo => $miei) {
            if (isset($visti[$gruppo])) {
                continue;
            }

            $recente = $miei->first(fn (GiftCardOrder $o) => $o->created_at >= $dal && $o->created_at <= $al && $o->created_at <= now()->subHours(3));

            if ($recente) {
                $problemi['mancante:' . $gruppo] = [
                    'Da noi risulta consegnato ' . $gruppo . ' ma il fornitore non lo elenca fra le transazioni completate.',
                ];
            }
        }

        return $problemi;
    }
}

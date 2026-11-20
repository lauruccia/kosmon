<?php

namespace App\Services\GiftCards;

use App\Models\Account;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Quante volte un cliente puo' comprare la stessa card (20/11/2026).
 *
 * Il limite lo decide l'admin card per card: "N volte" per un periodo
 * (mese, semestre, anno solari) oppure "in totale" (una sola volta, per
 * sempre). Senza limite impostato la card si compra quando si vuole.
 *
 * REGOLE CHE VALE LA PENA CONOSCERE
 *
 * - Si conta per CONTO (il portafoglio che paga), non per utente: chi ha piu'
 *   utenti sullo stesso conto condivide il limite, come condivide i KY.
 * - Il periodo e' il CALENDARIO SOLARE: "1 al mese" vuol dire una al mese di
 *   calendario, e si puo' ricomprare dal 1° del mese dopo. E' la regola che si
 *   spiega in una riga al cliente ("potrai riacquistarla dal 1° dicembre").
 * - Occupa un posto ogni acquisto NON rimborsato: anche quello ancora in
 *   attesa della quota in euro o del fornitore. Un acquisto rimborsato (card
 *   non emessa, quota in euro scaduta) restituisce il posto.
 * - Il controllo "vero" gira dentro la transazione d'acquisto, dopo che
 *   OrderService::place() ha bloccato la scheda: due acquisti simultanei della
 *   stessa card si mettono in fila e il secondo vede il primo. Quello prima
 *   della transazione serve solo a dirlo subito, senza muovere niente.
 */
class GiftCardPurchaseLimits
{
    /** Gli stati che occupano un posto nel limite: tutto tranne il rimborsato. */
    private const CONTA = [
        GiftCardOrder::STATUS_AWAITING_PAYMENT,
        GiftCardOrder::STATUS_PENDING,
        GiftCardOrder::STATUS_RESERVED,
        GiftCardOrder::STATUS_COMPLETED,
        GiftCardOrder::STATUS_FAILED,
    ];

    /** Da quando si conta: l'inizio del periodo solare in corso (null = da sempre). */
    public static function periodStart(string $period, ?CarbonInterface $now = null): ?Carbon
    {
        $now = $now ? Carbon::instance($now) : Carbon::now();

        return match ($period) {
            GiftCardProduct::PERIOD_MONTH => $now->copy()->startOfMonth(),
            GiftCardProduct::PERIOD_SEMESTER => $now->copy()->startOfYear()->addMonths($now->month <= 6 ? 0 : 6),
            GiftCardProduct::PERIOD_YEAR => $now->copy()->startOfYear(),
            default => null,
        };
    }

    /** Quando il periodo ricomincia (null per il limite "in totale", che non si azzera). */
    public static function periodResetsAt(string $period, ?CarbonInterface $now = null): ?Carbon
    {
        $start = self::periodStart($period, $now);

        return match ($period) {
            GiftCardProduct::PERIOD_MONTH => $start?->copy()->addMonth(),
            GiftCardProduct::PERIOD_SEMESTER => $start?->copy()->addMonths(6),
            GiftCardProduct::PERIOD_YEAR => $start?->copy()->addYear(),
            default => null,
        };
    }

    /** Quante volte questo conto ha gia' comprato la card nel periodo. */
    public function used(Account $account, GiftCardProduct $product): int
    {
        $start = self::periodStart((string) $product->purchase_limit_period);

        return GiftCardOrder::query()
            ->where('product_id', $product->id)
            ->whereIn('status', self::CONTA)
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->whereHas('order', fn ($q) => $q->where('buyer_account_id', $account->id))
            ->count();
    }

    /**
     * @throws RuntimeException con il messaggio gia' pronto per il cliente
     */
    public function assertCanBuy(Account $account, GiftCardProduct $product): void
    {
        if (! $product->hasPurchaseLimit()) {
            return;
        }

        $max = (int) $product->purchase_limit_count;

        if ($this->used($account, $product) < $max) {
            return;
        }

        throw new RuntimeException($this->messaggio($product));
    }

    /**
     * Il quadro per la scheda prodotto, o null se la card non ha limiti.
     *
     * @return array{max: int, period: string, label: string, used: int, reached: bool, resets_at: ?Carbon}|null
     */
    public function summary(?Account $account, GiftCardProduct $product): ?array
    {
        if (! $product->hasPurchaseLimit()) {
            return null;
        }

        $max = (int) $product->purchase_limit_count;
        $period = (string) $product->purchase_limit_period;
        $used = $account ? $this->used($account, $product) : 0;

        return [
            'max' => $max,
            'period' => $period,
            'label' => $this->etichetta($max, $period),
            'used' => $used,
            'reached' => $account !== null && $used >= $max,
            'resets_at' => self::periodResetsAt($period),
        ];
    }

    /** "1 volta al mese", "2 volte al semestre", "1 volta in totale"... */
    public function etichetta(int $max, string $period): string
    {
        $volte = $max === 1 ? '1 volta' : $max.' volte';

        return $period === GiftCardProduct::PERIOD_TOTAL
            ? ($max === 1 ? 'una sola volta' : $volte.' in totale')
            : $volte.' '.(GiftCardProduct::PERIODS[$period] ?? '');
    }

    private function messaggio(GiftCardProduct $product): string
    {
        $max = (int) $product->purchase_limit_count;
        $period = (string) $product->purchase_limit_period;

        if ($period === GiftCardProduct::PERIOD_TOTAL) {
            return $max === 1
                ? 'Questa card si può acquistare una sola volta e l\'hai già acquistata.'
                : 'Questa card si può acquistare al massimo '.$max.' volte e hai già raggiunto il limite.';
        }

        $riparte = self::periodResetsAt($period)?->locale('it')->translatedFormat('j F Y');

        return 'Hai già raggiunto il limite di acquisto per questa card ('.$this->etichetta($max, $period).').'
            .($riparte ? ' Potrai riacquistarla dal '.$riparte.'.' : '');
    }
}

<?php

namespace App\Console\Commands;

use App\Models\GiftCardOrder;
use App\Services\GiftCards\GiftCardAlerts;
use App\Services\GiftCards\GiftCardPurchaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * php artisan giftcards:reconcile
 *
 * Riprende gli acquisti di gift card rimasti a meta': il fornitore non aveva
 * risposto (pending), aveva prenotato senza consegnare (reserved), oppure il
 * rimborso non era riuscito (failed), oppure la quota in euro non e' stata
 * pagata in tempo (awaiting_payment: scaduta -> si annulla e si rendono i KY;
 * pagata e mai tornata sul sito -> si consegna). Si lancia ogni pochi minuti.
 *
 * Lascia in pace gli acquisti piu' recenti di due minuti: sono del cliente che
 * e' ancora li' ad aspettare la risposta della pagina, e due mani sullo stesso
 * acquisto sarebbero inutili (la chiave di idempotenza le renderebbe sicure,
 * ma non c'e' motivo di farle lavorare insieme).
 *
 * Quello che resta irrisolto da piu' di un'ora viene scritto nel log come
 * CRITICAL: sono soldi di un cliente fermi, e qualcuno deve guardarli.
 */
class GiftCardsReconcile extends Command
{
    protected $signature = 'giftcards:reconcile {--minutes=2 : ignora gli acquisti piu\' recenti di N minuti}';

    protected $description = 'Riprende gli acquisti di gift card rimasti a meta\' (consegna o rimborso).';

    public function handle(GiftCardPurchaseService $service, GiftCardAlerts $alerts): int
    {
        $soglia = now()->subMinutes(max(0, (int) $this->option('minutes')));

        $aperti = GiftCardOrder::query()
            ->whereIn('status', [GiftCardOrder::STATUS_AWAITING_PAYMENT, GiftCardOrder::STATUS_PENDING, GiftCardOrder::STATUS_RESERVED, GiftCardOrder::STATUS_FAILED])
            ->where('created_at', '<=', $soglia)
            ->orderBy('id')
            ->limit(200)
            ->get();

        $chiusi = 0;
        $fermi  = 0;

        foreach ($aperti as $gc) {
            try {
                $dopo = $service->reconcile($gc);
            } catch (Throwable $e) {
                Log::error('giftcard.reconcile.error', ['gift_card_order' => $gc->uuid, 'error' => $e->getMessage()]);
                $fermi++;

                continue;
            }

            if (in_array($dopo->status, [GiftCardOrder::STATUS_COMPLETED, GiftCardOrder::STATUS_REFUNDED], true)) {
                $chiusi++;

                continue;
            }

            $fermi++;

            // Chi aspetta ancora la quota in euro dentro i suoi 60 minuti non e'
            // fermo: sta solo aspettando il cliente.
            if ($dopo->isAwaitingPayment() && ! $dopo->paymentIsDue()) {
                continue;
            }

            if ($dopo->created_at->lte(now()->subHour())) {
                Log::critical('giftcard.order.stuck', [
                    'gift_card_order' => $dopo->uuid,
                    'status'          => $dopo->status,
                    'since'           => $dopo->created_at->toIso8601String(),
                    'last_error'      => $dopo->last_error,
                ]);

                $alerts->raise(
                    'stuck:' . $dopo->uuid,
                    'acquisto fermo da oltre un\'ora',
                    [
                        'Un acquisto di gift card è fermo da oltre un\'ora (stato: ' . $dopo->status . ', ' . ky_format((int) $dopo->ky_charged_cents) . ' KY del cliente).',
                        'Acquisto: ' . $dopo->uuid . ' (ordine shop n. ' . $dopo->order_id . ').',
                        'Ultimo errore: ' . ($dopo->last_error ?: 'nessuno, il fornitore non ha ancora consegnato il codice'),
                        'Aprilo dal pannello gift card e premi «Riprova»; se il fornitore non risponde, sentilo.',
                    ],
                );
            }
        }

        $this->info("Acquisti controllati: {$aperti->count()} — chiusi: {$chiusi}, ancora aperti: {$fermi}.");

        return self::SUCCESS;
    }
}

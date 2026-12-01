<?php

namespace App\Services;

use App\Models\Account;
use App\Models\KyCard;
use App\Models\KyCardOrder;
use App\Models\KyCardPurchase;
use App\Models\KyCartItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carrello e ordine delle KYCard: piu' card, UN solo pagamento.
 *
 * LE REGOLE (decise da Laura il 26/10/2026)
 *
 *  - Si possono comprare piu' card dello stesso importo o di importi diversi:
 *    il carrello tiene una riga per taglio con la quantita'.
 *  - Nel carrello entra solo l'ACQUISTO SINGOLO. Rate e rinnovo mensile sono
 *    abbonamenti Stripe (uno per volta) e restano un «Acquista ora» a parte
 *    (KyCardSubscriptionService).
 *  - Si paga il totale con carta, PayPal o bonifico.
 *  - Il bonus e' quello dell'acquisto singolo (KyCard::kyTotalFor).
 *
 * COME NON SI ROMPE IL MOTORE DEI SOLDI
 *
 *  L'ordine e' solo un involucro di pagamento. Ogni card resta una riga di
 *  ky_card_purchases — UNA per card, anche con quantita' 2 — e si accredita
 *  con KyCardCreditService::credit(), che e' idempotente sulla sua
 *  idempotency_key (kycard_<uuid della riga>): cosi' restano com'erano
 *  l'anti-doppio-accredito, i punti MLM per card e il transfer per card.
 *  Prezzo e KY sono uno SNAPSHOT preso quando l'ordine nasce: se l'admin
 *  cambia prezzo o bonus dopo, un ordine gia' aperto non cambia.
 */
class KyCardOrderService
{
    /** Massimo di card per riga e nel carrello: una rete contro l'errore di battitura (500 invece di 5). */
    public const MAX_PER_LINE  = 20;
    public const MAX_IN_CART   = 50;

    public function __construct(
        private readonly KyCardCreditService $credit,
    ) {}

    // ── Carrello ───────────────────────────────────────────────────────────

    /** @return Collection<int, KyCartItem> */
    public function items(Account $account): Collection
    {
        return KyCartItem::where('account_id', $account->id)
            ->with('kyCard')
            ->orderBy('id')
            ->get()
            // Un taglio spento dall'admin dopo l'aggiunta non si puo' piu' comprare.
            ->filter(fn (KyCartItem $i) => $i->kyCard && $i->kyCard->is_active)
            ->values();
    }

    public function count(Account $account): int
    {
        return (int) $this->items($account)->sum('quantity');
    }

    /** @throws RuntimeException con un messaggio pronto per l'utente */
    public function add(Account $account, User $user, KyCard $card, int $quantity = 1): KyCartItem
    {
        if (! $card->is_active) {
            throw new RuntimeException('Questa card non è più disponibile.');
        }

        $quantity = max(1, $quantity);

        return DB::transaction(function () use ($account, $user, $card, $quantity) {
            $row = KyCartItem::where('account_id', $account->id)
                ->where('ky_card_id', $card->id)
                ->lockForUpdate()
                ->first();

            $nuova = ($row?->quantity ?? 0) + $quantity;
            if ($nuova > self::MAX_PER_LINE) {
                throw new RuntimeException('Puoi acquistare al massimo ' . self::MAX_PER_LINE . ' card dello stesso importo per volta.');
            }

            $altre = (int) KyCartItem::where('account_id', $account->id)
                ->where('ky_card_id', '!=', $card->id)->sum('quantity');
            if ($altre + $nuova > self::MAX_IN_CART) {
                throw new RuntimeException('Il carrello può contenere al massimo ' . self::MAX_IN_CART . ' card.');
            }

            if ($row) {
                $row->update(['quantity' => $nuova, 'user_id' => $user->id]);

                return $row;
            }

            return KyCartItem::create([
                'account_id' => $account->id,
                'user_id'    => $user->id,
                'ky_card_id' => $card->id,
                'quantity'   => $nuova,
            ]);
        });
    }

    /** Imposta la quantita' di una riga; 0 la toglie. */
    public function setQuantity(Account $account, KyCard $card, int $quantity): void
    {
        $row = KyCartItem::where('account_id', $account->id)->where('ky_card_id', $card->id)->first();
        if (! $row) {
            return;
        }

        if ($quantity <= 0) {
            $row->delete();

            return;
        }

        if ($quantity > self::MAX_PER_LINE) {
            throw new RuntimeException('Puoi acquistare al massimo ' . self::MAX_PER_LINE . ' card dello stesso importo per volta.');
        }

        $altre = (int) KyCartItem::where('account_id', $account->id)
            ->where('ky_card_id', '!=', $card->id)->sum('quantity');
        if ($altre + $quantity > self::MAX_IN_CART) {
            throw new RuntimeException('Il carrello può contenere al massimo ' . self::MAX_IN_CART . ' card.');
        }

        $row->update(['quantity' => $quantity]);
    }

    public function remove(Account $account, KyCard $card): void
    {
        KyCartItem::where('account_id', $account->id)->where('ky_card_id', $card->id)->delete();
    }

    public function clear(Account $account): void
    {
        KyCartItem::where('account_id', $account->id)->delete();
    }

    /**
     * Totali del carrello, calcolati sempre dalla card (mai da cifre del
     * browser): ['eur_cents' => int, 'ky' => int, 'bonus_ky' => int, 'count' => int].
     *
     * @param Collection<int, KyCartItem> $items
     */
    public function totals(Collection $items): array
    {
        $eur = 0; $ky = 0; $base = 0; $count = 0;
        foreach ($items as $i) {
            $q = (int) $i->quantity;
            $eur   += $q * (int) $i->kyCard->price_eur_cents;
            $ky    += $q * $i->kyCard->kyTotalFor(KyCard::MODE_SINGLE);
            $base  += $q * (int) $i->kyCard->ky_base_amount;
            $count += $q;
        }

        return ['eur_cents' => $eur, 'ky' => $ky, 'bonus_ky' => $ky - $base, 'count' => $count];
    }

    // ── Ordine ─────────────────────────────────────────────────────────────

    /**
     * Trasforma il carrello in un ordine (e in una riga d'acquisto per card)
     * e svuota il carrello, tutto in una transazione.
     *
     * @param string $method stripe | paypal | bank_transfer
     * @throws RuntimeException se il carrello e' vuoto
     */
    public function placeOrder(Account $account, User $user, string $method): KyCardOrder
    {
        abort_unless(in_array($method, ['stripe', 'paypal', 'bank_transfer'], true), 422);

        return DB::transaction(function () use ($account, $user, $method) {
            $items = $this->items($account);
            if ($items->isEmpty()) {
                throw new RuntimeException('Il carrello è vuoto.');
            }

            $totals = $this->totals($items);
            $status = $method === 'bank_transfer' ? 'pending_bank_transfer' : 'pending';

            $order = KyCardOrder::create([
                'account_id'      => $account->id,
                'user_id'         => $user->id,
                'payment_method'  => $method,
                'status'          => $status,
                'total_eur_cents' => $totals['eur_cents'],
                'total_ky'        => $totals['ky'],
                'items_count'     => $totals['count'],
            ]);

            foreach ($items as $i) {
                for ($n = 0; $n < (int) $i->quantity; $n++) {
                    KyCardPurchase::create([
                        'ky_card_id'       => $i->ky_card_id,
                        'ky_card_order_id' => $order->id,
                        'account_id'       => $account->id,
                        'user_id'          => $user->id,
                        'price_eur_cents'  => (int) $i->kyCard->price_eur_cents,
                        'ky_amount'        => $i->kyCard->kyTotalFor(KyCard::MODE_SINGLE),
                        'status'           => $status,
                        'payment_method'   => $method,
                    ]);
                }
            }

            $this->clear($account);

            return $order;
        });
    }

    /**
     * Annulla un ordine NON pagato e rimette le sue card nel carrello (il
     * cliente torna indietro da Stripe/PayPal senza aver pagato). Non tocca
     * mai un ordine gia' completato o rimborsato.
     *
     * La riga resta `failed` e NON e' "morta": se il pagamento risulta invece
     * arrivato (webhook in ritardo) l'accredito parte lo stesso, perche' a
     * decidere e' la prova del gestore di pagamento, non lo stato — la stessa
     * tolleranza del 01/09/2026 sulle altre ricariche.
     */
    public function reopenIntoCart(KyCardOrder $order, Account $account, User $user): bool
    {
        if ($order->account_id !== $account->id || $order->isCompleted() || $order->isRefunded()) {
            return false;
        }

        return DB::transaction(function () use ($order, $account, $user) {
            $order = KyCardOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($order->isCompleted() || $order->isRefunded() || $order->isFailed()) {
                return false;
            }

            $perCard = $order->purchases()->get()->groupBy('ky_card_id');

            foreach ($perCard as $cardId => $rows) {
                $card = KyCard::find($cardId);
                if (! $card || ! $card->is_active) {
                    continue;
                }
                try {
                    $this->add($account, $user, $card, $rows->count());
                } catch (RuntimeException) {
                    // tetto del carrello: le card in piu' si riscelgono a mano
                }
            }

            $order->update(['status' => 'failed']);
            $order->purchases()->whereNotIn('status', ['completed', 'refunded'])->update(['status' => 'failed']);

            return true;
        });
    }

    // ── Accredito ──────────────────────────────────────────────────────────

    /**
     * Accredita TUTTE le card dell'ordine. Idempotente: ogni card ha il suo
     * transfer con idempotency_key propria, quindi richiamarlo (webhook +
     * pagina di successo, o «Riprova» dell'admin) non crea moneta due volte.
     * Chiamarlo solo dopo la PROVA dell'incasso (verifier) o la conferma
     * dell'admin sul bonifico.
     */
    public function creditOrder(KyCardOrder $order): void
    {
        if ($order->isRefunded()) {
            return;
        }

        foreach ($order->purchases()->orderBy('id')->get() as $purchase) {
            if ($purchase->isRefunded()) {
                continue;
            }
            if ($order->confirmed_by && ! $purchase->confirmed_by) {
                $purchase->update(['confirmed_by' => $order->confirmed_by]);
            }
            $this->credit->credit($purchase);
        }

        $this->syncStatus($order);
    }

    /** Allinea lo stato dell'ordine a quello delle sue card. */
    public function syncStatus(KyCardOrder $order): void
    {
        $order->refresh();
        $statuses = $order->purchases()->pluck('status');

        if ($statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === 'completed')) {
            if (! $order->isCompleted()) {
                $order->update(['status' => 'completed', 'completed_at' => now()]);
            }

            return;
        }
    }
}

<?php

namespace App\Services\GiftCards;

/**
 * Il contratto che ogni fornitore di gift card deve rispettare.
 *
 * Il resto del sistema (sincronizzazione del catalogo, pubblicazione, acquisto,
 * riconciliazione) parla SOLO con questa interfaccia: aggiungere un fornitore
 * vuol dire scrivere un driver nuovo e una voce in config/giftcards.php.
 *
 * Tutti gli importi sono interi in CENTESIMI DI EURO. Tutti i metodi lanciano
 * GiftCardDriverException, mai un'eccezione HTTP grezza.
 */
interface GiftCardDriver
{
    /** Identificativo stabile (salvato a database), es. "shoppy". */
    public function key(): string;

    public function label(): string;

    /** Credenziali e indirizzo presenti? Non fa nessuna chiamata. */
    public function isConfigured(): bool;

    /**
     * "sandbox" oppure "live". Lancia se credenziali e indirizzo si
     * contraddicono (chiavi di prova su un indirizzo di produzione, o il
     * contrario): meglio non partire che comprare per davvero credendo di
     * provare.
     *
     * @throws GiftCardDriverException
     */
    public function environment(): string;

    /** @throws GiftCardDriverException */
    public function balance(): ProviderBalance;

    /**
     * @return list<ProviderProduct>
     *
     * @throws GiftCardDriverException
     */
    public function catalog(): array;

    /**
     * Una STIMA della disponibilita' per quell'importo. Null se il fornitore
     * non la fornisce. Non riserva niente e puo' cambiare un attimo dopo.
     *
     * @throws GiftCardDriverException
     */
    public function availability(string $productCode, int $valueCents): ?int;

    /**
     * Compra. `$idempotencyKey` e' obbligatoria: ripetere la chiamata con la
     * stessa chiave restituisce l'ordine gia' creato, senza un secondo addebito.
     *
     * @throws GiftCardDriverException
     */
    /** @param int $useRewardsCents premi del fornitore da usare a copertura del costo (0 = nessuno) */
    public function placeOrder(string $productCode, int $amountCents, string $idempotencyKey, int $useRewardsCents = 0): ProviderOrder;

    /**
     * I gruppi di transazione del fornitore fra due date (Y-m-d), tutte le pagine.
     *
     * @return list<ProviderTransactionGroup>
     */
    public function transactions(string $from, string $to): array;

    /** @throws GiftCardDriverException */
    public function getOrder(string $orderNumber): ProviderOrder;

    /**
     * Annulla una PRENOTAZIONE non ancora evasa. Un ordine completato non si
     * annulla (il fornitore risponde "not_cancellable").
     *
     * @throws GiftCardDriverException
     */
    public function cancelReservation(string $orderNumber): void;
}

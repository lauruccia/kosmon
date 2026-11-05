<?php

namespace App\Services\GiftCards;

/**
 * Il prezzo di vendita in KY di una gift card.
 *
 * Regola di Laura (04/11/2026): la card da 50 EUR costa 50 KY. Il prezzo si
 * calcola sul VALORE NOMINALE, non sul costo: se il fornitore ci fa uno sconto
 * (card da 50 che costa 47,50) lo sconto resta margine del circuito.
 *
 *   prezzo = valore_nominale_in_centesimi x KY_per_EUR x (1 + ricarico%)
 *
 * Tutto in aritmetica intera: il rapporto KY/EUR e il ricarico sono letti come
 * stringhe decimali (config/giftcards.php) e scalati, mai passati da un float.
 * Arrotondamento al centesimo piu' vicino (mezzo in su).
 */
class GiftCardPricing
{
    public static function kyPriceCents(int $faceCents): int
    {
        // 3 decimali sul rapporto (1.000 = 1000), 2 sul ricarico (punti base).
        $rapporto = Money::scaled((string) config('giftcards.pricing.ky_per_eur', '1.000'), 3);
        $ricarico = Money::scaled((string) config('giftcards.pricing.margin_percent', '0.00'), 2);

        $numeratore  = $faceCents * $rapporto * (10000 + $ricarico);
        $denominatore = 1000 * 10000;

        return intdiv($numeratore + intdiv($denominatore, 2), $denominatore);
    }
}

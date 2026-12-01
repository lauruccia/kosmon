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

    /**
     * Importo minimo che il cliente puo' davvero scegliere su una card a
     * importo variabile: il minimo del fornitore (anche 0,01 euro), alzato
     * fino al primo importo che rispetta il passo e il prezzo minimo dello
     * shop in KY. Senza questo una card "da 0,01" non si potrebbe pubblicare.
     */
    public static function effectiveMinCents(int $providerMinCents): int
    {
        $passo  = max(1, (int) config('giftcards.variable_step_cents', 100));
        $minKy  = (int) config('kmoney.shop.min_price_ky', 100);
        $importo = max(1, $providerMinCents);
        $importo = (int) (ceil($importo / $passo) * $passo);

        for ($i = 0; $i < 10000 && self::kyPriceCents($importo) < $minKy; $i++) {
            $importo += $passo;
        }

        return $importo;
    }
}

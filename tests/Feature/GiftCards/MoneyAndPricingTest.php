<?php

namespace Tests\Feature\GiftCards;

use App\Services\GiftCards\GiftCardPricing;
use App\Services\GiftCards\Money;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyAndPricingTest extends TestCase
{
    public function test_le_stringhe_decimali_diventano_centesimi_senza_float(): void
    {
        $this->assertSame(4850, Money::scaled('48.50'));
        $this->assertSame(4850, Money::scaled('48.5'));
        $this->assertSame(4800, Money::scaled('48'));
        $this->assertSame(5, Money::scaled('0.05'));
        $this->assertSame(0, Money::scaled('0.00'));
        // 19.99 in float diventerebbe 1998.9999999: qui no.
        $this->assertSame(1999, Money::scaled('19.99'));
        $this->assertSame(1999, Money::scaled(19.99));
        $this->assertSame(350, Money::scaled('3.50'));
        $this->assertSame(1000, Money::scaled('1.000', 3));
    }

    public function test_importi_non_validi_vengono_rifiutati(): void
    {
        foreach (['', 'abc', '-5.00', '1,50', '1.234', '1e3', ' '] as $cattivo) {
            try {
                Money::scaled($cattivo);
                $this->fail("Doveva rifiutare \"{$cattivo}\"");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        Money::scaled(null);
    }

    public function test_scaled_or_null_lascia_passare_solo_l_assenza(): void
    {
        $this->assertNull(Money::scaledOrNull(null));
        $this->assertNull(Money::scaledOrNull(''));
        $this->assertSame(0, Money::scaledOrNull('0.00'));
    }

    public function test_da_centesimi_a_stringa(): void
    {
        $this->assertSame('48.50', Money::toDecimalString(4850));
        $this->assertSame('0.05', Money::toDecimalString(5));
        $this->assertSame('0.00', Money::toDecimalString(0));
        $this->assertSame('500.00', Money::toDecimalString(50000));
        $this->assertSame('1.000', Money::toDecimalString(1000, 3));
    }

    public function test_la_card_da_50_euro_costa_50_ky_di_default(): void
    {
        config(['giftcards.pricing.ky_per_eur' => '1.000', 'giftcards.pricing.margin_percent' => '0.00']);

        $this->assertSame(5000, GiftCardPricing::kyPriceCents(5000));
        $this->assertSame(500, GiftCardPricing::kyPriceCents(500));
        $this->assertSame(50000, GiftCardPricing::kyPriceCents(50000));
    }

    public function test_il_prezzo_si_calcola_sul_valore_nominale_non_sul_costo(): void
    {
        // La funzione prende solo il nominale: lo sconto del fornitore resta margine.
        config(['giftcards.pricing.ky_per_eur' => '1.000', 'giftcards.pricing.margin_percent' => '0.00']);

        $this->assertSame(5000, GiftCardPricing::kyPriceCents(5000));
    }

    public function test_rapporto_e_ricarico_si_applicano_con_arrotondamento_al_centesimo(): void
    {
        config(['giftcards.pricing.ky_per_eur' => '1.000', 'giftcards.pricing.margin_percent' => '5.00']);
        $this->assertSame(5250, GiftCardPricing::kyPriceCents(5000));

        config(['giftcards.pricing.ky_per_eur' => '0.800', 'giftcards.pricing.margin_percent' => '0.00']);
        $this->assertSame(4000, GiftCardPricing::kyPriceCents(5000));

        // 25,00 x 0,333 = 8,325 -> 8,33 (mezzo in su)
        config(['giftcards.pricing.ky_per_eur' => '0.333', 'giftcards.pricing.margin_percent' => '0.00']);
        $this->assertSame(833, GiftCardPricing::kyPriceCents(2500));
    }
}

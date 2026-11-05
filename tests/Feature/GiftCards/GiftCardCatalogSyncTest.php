<?php

namespace Tests\Feature\GiftCards;

use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\Listing;
use App\Services\GiftCards\GiftCardCatalogSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

class GiftCardCatalogSyncTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private function sync(FakeGiftCardDriver $d): array
    {
        return app(GiftCardCatalogSync::class)->run($d);
    }

    private function driver(array $prodotti): FakeGiftCardDriver
    {
        $d = new FakeGiftCardDriver();
        $d->products = $prodotti;

        return $d;
    }

    public function test_i_prodotti_nuovi_entrano_in_bozza_con_prezzo_ky(): void
    {
        $esito = $this->sync($this->driver([
            FakeGiftCardDriver::fixed('A-50', 5000, 4850),
            FakeGiftCardDriver::fixed('B-25', 2500),
            FakeGiftCardDriver::variable('V-VAR', 500, 50000),
        ]));

        $this->assertSame(3, $esito['created']);
        $this->assertSame(3, GiftCardProduct::count());
        $this->assertSame(3, GiftCardProduct::where('status', 'draft')->count());

        $a = GiftCardProduct::where('external_code', 'A-50')->first();
        $this->assertSame(5000, $a->ky_price_cents);
        $this->assertSame(4850, $a->cost_cents);
        $this->assertNull($a->listing_id);

        $v = GiftCardProduct::where('external_code', 'V-VAR')->first();
        $this->assertTrue((bool) $v->value_is_variable);
        $this->assertNull($v->ky_price_cents);

        $this->assertSame('sandbox', GiftCardProvider::first()->environment);
        $this->assertNotNull(GiftCardProvider::first()->last_synced_at);
    }

    public function test_una_seconda_sincronizzazione_non_duplica_e_non_cambia_lo_stato(): void
    {
        $d = $this->driver([FakeGiftCardDriver::fixed('A-50', 5000)]);
        $this->sync($d);

        GiftCardProduct::where('external_code', 'A-50')->update(['status' => 'published']);

        $esito = $this->sync($d);

        $this->assertSame(0, $esito['created']);
        $this->assertSame(1, $esito['updated']);
        $this->assertSame(1, GiftCardProduct::count());
        $this->assertSame('published', GiftCardProduct::first()->status);
    }

    public function test_cambio_di_costo_viene_registrato(): void
    {
        $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000, 4850)]));
        $esito = $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000, 4800)]));

        $this->assertSame(1, $esito['price_changed']);
        $this->assertSame(4800, GiftCardProduct::first()->cost_cents);
    }

    public function test_prodotto_sparito_diventa_non_disponibile_e_la_scheda_si_sospende(): void
    {
        $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000), FakeGiftCardDriver::fixed('B-25', 2500)]));

        $listing = $this->scheda();
        GiftCardProduct::where('external_code', 'A-50')->update(['status' => 'published', 'listing_id' => $listing->id]);

        $esito = $this->sync($this->driver([FakeGiftCardDriver::fixed('B-25', 2500)]));

        $this->assertSame(1, $esito['unavailable']);
        $this->assertSame('unavailable', GiftCardProduct::where('external_code', 'A-50')->first()->status);
        $this->assertSame('draft', GiftCardProduct::where('external_code', 'B-25')->first()->status);
        $this->assertSame('suspended', $listing->fresh()->status);
    }

    public function test_prodotto_tornato_nel_catalogo_riparte_dalla_bozza(): void
    {
        $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000), FakeGiftCardDriver::fixed('B-25', 2500)]));
        $this->sync($this->driver([FakeGiftCardDriver::fixed('B-25', 2500)]));

        $esito = $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000), FakeGiftCardDriver::fixed('B-25', 2500)]));

        $this->assertSame(1, $esito['reactivated']);
        $this->assertSame('draft', GiftCardProduct::where('external_code', 'A-50')->first()->status);
    }

    public function test_catalogo_vuoto_non_cancella_ne_sospende_niente(): void
    {
        $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000)]));
        GiftCardProduct::query()->update(['status' => 'published']);

        try {
            $this->sync($this->driver([]));
            $this->fail('Doveva rifiutare il catalogo vuoto');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('published', GiftCardProduct::first()->status);
    }

    public function test_catalogo_vuoto_al_primo_giro_e_ammesso(): void
    {
        $esito = $this->sync($this->driver([]));

        $this->assertSame(0, $esito['total']);
        $this->assertSame(0, GiftCardProduct::count());
    }

    public function test_sandbox_e_produzione_non_si_mescolano(): void
    {
        $sandbox = $this->driver([FakeGiftCardDriver::fixed('A-50', 5000)]);
        $this->sync($sandbox);

        $live = $this->driver([FakeGiftCardDriver::fixed('A-50', 5000)]);
        $live->env = 'live';
        $this->sync($live);

        $this->assertSame(2, GiftCardProvider::count());
        $this->assertSame(2, GiftCardProduct::count());
        // La sincronizzazione live non tocca i prodotti della sandbox.
        $this->assertSame(1, GiftCardProduct::whereHas('provider', fn ($q) => $q->where('environment', 'live'))->count());
    }

    public function test_il_prezzo_ky_segue_la_configurazione(): void
    {
        config(['giftcards.pricing.ky_per_eur' => '1.000', 'giftcards.pricing.margin_percent' => '10.00']);

        $this->sync($this->driver([FakeGiftCardDriver::fixed('A-50', 5000)]));

        $this->assertSame(5500, GiftCardProduct::first()->ky_price_cents);
    }

    private function scheda(): Listing
    {
        [$azienda] = $this->makeSeller();

        return $this->makeListing($azienda, 5000, 100);
    }
}

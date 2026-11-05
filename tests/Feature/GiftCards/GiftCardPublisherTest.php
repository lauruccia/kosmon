<?php

namespace Tests\Feature\GiftCards;

use App\Models\AuditLog;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\User;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

class GiftCardPublisherTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private FakeGiftCardDriver $driver;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver();
        $registro = new GiftCardDrivers();
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$azienda, $utente] = $this->makeSeller();
        $this->admin = $utente;

        ListingCategory::create(['parent_id' => null, 'slug' => 'buoni', 'name' => 'Buoni', 'is_active' => true, 'sort_order' => 0]);

        config([
            'giftcards.seller_company_id' => $azienda->id,
            'giftcards.category_slug'     => 'buoni',
            'giftcards.image_hosts'       => ['cdn.shoppycode.com'],
        ]);
    }

    private function prodotto(string $codice = 'A-50', int $nominale = 5000, ?string $img = null): GiftCardProduct
    {
        $this->driver->products = [FakeGiftCardDriver::fixed($codice, $nominale, null, $img)];
        app(GiftCardCatalogSync::class)->run($this->driver);

        return GiftCardProduct::where('external_code', $codice)->firstOrFail();
    }

    private function publisher(): GiftCardPublisher
    {
        return app(GiftCardPublisher::class);
    }

    public function test_pubblica_crea_una_scheda_100_per_cento_ky_intestata_al_venditore(): void
    {
        $p = $this->prodotto();

        $listing = $this->publisher()->publish($p, $this->admin);

        $this->assertSame((int) config('giftcards.seller_company_id'), $listing->company_id);
        $this->assertSame(5000, $listing->price_ky);
        $this->assertSame(100, $listing->ky_percentage);
        $this->assertSame('active', $listing->status);
        $this->assertSame('buoni', $listing->category);
        $this->assertSame('giftcard', $listing->external_source);
        $this->assertSame($p->uuid, $listing->external_ref);
        $this->assertTrue($listing->isGiftCard());
        $this->assertStringContainsString('Condizioni d\'uso: Valida 12 mesi.', $listing->description);

        $p->refresh();
        $this->assertSame('published', $p->status);
        $this->assertSame($listing->id, $p->listing_id);
        $this->assertTrue(AuditLog::where('event', 'giftcard.product_published')->exists());
    }

    public function test_ripubblicare_riusa_la_stessa_scheda(): void
    {
        $p = $this->prodotto();
        $a = $this->publisher()->publish($p, $this->admin);
        $b = $this->publisher()->publish($p->fresh(), $this->admin);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Listing::where('external_source', 'giftcard')->count());
    }

    public function test_senza_azienda_venditrice_configurata_non_si_pubblica(): void
    {
        config(['giftcards.seller_company_id' => null]);
        $p = $this->prodotto();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('GIFTCARD_SELLER_COMPANY_ID');
        $this->publisher()->publish($p, $this->admin);
    }

    public function test_categoria_inesistente_o_spenta_blocca(): void
    {
        $p = $this->prodotto();
        ListingCategory::where('slug', 'buoni')->update(['is_active' => false]);

        $this->expectException(RuntimeException::class);
        $this->publisher()->publish($p, $this->admin);
    }

    public function test_card_a_importo_variabile_si_pubblica_con_il_prezzo_del_minimo(): void
    {
        $this->driver->products = [FakeGiftCardDriver::variable('V', 500, 50000)];
        app(GiftCardCatalogSync::class)->run($this->driver);

        $listing = $this->publisher()->publish(GiftCardProduct::firstOrFail(), $this->admin);

        // La scheda mostra "da" 5,00 KY: il prezzo vero lo decide l'importo scelto.
        $this->assertSame(500, $listing->price_ky);
        $this->assertSame(100, $listing->ky_percentage);
        $this->assertTrue($listing->isGiftCard());
        $this->assertTrue($listing->isGiftCardVariabile());
    }

    public function test_card_variabile_con_intervallo_storto_non_si_pubblica(): void
    {
        $this->driver->products = [FakeGiftCardDriver::variable('V', 500, 50000)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        GiftCardProduct::query()->update(['variable_max_cents' => 100]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('intervallo');
        $this->publisher()->publish(GiftCardProduct::firstOrFail(), $this->admin);
    }

    public function test_card_non_piu_nel_catalogo_non_si_pubblica(): void
    {
        $p = $this->prodotto();
        $p->forceFill(['status' => 'unavailable'])->save();

        $this->expectException(RuntimeException::class);
        $this->publisher()->publish($p, $this->admin);
    }

    public function test_prezzo_sotto_il_minimo_dello_shop_blocca(): void
    {
        $p = $this->prodotto('PICCOLA', 50);

        $this->expectException(RuntimeException::class);
        $this->publisher()->publish($p, $this->admin);
    }

    public function test_prodotto_di_un_altro_ambiente_non_si_pubblica(): void
    {
        $p = $this->prodotto();          // importato in sandbox
        $this->driver->env = 'live';     // il server ora gira in produzione

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ambiente');
        $this->publisher()->publish($p, $this->admin);
    }

    public function test_fornitore_spento_blocca(): void
    {
        $p = $this->prodotto();
        $p->provider->forceFill(['is_active' => false])->save();

        $this->expectException(RuntimeException::class);
        $this->publisher()->publish($p->fresh(), $this->admin);
    }

    public function test_toglie_dalla_vetrina_sospende_la_scheda_e_riporta_in_bozza(): void
    {
        $p = $this->prodotto();
        $listing = $this->publisher()->publish($p, $this->admin);

        $this->publisher()->unpublish($p->fresh(), $this->admin);

        $this->assertSame('suspended', $listing->fresh()->status);
        $this->assertSame('draft', $p->fresh()->status);
    }

    public function test_cambio_prezzo_al_fornitore_riallinea_la_scheda_pubblicata(): void
    {
        $p = $this->prodotto();
        $listing = $this->publisher()->publish($p, $this->admin);

        $this->driver->products = [FakeGiftCardDriver::fixed('A-50', 6000)];
        $esito = app(GiftCardCatalogSync::class)->run($this->driver);

        $this->assertSame(1, $esito['repriced']);
        $this->assertSame(6000, $listing->fresh()->price_ky);
    }

    public function test_immagine_da_host_non_ammesso_non_viene_scaricata_ma_si_pubblica(): void
    {
        Storage::fake('public');
        Http::fake();
        $p = $this->prodotto('A-50', 5000, 'https://example.com/a.png');

        $listing = $this->publisher()->publish($p, $this->admin);

        Http::assertNothingSent();
        $this->assertEmpty($listing->images);
    }

    public function test_immagine_da_host_ammesso_viene_salvata_sul_nostro_disco(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Http::fake(['cdn.shoppycode.com/*' => Http::response($png, 200)]);
        $p = $this->prodotto('A-50', 5000, 'https://cdn.shoppycode.com/a.png');

        $listing = $this->publisher()->publish($p, $this->admin);

        $this->assertNotEmpty($listing->images);
        Storage::disk('public')->assertExists($listing->images[0]);
    }

    public function test_file_che_non_e_un_immagine_viene_scartato(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response('<html>no</html>', 200)]);
        $p = $this->prodotto('A-50', 5000, 'https://cdn.shoppycode.com/a.png');

        $listing = $this->publisher()->publish($p, $this->admin);

        $this->assertEmpty($listing->images);
    }
}

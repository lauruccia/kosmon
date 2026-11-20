<?php

namespace Tests\Feature\GiftCards;

use App\Models\Company;
use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\User;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/** Chiamate a GET /balance del fornitore: il minimo indispensabile. */
class GiftCardBalanceCallsTest extends TestCase
{
    use BuildsShopScenarios;
    use RefreshDatabase;

    private FakeGiftCardDriver $driver;
    private GiftCardProduct $product;
    private Listing $listing;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver();
        $registro = new GiftCardDrivers();
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$knm, $titolare] = $this->makeSeller(saldo: 1000000);
        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'root-' . Str::random(6) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'role' => 'system-superadmin', 'is_active' => true,
            'is_super_admin' => true, 'email_verified_at' => now(),
        ]);
        ListingCategory::create(['parent_id' => null, 'slug' => 'gift-card', 'name' => 'Gift Card', 'is_active' => true, 'sort_order' => 0]);
        config([
            'giftcards.seller_company_id'       => $knm->id,
            'giftcards.category_slug'           => 'gift-card',
            'giftcards.providers.shoppy.driver' => FakeGiftCardDriver::class,
        ]);

        $this->driver->products = [FakeGiftCardDriver::fixed('AMAZON-50', 5000, 4850)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        $this->product = GiftCardProduct::where('external_code', 'AMAZON-50')->firstOrFail();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product, $titolare);
        $this->driver->balanceCalls = 0;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function compra(): void
    {
        [$u, $c] = $this->makeBuyer(100000);
        app(GiftCardPurchaseService::class)->buy($c, $u, $this->listing->fresh(), (string) Str::uuid(), '127.0.0.1');
    }

    public function test_senza_saldo_memorizzato_il_primo_acquisto_lo_legge_una_volta_poi_basta(): void
    {
        $this->compra();
        $this->assertSame(1, $this->driver->balanceCalls);

        $this->compra();
        $this->compra();
        $this->assertSame(1, $this->driver->balanceCalls, 'Con un saldo recente non si richiama il fornitore');
    }

    public function test_ogni_card_consegnata_scala_il_saldo_memorizzato(): void
    {
        $this->driver->balanceCents = 100000;
        $this->compra();
        $prima = GiftCardProvider::first()->last_balance_cents;

        $this->compra();

        $this->assertSame($prima - 5000, (int) GiftCardProvider::first()->last_balance_cents);
    }

    public function test_saldo_memorizzato_vecchio_o_insufficiente_si_rilegge(): void
    {
        $this->compra();
        $this->assertSame(1, $this->driver->balanceCalls);

        // Troppo vecchio: si rilegge.
        Carbon::setTestNow(now()->addHours(5));
        $this->compra();
        $this->assertSame(2, $this->driver->balanceCalls);

        // Memorizzato troppo basso per questa card: si rilegge dal vivo, non si rifiuta alla cieca.
        GiftCardProvider::query()->update(['last_balance_cents' => 100, 'last_balance_checked_at' => now()]);
        $this->compra();
        $this->assertSame(3, $this->driver->balanceCalls);
    }

    public function test_il_pannello_admin_non_chiama_il_fornitore_se_il_saldo_e_noto(): void
    {
        $this->compra();
        $this->driver->balanceCalls = 0;

        $this->actingAs($this->admin)->get(route('admin.giftcards.index'))->assertOk()->assertSee('Aggiorna saldo ora');
        $this->assertSame(0, $this->driver->balanceCalls);

        $this->actingAs($this->admin)->get(route('admin.giftcards.index', ['aggiorna' => 1]))->assertOk();
        $this->assertSame(1, $this->driver->balanceCalls);
    }

    public function test_il_controllo_programmato_resta_una_lettura_ogni_3_ore(): void
    {
        $evento = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'giftcards:check-balance'));

        $this->assertNotNull($evento);
        $this->assertSame('0 */3 * * *', $evento->expression);
    }
}

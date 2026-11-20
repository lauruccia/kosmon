<?php

namespace Tests\Feature\GiftCards;

use App\Models\Account;
use App\Models\Company;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseLimits;
use App\Services\GiftCards\GiftCardPurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/** Quante volte un conto puo' comprare la stessa card (limite deciso dall'admin). */
class GiftCardPurchaseLimitsTest extends TestCase
{
    use BuildsShopScenarios;
    use RefreshDatabase;

    private FakeGiftCardDriver $driver;

    private Company $knm;

    private GiftCardProduct $product;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver;
        $registro = new GiftCardDrivers;
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$this->knm, $titolare] = $this->makeSeller(saldo: 1000000);

        User::create([
            'name' => 'Admin', 'email' => 'root-'.Str::random(6).'@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'role' => 'system-superadmin', 'is_active' => true,
            'is_super_admin' => true, 'email_verified_at' => now(),
        ]);
        ListingCategory::create(['parent_id' => null, 'slug' => 'gift-card', 'name' => 'Gift Card', 'is_active' => true, 'sort_order' => 0]);

        config([
            'giftcards.seller_company_id' => $this->knm->id,
            'giftcards.category_slug' => 'gift-card',
            'giftcards.providers.shoppy.driver' => FakeGiftCardDriver::class,
        ]);

        $this->driver->products = [FakeGiftCardDriver::fixed('AMAZON-50', 5000, 4850)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        $this->product = GiftCardProduct::where('external_code', 'AMAZON-50')->firstOrFail();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product, $titolare);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function limite(?int $n, ?string $periodo): void
    {
        $this->product->forceFill(['purchase_limit_count' => $n, 'purchase_limit_period' => $periodo])->save();
        $this->product = $this->product->fresh();
    }

    private function compra(Account $conto, User $utente): GiftCardOrder
    {
        return app(GiftCardPurchaseService::class)->buy($conto, $utente, $this->listing->fresh(), (string) Str::uuid(), '127.0.0.1');
    }

    private function assertRifiutata(Account $conto, User $utente, string $contiene = ''): void
    {
        $prima = $conto->fresh()->available_balance;

        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva essere rifiutata dal limite');
        } catch (RuntimeException $e) {
            $this->assertMatchesRegularExpression('/già|limite/', $e->getMessage());
            $this->assertStringContainsString($contiene, $e->getMessage());
        }

        $this->assertSame($prima, $conto->fresh()->available_balance, 'Un rifiuto non deve muovere KY');
    }

    public function test_senza_limite_si_compra_quante_volte_si_vuole(): void
    {
        [$u, $c] = $this->makeBuyer(100000);

        foreach (range(1, 4) as $_) {
            $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $this->compra($c, $u)->status);
        }
    }

    public function test_una_sola_volta_in_totale(): void
    {
        $this->limite(1, 'total');
        [$u, $c] = $this->makeBuyer(100000);

        $this->compra($c, $u);

        Carbon::setTestNow(now()->addYears(3)); // "per sempre": il tempo non lo azzera
        $this->assertRifiutata($c, $u, 'una sola volta');
        $this->assertCount(1, $this->driver->calls);
    }

    public function test_una_al_mese_si_riapre_dal_primo_del_mese_dopo(): void
    {
        $this->limite(1, 'month');
        [$u, $c] = $this->makeBuyer(100000);

        Carbon::setTestNow(Carbon::parse('2026-11-10 12:00'));
        $this->compra($c, $u);
        $this->assertRifiutata($c, $u, '1 dicembre 2026');

        Carbon::setTestNow(Carbon::parse('2026-11-30 23:59'));
        $this->assertRifiutata($c, $u);

        Carbon::setTestNow(Carbon::parse('2026-12-01 00:01'));
        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $this->compra($c, $u)->status);
    }

    public function test_piu_volte_nel_periodo_poi_basta(): void
    {
        $this->limite(2, 'month');
        [$u, $c] = $this->makeBuyer(100000);

        Carbon::setTestNow(Carbon::parse('2026-11-05 10:00'));
        $this->compra($c, $u);
        $this->compra($c, $u);
        $this->assertRifiutata($c, $u);
    }

    public function test_semestre_solare(): void
    {
        $this->limite(1, 'semester');
        [$u, $c] = $this->makeBuyer(100000);

        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00'));
        $this->compra($c, $u);

        Carbon::setTestNow(Carbon::parse('2026-06-30 23:00'));
        $this->assertRifiutata($c, $u, '1 luglio 2026');

        Carbon::setTestNow(Carbon::parse('2026-07-01 08:00'));
        $this->compra($c, $u);

        Carbon::setTestNow(Carbon::parse('2026-12-31 08:00'));
        $this->assertRifiutata($c, $u, '1 gennaio 2027');
    }

    public function test_anno_solare(): void
    {
        $this->limite(1, 'year');
        [$u, $c] = $this->makeBuyer(100000);

        Carbon::setTestNow(Carbon::parse('2026-02-01 10:00'));
        $this->compra($c, $u);

        Carbon::setTestNow(Carbon::parse('2026-12-31 10:00'));
        $this->assertRifiutata($c, $u);

        Carbon::setTestNow(Carbon::parse('2027-01-01 10:00'));
        $this->compra($c, $u);
    }

    public function test_il_limite_e_per_conto_non_per_tutti(): void
    {
        $this->limite(1, 'total');
        [$u1, $c1] = $this->makeBuyer(100000);
        [$u2, $c2] = $this->makeBuyer(100000);

        $this->compra($c1, $u1);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $this->compra($c2, $u2)->status);
    }

    public function test_un_acquisto_rimborsato_restituisce_il_posto(): void
    {
        $this->limite(1, 'total');
        [$u, $c] = $this->makeBuyer(100000);

        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(400, ['error' => 'invalid_product', 'note' => 'no'], 'Shoppy');
        $gc = $this->compra($c, $u);
        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $gc->status);

        $this->driver->onPlaceOrder = null;
        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $this->compra($c, $u)->status);
    }

    public function test_un_acquisto_in_attesa_della_quota_occupa_il_posto_finche_non_scade(): void
    {
        $this->limite(1, 'total');
        PaymentGateway::create([
            'company_id' => $this->knm->id, 'provider' => PaymentGateway::PROVIDER_STRIPE, 'is_active' => true,
            'credentials' => ['secret_key' => 'sk_test_fake'],
        ]);
        $this->product->forceFill(['ky_percentage' => 50])->save();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product->fresh(), User::where('is_super_admin', true)->first());
        [$u, $c] = $this->makeBuyer(100000);

        $gc = $this->compra($c, $u);
        $this->assertSame(GiftCardOrder::STATUS_AWAITING_PAYMENT, $gc->status);

        // Finche' e' dentro i 60 minuti il posto e' occupato.
        $this->assertRifiutata($c, $u);

        // Scaduto: si libera da solo, senza aspettare il cron, e il cliente puo' riprovare.
        Carbon::setTestNow(now()->addMinutes(61));
        $nuovo = $this->compra($c, $u);
        $this->assertSame(GiftCardOrder::STATUS_AWAITING_PAYMENT, $nuovo->status);
        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $gc->refresh()->status);
        // I KY del primo tentativo sono tornati: resta addebitato solo il secondo (50%).
        $this->assertSame(97500, $c->fresh()->available_balance);
    }

    public function test_la_scheda_dice_quante_ne_restano_e_quando_riparte(): void
    {
        $this->limite(1, 'month');
        [$u, $c] = $this->makeBuyer(100000);

        Carbon::setTestNow(Carbon::parse('2026-11-10 12:00'));
        $limiti = app(GiftCardPurchaseLimits::class);

        $prima = $limiti->summary($c, $this->product);
        $this->assertSame(0, $prima['used']);
        $this->assertFalse($prima['reached']);

        $this->compra($c, $u);
        $dopo = $limiti->summary($c, $this->product->fresh());
        $this->assertTrue($dopo['reached']);
        $this->assertSame('2026-12-01', $dopo['resets_at']->toDateString());
        $this->assertSame('1 volta al mese', $dopo['label']);

        $this->actingAs($u)->get(route('portal.shop.show', $this->listing))
            ->assertOk()->assertSee('1 dicembre 2026');
    }

    public function test_la_cassa_rifiuta_prima_di_mostrare_il_totale(): void
    {
        $this->limite(1, 'total');
        [$u, $c] = $this->makeBuyer(100000);
        $this->compra($c, $u);

        $this->actingAs($u)->get(route('portal.shop.buy.form', $this->listing))
            ->assertRedirect(route('portal.shop.show', $this->listing))
            ->assertSessionHas('portal_error');
    }

    public function test_un_limite_incompleto_si_ignora(): void
    {
        $this->limite(3, null);
        [$u, $c] = $this->makeBuyer(100000);

        foreach (range(1, 4) as $_) {
            $this->compra($c, $u);
        }

        $this->assertTrue(true);
    }
}

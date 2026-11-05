<?php

namespace Tests\Feature\GiftCards;

use App\Models\Account;
use App\Models\Company;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\User;
use App\Notifications\GiftCardAdminAlert;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use App\Services\GiftCards\ProviderOrder;
use App\Services\GiftCards\ProviderTransactionGroup;
use App\Services\GiftCards\ShoppyDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/**
 * I dati che il fornitore ci restituisce vengono salvati e usati: premi,
 * margine, IVA, saldi, giacenza, riconciliazione con /transactions.
 */
class GiftCardAccountingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private FakeGiftCardDriver $driver;
    private Company $knm;
    private User $admin;
    private GiftCardProduct $product;
    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver();
        $registro = new GiftCardDrivers();
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$this->knm, $titolare] = $this->makeSeller(saldo: 1000000);

        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin-' . Str::random(6) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'role' => 'system-superadmin', 'is_active' => true,
            'is_super_admin' => true, 'email_verified_at' => now(),
        ]);

        ListingCategory::create(['parent_id' => null, 'slug' => 'gift-card', 'name' => 'Gift Card', 'is_active' => true, 'sort_order' => 0]);

        config([
            'giftcards.seller_company_id' => $this->knm->id,
            'giftcards.category_slug'     => 'gift-card',
            'giftcards.providers.shoppy.driver' => FakeGiftCardDriver::class,
        ]);

        $this->driver->products = [FakeGiftCardDriver::fixed('AMAZON-50', 5000, 5000)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        $this->product = GiftCardProduct::where('external_code', 'AMAZON-50')->firstOrFail();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product, $titolare);
    }

    private function compra(int $saldo = 100000): GiftCardOrder
    {
        [$utente, $conto] = $this->makeBuyer($saldo);

        return app(GiftCardPurchaseService::class)->buy($conto, $utente, $this->listing->fresh(), (string) Str::uuid(), '127.0.0.1');
    }

    private function ordine(string $numero, int $face, int $cost, ?int $earned, ?int $used = null, string $margin = 'reward', string $vat = 'MPV', int $vatBp = 0): ProviderOrder
    {
        return new ProviderOrder($numero, ProviderOrder::STATUS_COMPLETED, 'AMAZON-50', $face, $cost, 'COD-1', null, null, null, $earned, null, $used, $margin, $vat, $vatBp);
    }

    // ── Salvataggio dei dati del fornitore ────────────────────────────────

    public function test_la_consegna_salva_premi_margine_e_iva(): void
    {
        $this->driver->onPlaceOrder = fn () => $this->ordine('ORD-000200-1', 5000, 5000, 150, 0, 'reward', 'SPV', 2200);

        $gc = $this->compra();

        $this->assertSame(150, $gc->reward_earned_cents);
        $this->assertSame(0, $gc->reward_used_cents);
        $this->assertSame('reward', $gc->margin_type);
        $this->assertSame('SPV', $gc->vat_type);
        $this->assertSame(2200, $gc->vat_rate_bp);
        $this->assertSame(150, $gc->marginCents());
        // 50,00 con IVA 22% inclusa: 50 * 22 / 122 = 9,02
        $this->assertSame(902, $gc->vatIncludedCents());
        $this->assertSame('ORD-000200', $gc->providerGroup());
    }

    public function test_il_margine_sconto_e_la_differenza_fra_nominale_e_costo(): void
    {
        $this->driver->onPlaceOrder = fn () => $this->ordine('ORD-000201-1', 5000, 4850, null, null, 'discount');

        $gc = $this->compra();

        $this->assertSame(150, $gc->marginCents());
        $this->assertNull($gc->reward_earned_cents);
        $this->assertSame(0, $gc->vatIncludedCents());
    }

    public function test_senza_costo_noto_il_margine_non_si_inventa(): void
    {
        $gc = new GiftCardOrder(['status' => GiftCardOrder::STATUS_RESERVED, 'amount_cents' => 5000]);

        $this->assertNull($gc->marginCents());
    }

    // ── Premi ─────────────────────────────────────────────────────────────

    public function test_i_premi_non_si_usano_se_l_interruttore_e_spento(): void
    {
        $this->driver->rewardCents = 400;

        $this->compra();

        $this->assertSame([0], $this->driver->rewardsAsked);
    }

    public function test_con_l_interruttore_acceso_si_usano_i_premi_fino_al_costo(): void
    {
        config(['giftcards.use_rewards' => true]);
        $this->driver->rewardCents = 400;

        $this->compra();

        $this->assertSame([400], $this->driver->rewardsAsked);

        // premi piu' alti del costo: si copre al massimo il costo
        $this->driver->rewardCents = 999999;
        $this->compra();

        $this->assertSame(5000, $this->driver->rewardsAsked[1]);
    }

    // ── Giacenza ──────────────────────────────────────────────────────────

    public function test_senza_giacenza_non_si_addebita_niente(): void
    {
        $this->driver->stock = 0;
        [$utente, $conto] = $this->makeBuyer(100000);

        try {
            app(GiftCardPurchaseService::class)->buy($conto, $utente, $this->listing->fresh(), (string) Str::uuid(), '127.0.0.1');
            $this->fail('Doveva rifiutare.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('non è al momento disponibile', $e->getMessage());
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(0, GiftCardOrder::count());
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_giacenza_sconosciuta_non_ferma_la_vendita(): void
    {
        $this->driver->stock = null;

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $this->compra()->status);
    }

    // ── Driver Shoppy ─────────────────────────────────────────────────────

    private function shoppy(): ShoppyDriver
    {
        return new ShoppyDriver([
            'label' => 'Shoppy Code', 'base_url' => 'https://api.shoppycode.com/functions/v1/b2b-api-sandbox',
            'api_key' => 'sk_sandbox_x', 'api_secret' => 'ss_sandbox_y', 'timeout' => 5, 'max_attempts' => 1, 'backoff_ms' => [],
        ]);
    }

    public function test_il_driver_legge_premi_iva_e_saldo_premi(): void
    {
        Sleep::fake();
        Http::fake([
            '*/orders' => Http::response([
                'success' => true, 'order_number' => 'ORD-000112-1', 'status' => 'completed', 'product_code' => 'AMAZON-50',
                'face_value' => '50.00', 'client_price' => '48.50', 'margin_type' => 'discount', 'vat_type' => 'spv', 'vat_rate' => '22.00',
                'reward_earned' => '0.75', 'reward_used' => '5.00', 'voucher_code' => 'X', 'note' => null,
            ]),
            '*/balance' => Http::response([
                'success' => true, 'company' => 'Knm', 'membership_plan' => 'plus',
                'euro_balance' => ['accounting' => '1000.00', 'available' => '900.00', 'reserved' => '100.00'],
                'reward_balance' => ['accounting' => '50.00', 'available' => '45.00', 'reserved' => '5.00'],
            ]),
        ]);

        $o = $this->shoppy()->placeOrder('AMAZON-50', 5000, (string) Str::uuid(), 500);

        $this->assertSame(75, $o->rewardEarnedCents);
        $this->assertSame(500, $o->rewardUsedCents);
        $this->assertSame('discount', $o->marginType);
        $this->assertSame('SPV', $o->vatType);
        $this->assertSame(2200, $o->vatRateBp);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/orders') && $r['use_rewards'] === '5.00');

        $b = $this->shoppy()->balance();
        $this->assertSame(90000, $b->euroAvailableCents);
        $this->assertSame(10000, $b->euroReservedCents);
        $this->assertSame(4500, $b->rewardAvailableCents);
        $this->assertSame(500, $b->rewardReservedCents);
        $this->assertSame(5000, $b->rewardAccountingCents);
        $this->assertSame('plus', $b->plan);
    }

    public function test_il_driver_legge_tutte_le_pagine_delle_transazioni(): void
    {
        Sleep::fake();
        $gruppo = fn (string $n) => ['order_group_number' => $n, 'status' => 'completed', 'created_at' => '2026-11-03T12:00:00Z',
            'total_items' => 1, 'total_face_value' => '50.00', 'total_client_price' => '48.50', 'total_reward_used' => '0.00', 'total_reward_earned' => '0.75'];

        Http::fake(function ($request) use ($gruppo) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return Http::response([
                'success' => true, 'total_pages' => 2, 'page' => (int) $q['page'],
                'transactions' => [$gruppo((int) $q['page'] === 1 ? 'ORD-000001' : 'ORD-000002')],
            ]);
        });

        $gruppi = $this->shoppy()->transactions('2026-10-01', '2026-11-04');

        $this->assertCount(2, $gruppi);
        $this->assertSame('ORD-000002', $gruppi[1]->groupNumber);
        $this->assertSame(4850, $gruppi[0]->totalClientPriceCents);
        $this->assertSame(75, $gruppi[0]->rewardEarnedCents);
    }

    // ── Riconciliazione ───────────────────────────────────────────────────

    private function gruppo(string $n, int $items, int $face, int $cost, int $earned, string $status = 'completed'): ProviderTransactionGroup
    {
        return new ProviderTransactionGroup($n, $status, $items, $face, $cost, 0, $earned, now()->subDay()->toIso8601String());
    }

    public function test_riconciliazione_senza_differenze_non_avvisa(): void
    {
        Notification::fake();
        $this->driver->onPlaceOrder = fn () => $this->ordine('ORD-000300-1', 5000, 5000, 150);
        $this->compra();
        $this->driver->groups = [$this->gruppo('ORD-000300', 1, 5000, 5000, 150)];

        $this->artisan('giftcards:reconcile-provider')->assertSuccessful();

        Notification::assertNotSentTo($this->admin, GiftCardAdminAlert::class);
        $this->assertNotNull(GiftCardProvider::first()->last_reconciled_at);
    }

    public function test_riconciliazione_avvisa_se_i_premi_non_tornano(): void
    {
        Notification::fake();
        Cache::flush();
        $this->driver->onPlaceOrder = fn () => $this->ordine('ORD-000301-1', 5000, 5000, 150);
        $this->compra();
        $this->driver->groups = [$this->gruppo('ORD-000301', 1, 5000, 5000, 100)];

        $this->artisan('giftcards:reconcile-provider')->assertSuccessful();

        Notification::assertSentTo($this->admin, GiftCardAdminAlert::class);
    }

    public function test_riconciliazione_avvisa_di_un_acquisto_che_da_noi_non_c_e(): void
    {
        Notification::fake();
        Cache::flush();
        $this->driver->groups = [$this->gruppo('ORD-000999', 1, 2500, 2500, 0)];

        $this->artisan('giftcards:reconcile-provider')->assertSuccessful();

        Notification::assertSentTo($this->admin, GiftCardAdminAlert::class);
    }

    public function test_riconciliazione_ignora_prenotazioni_e_annullati(): void
    {
        Notification::fake();
        Cache::flush();
        $this->driver->groups = [
            $this->gruppo('ORD-000998', 1, 2500, 2500, 0, 'reserved'),
            $this->gruppo('ORD-000997', 1, 2500, 2500, 0, 'cancelled'),
        ];

        $this->artisan('giftcards:reconcile-provider')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_riconciliazione_avvisa_di_una_card_consegnata_che_il_fornitore_non_elenca(): void
    {
        Notification::fake();
        Cache::flush();
        $this->driver->onPlaceOrder = fn () => $this->ordine('ORD-000302-1', 5000, 5000, 150);
        $gc = $this->compra();
        $gc->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->driver->groups = [];

        $this->artisan('giftcards:reconcile-provider')->assertSuccessful();

        Notification::assertSentTo($this->admin, GiftCardAdminAlert::class);
    }

    // ── Pannello ──────────────────────────────────────────────────────────

    public function test_il_pannello_mostra_margine_premi_e_iva(): void
    {
        $this->driver->rewardCents = 1234;
        $this->driver->onPlaceOrder = fn () => $this->ordine('ORD-000400-1', 5000, 5000, 150, 0, 'reward', 'SPV', 2200);
        $this->compra();

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.index', ['stato' => 'all']));

        $r->assertOk();
        $r->assertSee('Card consegnate da inizio mese');
        $r->assertSee('Monouso (SPV)', false);
        $r->assertSee('1,50');       // margine
        $r->assertSee('9,02');       // IVA contenuta
        $r->assertSee('12,34');      // premi accumulati
        $r->assertSee('premi 3%', false);
    }

    public function test_il_pannello_segnala_le_card_non_per_l_italia(): void
    {
        $this->product->forceFill(['country_language' => 'FR_FR'])->save();

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.index', ['stato' => 'all']));

        $r->assertSee('non per l\'Italia', false);
    }
}

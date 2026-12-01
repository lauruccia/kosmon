<?php

namespace Tests\Feature\GiftCards;

use App\Models\Account;
use App\Models\Company;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\MarketplaceOrderPayment;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/**
 * Card pagate in parte in euro (20/11/2026): la regola da difendere e' una
 * sola - il fornitore si chiama SOLO a quota in euro incassata.
 */
class GiftCardMixedPaymentTest extends TestCase
{
    use BuildsShopScenarios;
    use RefreshDatabase;

    private FakeGiftCardDriver $driver;

    private Company $knm;

    private Account $knmAccount;

    private User $titolare;

    private GiftCardProduct $product;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver;
        $registro = new GiftCardDrivers;
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$this->knm, $this->titolare, $this->knmAccount] = $this->makeSeller(saldo: 1000000);

        // Il rimborso lo firma un super admin (come in produzione).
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
    }

    /** Pubblica la card con la percentuale in KY voluta (Stripe attivo, salvo diversa richiesta). */
    private function pubblica(int $pct, bool $stripe = true): void
    {
        if ($stripe) {
            $this->stripe();
        }

        $this->product->forceFill(['ky_percentage' => $pct])->save();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product->fresh(), $this->titolare);
    }

    private function stripe(): PaymentGateway
    {
        return PaymentGateway::create([
            'company_id' => $this->knm->id,
            'provider' => PaymentGateway::PROVIDER_STRIPE,
            'is_active' => true,
            'credentials' => ['secret_key' => 'sk_test_fake'],
        ]);
    }

    private function compra(Account $conto, User $utente): GiftCardOrder
    {
        return app(GiftCardPurchaseService::class)->buy($conto, $utente, $this->listing->fresh(), (string) Str::uuid(), '127.0.0.1');
    }

    private function pagamento(GiftCardOrder $gc): MarketplaceOrderPayment
    {
        return MarketplaceOrderPayment::where('order_id', $gc->order_id)->firstOrFail();
    }

    /** Segna la quota come incassata, come fa il ritorno da Stripe. */
    private function incassa(GiftCardOrder $gc): MarketplaceOrderPayment
    {
        $p = $this->pagamento($gc);
        $p->update(['status' => MarketplaceOrderPayment::STATUS_PAID, 'paid_at' => now()]);

        return $p->refresh();
    }

    // ── La regola: il fornitore non si chiama prima del pagamento ────────

    public function test_card_al_50_addebita_i_ky_e_aspetta_la_quota_senza_chiamare_il_fornitore(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_AWAITING_PAYMENT, $gc->status);
        $this->assertSame(2500, $gc->ky_charged_cents);
        $this->assertSame(2500, $gc->eur_charged_cents);
        $this->assertSame(97500, $conto->fresh()->available_balance);
        $this->assertCount(0, $this->driver->calls, 'Il fornitore non va chiamato prima dei soldi');
        $this->assertNull($gc->voucher()->first());

        $this->assertEqualsWithDelta(60, now()->diffInMinutes($gc->payment_expires_at, false), 1);

        $ordine = Order::findOrFail($gc->order_id);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $ordine->status);
        $this->assertSame(2500, (int) $ordine->total_eur);

        $p = $this->pagamento($gc);
        $this->assertSame(2500, (int) $p->amount);
        $this->assertSame(MarketplaceOrderPayment::STATUS_PENDING, $p->status);
    }

    public function test_quota_pagata_compra_la_card_una_volta_sola(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        $p = $this->incassa($gc);
        $service = app(GiftCardPurchaseService::class);

        $dopo = $service->onQuotaPaid($p);
        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $dopo->status);
        $this->assertNotNull($dopo->voucher()->first());

        // Ritorno del cliente + cron + pulsante admin: tutti insieme non comprano due volte.
        $service->onQuotaPaid($p->refresh());
        $service->reconcile($dopo->refresh());
        $this->assertCount(1, $this->driver->calls);
    }

    public function test_senza_stripe_la_card_con_quota_in_euro_si_rifiuta_prima_di_muovere_i_ky(): void
    {
        $this->pubblica(50);
        PaymentGateway::query()->delete();
        [$utente, $conto] = $this->makeBuyer(100000);

        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('non è al momento disponibile', $e->getMessage());
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(0, GiftCardOrder::count());
        $this->assertSame(0, Order::count());
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_la_card_al_100_non_cambia_e_non_scrive_le_colonne_nuove(): void
    {
        $this->pubblica(100, stripe: false);
        [$utente, $conto] = $this->makeBuyer(100000);

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->status);
        $this->assertSame(0, (int) $gc->eur_charged_cents);
        $this->assertNull($gc->payment_expires_at);
        $this->assertSame(0, MarketplaceOrderPayment::count());
    }

    public function test_pubblicare_con_quota_in_euro_senza_stripe_e_rifiutato(): void
    {
        $this->product->forceFill(['ky_percentage' => 50])->save();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stripe');

        app(GiftCardPublisher::class)->publish($this->product->fresh(), $this->titolare);
    }

    public function test_senza_stripe_dell_azienda_si_usa_quello_della_piattaforma(): void
    {
        // Come in produzione: la chiave Stripe e' quella delle KYCard (.env), Knm non ha il suo.
        config(['services.stripe.secret' => 'sk_test_piattaforma']);
        $this->product->forceFill(['ky_percentage' => 50])->save();

        $listing = app(GiftCardPublisher::class)->publish($this->product->fresh(), $this->titolare);

        $this->assertSame(GiftCardProduct::STATUS_PUBLISHED, $this->product->fresh()->status);
        $this->assertSame(50, (int) $listing->fresh()->ky_percentage);

        $gateway = PaymentGateway::where('company_id', $this->knm->id)
            ->where('provider', PaymentGateway::PROVIDER_STRIPE)->firstOrFail();
        $this->assertTrue($gateway->usesPlatformStripe());
        $this->assertTrue($gateway->is_configured);
        $this->assertSame('sk_test_piattaforma', $gateway->credential('secret_key'));
        // La chiave non viene copiata nel database.
        $this->assertArrayNotHasKey('secret_key', $gateway->credentials);
    }

    // ── Scadenza a 60 minuti ─────────────────────────────────────────────

    public function test_quota_non_pagata_entro_60_minuti_annulla_e_restituisce_i_ky(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        // Prima della scadenza non si tocca niente.
        $service = app(GiftCardPurchaseService::class);
        $service->reconcile($gc->refresh());
        $this->assertSame(GiftCardOrder::STATUS_AWAITING_PAYMENT, $gc->refresh()->status);
        $this->assertSame(97500, $conto->fresh()->available_balance);

        Carbon::setTestNow(now()->addMinutes(61));
        $dopo = $service->reconcile($gc->refresh());

        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $dopo->status);
        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(Order::STATUS_CANCELLED, Order::findOrFail($gc->order_id)->status);
        $this->assertCount(0, $this->driver->calls);

        Carbon::setTestNow();
    }

    public function test_pagato_ma_mai_tornato_sul_sito_viene_consegnato_non_annullato(): void
    {
        $gateway = $this->stripe();
        $this->pubblica(50, stripe: false);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        $this->pagamento($gc)->update([
            'provider' => PaymentGateway::PROVIDER_STRIPE, 'payment_gateway_id' => $gateway->id,
            'provider_reference' => 'cs_test_1', 'status' => MarketplaceOrderPayment::STATUS_AWAITING_CONFIRMATION,
        ]);

        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response(['id' => 'cs_test_1', 'payment_status' => 'paid', 'status' => 'complete'])]);

        Carbon::setTestNow(now()->addMinutes(61));
        $dopo = app(GiftCardPurchaseService::class)->reconcile($gc->refresh());

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $dopo->status);
        $this->assertSame(97500, $conto->fresh()->available_balance);
        $this->assertCount(1, $this->driver->calls);

        Carbon::setTestNow();
    }

    public function test_se_stripe_non_risponde_alla_scadenza_non_si_annulla_al_buio(): void
    {
        $gateway = $this->stripe();
        $this->pubblica(50, stripe: false);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        $this->pagamento($gc)->update([
            'provider' => PaymentGateway::PROVIDER_STRIPE, 'payment_gateway_id' => $gateway->id,
            'provider_reference' => 'cs_test_2', 'status' => MarketplaceOrderPayment::STATUS_AWAITING_CONFIRMATION,
        ]);

        Http::fake(['api.stripe.com/*' => Http::response('boom', 500)]);

        Carbon::setTestNow(now()->addMinutes(61));
        $dopo = app(GiftCardPurchaseService::class)->reconcile($gc->refresh());

        $this->assertSame(GiftCardOrder::STATUS_AWAITING_PAYMENT, $dopo->status);
        $this->assertSame(97500, $conto->fresh()->available_balance);

        Carbon::setTestNow();
    }

    public function test_sessione_ancora_aperta_alla_scadenza_viene_chiusa_poi_si_annulla(): void
    {
        $gateway = $this->stripe();
        $this->pubblica(50, stripe: false);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        $this->pagamento($gc)->update([
            'provider' => PaymentGateway::PROVIDER_STRIPE, 'payment_gateway_id' => $gateway->id,
            'provider_reference' => 'cs_test_3', 'status' => MarketplaceOrderPayment::STATUS_AWAITING_CONFIRMATION,
        ]);

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_test_3/expire' => Http::response(['id' => 'cs_test_3', 'status' => 'expired']),
            'api.stripe.com/v1/checkout/sessions/cs_test_3' => Http::sequence()
                ->push(['id' => 'cs_test_3', 'payment_status' => 'unpaid', 'status' => 'open'])
                ->push(['id' => 'cs_test_3', 'payment_status' => 'unpaid', 'status' => 'expired']),
        ]);

        Carbon::setTestNow(now()->addMinutes(61));
        $dopo = app(GiftCardPurchaseService::class)->reconcile($gc->refresh());

        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $dopo->status);
        $this->assertSame(100000, $conto->fresh()->available_balance);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/cs_test_3/expire'));

        Carbon::setTestNow();
    }

    public function test_pagamento_arrivato_dopo_la_chiusura_non_compra_e_avvisa_del_rimborso(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        Carbon::setTestNow(now()->addMinutes(61));
        app(GiftCardPurchaseService::class)->reconcile($gc->refresh());
        Carbon::setTestNow();

        $p = $this->incassa($gc);
        $dopo = app(GiftCardPurchaseService::class)->onQuotaPaid($p);

        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $dopo->status);
        $this->assertCount(0, $this->driver->calls, 'Una card chiusa non si compra piu\'');
    }

    // ── Solo Stripe ──────────────────────────────────────────────────────

    public function test_la_pagina_di_pagamento_di_una_card_offre_solo_stripe(): void
    {
        $this->pubblica(50);
        PaymentGateway::create([
            'company_id' => $this->knm->id, 'provider' => PaymentGateway::PROVIDER_BANK_TRANSFER, 'is_active' => true,
            'credentials' => ['iban' => 'IT60X0542811101000000123456', 'intestatario' => 'Knm'],
        ]);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        $r = $this->actingAs($utente)->get(route('portal.shop.orders.pay', $this->pagamento($gc)));

        $r->assertOk();
        $r->assertDontSee(route('portal.shop.orders.pay.bank', $this->pagamento($gc)), false);
    }

    public function test_il_bonifico_per_una_card_e_vietato(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        $this->actingAs($utente)
            ->post(route('portal.shop.orders.pay.bank', $this->pagamento($gc)))
            ->assertStatus(400);
    }

    public function test_la_sessione_stripe_di_una_card_scade_da_sola(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.test/x'])]);

        $this->actingAs($utente)
            ->post(route('portal.shop.orders.pay.stripe', $this->pagamento($gc)))
            ->assertRedirect('https://checkout.stripe.test/x');

        Http::assertSent(fn ($r) => isset($r->data()['expires_at']) && (int) $r->data()['expires_at'] > time() + 29 * 60);
        $this->assertTrue($gc->refresh()->payment_expires_at->gt(now()->addMinutes(30)));
    }

    public function test_non_si_apre_il_pagamento_di_una_card_scaduta(): void
    {
        $this->pubblica(50);
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);

        Carbon::setTestNow(now()->addMinutes(61));
        Http::fake();

        $this->actingAs($utente)
            ->post(route('portal.shop.orders.pay.stripe', $this->pagamento($gc)))
            ->assertRedirect();

        Http::assertNothingSent();
        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $gc->refresh()->status);

        Carbon::setTestNow();
    }

    // ── Impostazioni admin ───────────────────────────────────────────────

    public function test_admin_cambia_percentuale_e_limite_e_la_scheda_segue(): void
    {
        $this->pubblica(100, stripe: false);
        $this->stripe();
        $admin = User::create([
            'name' => 'Admin', 'email' => 'a-'.Str::random(5).'@t.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'role' => 'system-superadmin', 'is_active' => true,
            'is_super_admin' => true, 'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.giftcards.product-settings', $this->product), [
            'ky_percentage' => 75, 'purchase_limit_count' => 2, 'purchase_limit_period' => 'month',
        ])->assertSessionHas('portal_success');

        $p = $this->product->fresh();
        $this->assertSame(75, $p->kyPercentage());
        $this->assertSame(2, (int) $p->purchase_limit_count);
        $this->assertSame('month', $p->purchase_limit_period);
        $this->assertSame(75, (int) $this->listing->fresh()->ky_percentage);
        $this->assertSame(75, (int) $this->listing->fresh()->desired_ky_percentage);
    }

    public function test_admin_percentuale_non_valida_o_senza_stripe_e_rifiutata(): void
    {
        $this->pubblica(100, stripe: false);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'a-'.Str::random(5).'@t.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'role' => 'system-superadmin', 'is_active' => true,
            'is_super_admin' => true, 'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.giftcards.product-settings', $this->product), ['ky_percentage' => 33])
            ->assertSessionHasErrors('ky_percentage');

        // 50% senza Stripe attivo: non si salva.
        $this->actingAs($admin)->post(route('admin.giftcards.product-settings', $this->product), ['ky_percentage' => 50])
            ->assertSessionHas('portal_error');

        $this->assertSame(100, $this->product->fresh()->kyPercentage());
        $this->assertSame(100, (int) $this->listing->fresh()->ky_percentage);
    }

    public function test_un_utente_normale_non_puo_cambiare_le_impostazioni(): void
    {
        $this->pubblica(100, stripe: false);
        [$utente] = $this->makeBuyer(1000);

        $this->actingAs($utente)->post(route('admin.giftcards.product-settings', $this->product), ['ky_percentage' => 50])
            ->assertStatus(403);
    }

    private function adminSuper(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'a-'.Str::random(5).'@t.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'role' => 'system-superadmin', 'is_active' => true,
            'is_super_admin' => true, 'email_verified_at' => now(),
        ]);
    }

    public function test_salva_e_pubblica_dalla_bozza_con_una_sola_azione(): void
    {
        $this->stripe();

        $this->actingAs($this->adminSuper())->post(route('admin.giftcards.product-settings', $this->product), [
            'ky_percentage' => 50, 'purchase_limit_count' => 1, 'purchase_limit_period' => 'month', 'pubblica' => 1,
        ])->assertSessionHas('portal_success');

        $p = $this->product->fresh();
        $this->assertSame(GiftCardProduct::STATUS_PUBLISHED, $p->status);
        $this->assertNotNull($p->listing_id);
        $this->assertSame(50, (int) Listing::findOrFail($p->listing_id)->ky_percentage);
        $this->assertSame('month', $p->purchase_limit_period);
    }

    public function test_salva_e_pubblica_senza_stripe_salva_ma_non_pubblica_e_lo_dice(): void
    {
        $r = $this->actingAs($this->adminSuper())->post(route('admin.giftcards.product-settings', $this->product), [
            'ky_percentage' => 50, 'pubblica' => 1,
        ]);

        $r->assertSessionHas('portal_error');
        $this->assertStringContainsString('non è stata pubblicata', (string) session('portal_error'));
        $p = $this->product->fresh();
        $this->assertSame(GiftCardProduct::STATUS_DRAFT, $p->status);
        $this->assertNull($p->listing_id);
    }

    public function test_salvare_senza_il_flag_non_pubblica(): void
    {
        $this->actingAs($this->adminSuper())->post(route('admin.giftcards.product-settings', $this->product), ['ky_percentage' => 100])
            ->assertSessionHas('portal_success');

        $this->assertSame(GiftCardProduct::STATUS_DRAFT, $this->product->fresh()->status);
    }
}

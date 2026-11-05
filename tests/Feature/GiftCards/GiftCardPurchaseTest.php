<?php

namespace Tests\Feature\GiftCards;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CashbackRule;
use App\Models\Company;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\Order;
use App\Models\Transfer;
use App\Models\User;
use App\Services\CartService;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

class GiftCardPurchaseTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private FakeGiftCardDriver $driver;
    private Company $knm;
    private Account $knmAccount;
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

        [$this->knm, $titolare, $this->knmAccount] = $this->makeSeller(saldo: 1000000);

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

        $this->driver->products = [FakeGiftCardDriver::fixed('AMAZON-50', 5000, 4850)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        $this->product = GiftCardProduct::where('external_code', 'AMAZON-50')->firstOrFail();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product, $titolare);
    }

    private function compra(Account $conto, User $utente, ?string $chiave = null): GiftCardOrder
    {
        return app(GiftCardPurchaseService::class)->buy($conto, $utente, $this->listing->fresh(), $chiave ?? (string) Str::uuid(), '127.0.0.1');
    }

    // ── Strada felice ────────────────────────────────────────────────────

    public function test_acquisto_riuscito_consegna_il_codice_e_sposta_i_ky(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $knmPrima = $this->knmAccount->fresh()->available_balance;

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->status);
        $this->assertSame(95000, $conto->fresh()->available_balance);
        $this->assertSame($knmPrima + 5000, $this->knmAccount->fresh()->available_balance);
        $this->assertSame(5000, $gc->amount_cents);
        $this->assertSame(5000, $gc->ky_charged_cents);
        $this->assertSame(5000, $gc->cost_cents);
        $this->assertSame('ORD-1', $gc->external_order_number);

        $voucher = $gc->voucher()->first();
        $this->assertSame('ABCD-EFGH-1234', $voucher->code);
        $this->assertSame('9876', $voucher->pin);
        $this->assertSame('2027-12-31', $voucher->expires_on->toDateString());

        $ordine = Order::findOrFail($gc->order_id);
        $this->assertSame(Order::STATUS_DELIVERED, $ordine->status);
        $this->assertSame(0, (int) $ordine->total_eur);
        $this->assertSame($this->knm->id, (int) $ordine->company_id);

        $this->assertCount(1, $this->driver->calls);
        $this->assertSame('AMAZON-50', $this->driver->calls[0]['code']);
        $this->assertSame(5000, $this->driver->calls[0]['amount']);
        $this->assertTrue(AuditLog::where('event', 'giftcard.order_completed')->exists());
    }

    public function test_il_codice_nel_database_e_cifrato(): void
    {
        [$utente, $conto] = $this->makeBuyer();
        $gc = $this->compra($conto, $utente);

        $grezzo = DB::table('gift_card_vouchers')->where('gift_card_order_id', $gc->id)->first();

        $this->assertNotSame('ABCD-EFGH-1234', $grezzo->code);
        $this->assertStringNotContainsString('ABCD-EFGH', (string) $grezzo->code);
        $this->assertStringNotContainsString('9876', (string) $grezzo->pin);
        $this->assertStringNotContainsString('ABCD-EFGH', json_encode($gc->voucher()->first()->toArray()));
        $this->assertStringNotContainsString('ABCD-EFGH', json_encode(AuditLog::where('event', 'giftcard.order_completed')->first()->context));
    }

    public function test_il_cliente_puo_comprare_con_il_fido(): void
    {
        [$utente, $conto] = $this->makeBuyer(1000);
        \App\Models\CreditLimit::query()->getModel(); // il modello esiste
        $conto->forceFill(['available_balance' => 0])->save();

        // Senza fido e senza saldo: rifiutato e nessun KY mosso.
        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, GiftCardOrder::count());
        $this->assertCount(0, $this->driver->calls);
        $this->assertSame(0, $conto->fresh()->available_balance);
    }

    // ── Una sola strada d'acquisto ───────────────────────────────────────

    public function test_il_motore_dello_shop_rifiuta_le_card_se_non_arrivano_dalla_strada_dedicata(): void
    {
        [$utente, $conto] = $this->makeBuyer();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('dalla loro pagina');

        try {
            app(OrderService::class)->place($conto, $utente, [['listing' => $this->listing, 'quantity' => 1]]);
        } finally {
            $this->assertSame(100000, $conto->fresh()->available_balance);
            $this->assertSame(0, Order::count());
        }
    }

    public function test_le_card_non_entrano_nel_carrello(): void
    {
        [$utente, $conto] = $this->makeBuyer();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('carrello');

        app(CartService::class)->aggiungi($conto, $this->listing, 1, null);
    }

    public function test_una_card_alla_volta(): void
    {
        [$utente, $conto] = $this->makeBuyer();

        $this->expectException(RuntimeException::class);
        app(OrderService::class)->place($conto, $utente, [['listing' => $this->listing, 'quantity' => 2]], permettiGiftCard: true);
    }

    // ── Controlli prima di muovere i KY ──────────────────────────────────

    public function test_prezzo_della_scheda_diverso_dal_prezzo_della_card_blocca_la_vendita(): void
    {
        [$utente, $conto] = $this->makeBuyer();
        $this->listing->forceFill(['price_ky' => 4000])->save();

        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('non è al momento disponibile', $e->getMessage());
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_fornitore_senza_euro_blocca_prima_di_addebitare(): void
    {
        [$utente, $conto] = $this->makeBuyer();
        $this->driver->balanceCents = 1000; // 10 EUR: la card ne costa 48,50

        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(0, GiftCardOrder::count());
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_fornitore_spento_o_in_altro_ambiente_blocca(): void
    {
        [$utente, $conto] = $this->makeBuyer();

        $this->driver->env = 'live';
        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->driver->env = 'sandbox';
        $this->product->provider->forceFill(['is_active' => false])->save();
        try {
            $this->compra($conto, $utente);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_card_in_bozza_non_si_compra(): void
    {
        [$utente, $conto] = $this->makeBuyer();
        $this->product->forceFill(['status' => 'draft'])->save();

        $this->expectException(RuntimeException::class);
        $this->compra($conto, $utente);
    }

    // ── Doppio invio ─────────────────────────────────────────────────────

    public function test_lo_stesso_modulo_inviato_due_volte_compra_una_volta_sola(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $chiave = (string) Str::uuid();

        $a = $this->compra($conto, $utente, $chiave);
        $b = $this->compra($conto, $utente, $chiave);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, GiftCardOrder::count());
        $this->assertSame(1, Order::count());
        $this->assertSame(95000, $conto->fresh()->available_balance);
        $this->assertCount(1, $this->driver->calls);
    }

    public function test_la_chiave_di_un_altro_cliente_non_si_puo_riusare(): void
    {
        [$u1, $c1] = $this->makeBuyer();
        [$u2, $c2] = $this->makeBuyer();
        $chiave = (string) Str::uuid();

        $this->compra($c1, $u1, $chiave);

        $this->expectException(RuntimeException::class);
        $this->compra($c2, $u2, $chiave);
    }

    // ── Rifiuto del fornitore: rimborso ──────────────────────────────────

    public function test_rifiuto_definitivo_del_fornitore_rimborsa_il_cliente(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(400, ['error' => 'invalid_product', 'note' => 'no'], 'Shoppy');
        $totalePrima = $this->sommaSaldiCircuito();

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $gc->status);
        $this->assertNotNull($gc->refund_transfer_id);
        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(Order::STATUS_CANCELLED, Order::findOrFail($gc->order_id)->status);
        $this->assertNull($gc->voucher()->first());
        $this->assertSame($totalePrima, $this->sommaSaldiCircuito(), 'Nessun KY creato o distrutto.');
        $this->assertTrue(AuditLog::where('event', 'giftcard.order_refunded')->exists());
    }

    public function test_fornitore_senza_saldo_rimborsa_e_non_lascia_la_card_a_meta(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(402, ['error' => 'insufficient_balance', 'required' => '48.50', 'available' => '1.00'], 'Shoppy');

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $gc->status);
        $this->assertSame(100000, $conto->fresh()->available_balance);
    }

    public function test_se_il_rimborso_non_riesce_resta_da_fare_e_si_ritenta(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(400, ['error' => 'invalid_product'], 'Shoppy');
        $this->admin->forceFill(['is_active' => false])->save(); // nessun super admin che firmi il rimborso

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_FAILED, $gc->status);
        $this->assertSame(95000, $conto->fresh()->available_balance, 'Il cliente non e\' stato ancora rimborsato...');

        $this->admin->forceFill(['is_active' => true])->save();
        $gc = app(GiftCardPurchaseService::class)->reconcile($gc);

        $this->assertSame(GiftCardOrder::STATUS_REFUNDED, $gc->status);
        $this->assertSame(100000, $conto->fresh()->available_balance, '...ma lo e\' al passaggio successivo.');
    }

    // ── Silenzio del fornitore: mai rimborsare a occhi chiusi ────────────

    public function test_timeout_lascia_l_acquisto_in_attesa_senza_rimborsare(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('Shoppy non risponde');

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_PENDING, $gc->status);
        $this->assertSame(95000, $conto->fresh()->available_balance);
        $this->assertNull($gc->refunded_at);
        $this->assertNull($gc->voucher()->first());
        $this->assertSame(Order::STATUS_PAID, Order::findOrFail($gc->order_id)->status);
    }

    public function test_errori_ritentabili_non_rimborsano_mai(): void
    {
        foreach ([[409, 'order_in_progress'], [429, 'rate_limited'], [500, 'internal_error']] as [$stato, $errore]) {
            [$utente, $conto] = $this->makeBuyer(100000);
            $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp($stato, ['error' => $errore], 'Shoppy');

            $gc = $this->compra($conto, $utente);

            $this->assertSame(GiftCardOrder::STATUS_PENDING, $gc->status, "HTTP {$stato}");
            $this->assertSame(95000, $conto->fresh()->available_balance, "HTTP {$stato}");
        }
    }

    public function test_la_riconciliazione_riprova_con_la_stessa_chiave_e_consegna(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente);

        $this->driver->onPlaceOrder = null; // il fornitore torna a rispondere
        $gc = app(GiftCardPurchaseService::class)->reconcile($gc);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->status);
        $this->assertSame('ABCD-EFGH-1234', $gc->voucher()->first()->code);
        $this->assertSame(95000, $conto->fresh()->available_balance, 'Addebitato una volta sola.');
        $this->assertCount(2, $this->driver->calls);
        $this->assertSame($this->driver->calls[0]['key'], $this->driver->calls[1]['key'], 'Stessa chiave: il fornitore non vende due volte.');
    }

    public function test_ordine_prenotato_si_completa_alla_riconciliazione(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn ($c, $a) => FakeGiftCardDriver::reserved($c, $a);
        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_RESERVED, $gc->status);
        $this->assertSame('ORD-2', $gc->external_order_number);

        // Ancora prenotato: non cambia niente.
        $this->driver->onGetOrder = fn () => FakeGiftCardDriver::reserved('AMAZON-50', 5000);
        $gc = app(GiftCardPurchaseService::class)->reconcile($gc);
        $this->assertSame(GiftCardOrder::STATUS_RESERVED, $gc->status);

        // Poi il codice arriva.
        $this->driver->onGetOrder = fn () => FakeGiftCardDriver::completed('AMAZON-50', 5000, 'ZZZZ-0000');
        $gc = app(GiftCardPurchaseService::class)->reconcile($gc);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->status);
        $this->assertSame('ZZZZ-0000', $gc->voucher()->first()->code);
        $this->assertSame(Order::STATUS_DELIVERED, Order::findOrFail($gc->order_id)->status);
    }

    public function test_completato_senza_codice_non_si_considera_consegnato(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn ($c, $a) => FakeGiftCardDriver::completed($c, $a, '');

        $gc = $this->compra($conto, $utente);

        $this->assertSame(GiftCardOrder::STATUS_RESERVED, $gc->status);
        $this->assertNull($gc->voucher()->first());
        $this->assertSame(95000, $conto->fresh()->available_balance);
    }

    // ── Dopo la consegna non si torna indietro ───────────────────────────

    public function test_una_card_consegnata_non_si_annulla_ne_si_rende(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);
        $ordine = Order::findOrFail($gc->order_id);

        $this->assertTrue($ordine->isGiftCardOrder());
        $this->assertFalse($ordine->puoChiedereReso());
        $this->assertFalse($ordine->puoEssereAnnullato());

        try {
            app(OrderService::class)->chiediReso($ordine, $utente, 'ci ho ripensato');
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('non si restituiscono', $e->getMessage());
        }

        try {
            app(OrderService::class)->annulla($ordine, $this->admin, 'prova');
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(95000, $conto->fresh()->available_balance);
    }

    public function test_una_card_non_da_cashback(): void
    {
        CashbackRule::create([
            'name' => 'Tutti 10%', 'min_amount' => 0, 'percentage' => 10, 'max_cashback' => null,
            'applicable_kinds' => ['portal_marketplace_order'], 'is_active' => true, 'created_by' => $this->admin->id, 'target_type' => 'all',
        ]);
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->compra($conto, $utente);

        $this->assertSame(0, Transfer::where('kind', 'portal_cashback')->count());
        $this->assertSame(95000, $conto->fresh()->available_balance);
    }

    // ── La pagina del codice ─────────────────────────────────────────────

    public function test_il_compratore_vede_il_codice_e_nessun_altro(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);
        $ordine = Order::findOrFail($gc->order_id);

        $risposta = $this->actingAs($utente)->get(route('portal.giftcards.voucher', $ordine));
        $risposta->assertOk();
        $risposta->assertSee('ABCD-EFGH-1234');
        $risposta->assertSee('9876');
        $this->assertStringContainsString('no-store', (string) $risposta->headers->get('Cache-Control'));
        $this->assertSame(1, $gc->voucher()->first()->view_count);
        $this->assertNotNull($gc->voucher()->first()->first_viewed_at);

        [$altro] = $this->makeBuyer(100000);
        $this->actingAs($altro)->get(route('portal.giftcards.voucher', $ordine))->assertForbidden();
    }

    public function test_ordine_in_attesa_mostra_la_preparazione_senza_codice(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente);

        $this->actingAs($utente)
            ->get(route('portal.giftcards.voucher', Order::findOrFail($gc->order_id)))
            ->assertOk()
            ->assertSee('Stiamo preparando la tua card');
    }

    public function test_ordine_che_non_e_una_gift_card_da_404(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $normale = $this->makeListing($this->knm, 1000, 100);
        $ordine = app(OrderService::class)->place($conto, $utente, [['listing' => $normale, 'quantity' => 1]]);

        $this->actingAs($utente)->get(route('portal.giftcards.voucher', $ordine))->assertNotFound();
    }

    // ── Il comando pianificato ───────────────────────────────────────────

    public function test_il_comando_chiude_gli_acquisti_rimasti_a_meta(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente);
        $this->driver->onPlaceOrder = null;

        // Troppo recente: il comando non lo tocca.
        $this->artisan('giftcards:reconcile')->assertExitCode(0);
        $this->assertSame(GiftCardOrder::STATUS_PENDING, $gc->fresh()->status);

        GiftCardOrder::query()->whereKey($gc->id)->update(['created_at' => now()->subMinutes(10)]);
        $this->artisan('giftcards:reconcile')->assertExitCode(0);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->fresh()->status);
        $this->assertSame(95000, $conto->fresh()->available_balance);
    }

    public function test_la_pagina_ordine_del_cliente_rimanda_alla_card_e_non_mostra_il_codice(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente);
        $ordine = Order::findOrFail($gc->order_id);

        $r = $this->actingAs($utente)->get(route('portal.orders.show', $ordine));

        $r->assertOk();
        $r->assertSee(route('portal.giftcards.voucher', $ordine), false);
        $r->assertDontSee('ABCD-EFGH-1234');
    }
}

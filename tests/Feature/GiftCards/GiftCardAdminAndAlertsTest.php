<?php

namespace Tests\Feature\GiftCards;

use App\Models\Account;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\Order;
use App\Models\User;
use App\Notifications\GiftCardAdminAlert;
use App\Notifications\GiftCardDeliveredNotification;
use App\Notifications\GiftCardSoldNotification;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/**
 * Il pannello admin delle gift card, la mail con il codice e gli avvisi agli
 * admin. Il filo comune: niente di tutto questo deve mai far perdere una
 * consegna o un rimborso, e il codice non deve uscire da dove deve stare.
 */
class GiftCardAdminAndAlertsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private FakeGiftCardDriver $driver;
    private User $admin;
    private $knm;
    private $knmAccount;
    private User $titolare;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver();
        $registro = new GiftCardDrivers();
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$this->knm, $this->titolare, $this->knmAccount] = $this->makeSeller(saldo: 1000000);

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
    }

    private function catalogo(array $prodotti): void
    {
        $this->driver->products = $prodotti;
        app(GiftCardCatalogSync::class)->run($this->driver);
    }

    private function pubblicata(string $codice = 'AMAZON-50', int $nominale = 5000): Listing
    {
        $this->catalogo([FakeGiftCardDriver::fixed($codice, $nominale, $nominale - 150)]);

        return app(GiftCardPublisher::class)->publish(GiftCardProduct::where('external_code', $codice)->firstOrFail(), $this->titolare);
    }

    private function compra(Account $conto, User $utente, Listing $scheda): GiftCardOrder
    {
        return app(GiftCardPurchaseService::class)->buy($conto, $utente, $scheda->fresh(), (string) Str::uuid(), '127.0.0.1');
    }

    // ── Pannello admin ───────────────────────────────────────────────────

    public function test_il_pannello_e_solo_per_il_backoffice(): void
    {
        [$cliente] = $this->makeBuyer();

        $this->actingAs($cliente)->get(route('admin.giftcards.index'))->assertStatus(403);
        $this->actingAs($cliente)->post(route('admin.giftcards.sync'))->assertStatus(403);
    }

    public function test_il_pannello_mostra_bozze_saldo_e_acquisti(): void
    {
        $this->driver->balanceCents = 123456;
        $scheda = $this->pubblicata('AMAZON-50');
        $this->catalogo([FakeGiftCardDriver::fixed('AMAZON-50', 5000), FakeGiftCardDriver::fixed('NETFLIX-25', 2500)]);
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->compra($conto, $utente, $scheda);

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.index', ['aggiorna' => 1]));

        $r->assertOk();
        $r->assertSee('1.234,56');             // saldo presso il fornitore
        $r->assertSee('NETFLIX-25');           // la bozza (scheda di default: bozze)
        $r->assertSee('Pubblica');
        $r->assertSee('Mario Rossi');          // l'acquisto
        $r->assertDontSee('ABCD-EFGH-1234');   // il codice non si vede mai qui
    }

    public function test_pubblica_e_ritira_dal_pannello(): void
    {
        $this->catalogo([FakeGiftCardDriver::fixed('A-50', 5000)]);
        $p = GiftCardProduct::firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.giftcards.publish', $p))->assertSessionHas('portal_success');
        $this->assertSame('published', $p->fresh()->status);
        $this->assertSame('active', Listing::findOrFail($p->fresh()->listing_id)->status);

        $this->actingAs($this->admin)->post(route('admin.giftcards.unpublish', $p))->assertSessionHas('portal_success');
        $this->assertSame('draft', $p->fresh()->status);
        $this->assertSame('suspended', Listing::findOrFail($p->fresh()->listing_id)->status);
    }

    public function test_pubblicare_dal_pannello_rispetta_le_regole_del_publisher(): void
    {
        $this->catalogo([FakeGiftCardDriver::fixed('PICCOLA', 50)]);   // prezzo sotto il minimo dello shop

        $this->actingAs($this->admin)
            ->post(route('admin.giftcards.publish', GiftCardProduct::firstOrFail()))
            ->assertSessionHas('portal_error');

        $this->assertSame('draft', GiftCardProduct::firstOrFail()->status);
    }

    public function test_pubblica_tutte_vuole_la_conferma_e_salta_le_card_che_non_si_possono_pubblicare(): void
    {
        $this->catalogo([
            FakeGiftCardDriver::fixed('A-50', 5000),
            FakeGiftCardDriver::fixed('B-25', 2500),
            FakeGiftCardDriver::fixed('PICCOLA', 50),
            FakeGiftCardDriver::variable('V-VAR', 500, 50000),
        ]);

        $this->actingAs($this->admin)->post(route('admin.giftcards.publish-all'))->assertSessionHasErrors('conferma');
        $this->assertSame(0, GiftCardProduct::where('status', 'published')->count());

        $this->actingAs($this->admin)->post(route('admin.giftcards.publish-all'), ['conferma' => 1])
            ->assertSessionHas('portal_success')
            ->assertSessionHas('portal_error');

        $this->assertSame(3, GiftCardProduct::where('status', 'published')->count());
        $this->assertSame('draft', GiftCardProduct::where('external_code', 'PICCOLA')->first()->status);
    }

    public function test_pubblica_tutte_non_tocca_le_card_di_un_altro_ambiente(): void
    {
        $this->catalogo([FakeGiftCardDriver::fixed('A-50', 5000)]);
        GiftCardProvider::query()->update(['environment' => 'live']);   // il server gira in sandbox

        $this->actingAs($this->admin)->post(route('admin.giftcards.publish-all'), ['conferma' => 1]);

        $this->assertSame(0, GiftCardProduct::where('status', 'published')->count());
    }

    public function test_la_sincronizzazione_dal_pannello_importa_in_bozza(): void
    {
        $this->driver->products = [FakeGiftCardDriver::fixed('A-50', 5000), FakeGiftCardDriver::variable('V', 500, 50000)];

        $this->actingAs($this->admin)->post(route('admin.giftcards.sync'))->assertSessionHas('portal_success');

        $this->assertSame(2, GiftCardProduct::where('status', 'draft')->count());
    }

    public function test_il_saldo_illeggibile_non_rompe_la_pagina(): void
    {
        $this->catalogo([FakeGiftCardDriver::fixed('A-50', 5000)]);
        GiftCardProvider::query()->update(['last_balance_cents' => 4200]);
        $this->driver->configured = false;

        $this->actingAs($this->admin)->get(route('admin.giftcards.index'))->assertOk()->assertSee('42,00');
    }

    public function test_riprova_dal_pannello_chiude_un_acquisto_fermo(): void
    {
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente, $scheda);
        $this->assertSame('pending', $gc->status);

        $this->driver->onPlaceOrder = null;
        $this->actingAs($this->admin)->post(route('admin.giftcards.retry', $gc))->assertSessionHas('portal_success');

        $this->assertSame('completed', $gc->fresh()->status);
    }

    private function operatore(array $permessi, string $slug): User
    {
        $ruolo = \App\Models\Role::firstOrCreate(['slug' => $slug], ['name' => $slug, 'scope' => 'system']);
        $ruolo->permissions()->syncWithoutDetaching(
            collect($permessi)->map(fn ($s) => \App\Models\Permission::firstOrCreate(['slug' => $s], ['name' => $s])->id)->all()
        );

        $u = User::create([
            'name' => 'Operatore', 'email' => 'op-' . Str::random(8) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'company_id' => null, 'is_active' => true,
            'email_verified_at' => now(), 'contract_signed_at' => now(),
        ]);
        $u->roles()->syncWithoutDetaching([$ruolo->id]);

        return $u->fresh();
    }

    public function test_un_operatore_ristretto_non_entra_nel_pannello_e_uno_pieno_si(): void
    {
        // Come il "Gestore Aziende e Prodotti": backoffice.access senza backoffice.full.
        $ristretto = $this->operatore(['backoffice.access', 'listings.read', 'listings.manage'], 'company-listings-operator');
        $this->assertFalse($ristretto->hasFullBackofficeAccess());

        $this->catalogo([FakeGiftCardDriver::fixed('A-50', 5000)]);
        $p = GiftCardProduct::firstOrFail();

        $this->actingAs($ristretto)->get(route('admin.giftcards.index'))->assertStatus(403);
        $this->actingAs($ristretto)->post(route('admin.giftcards.publish', $p))->assertStatus(403);
        $this->actingAs($ristretto)->post(route('admin.giftcards.publish-all'), ['conferma' => 1])->assertStatus(403);
        $this->assertSame('draft', $p->fresh()->status);

        $pieno = $this->operatore(['backoffice.access', 'backoffice.full'], 'backoffice-operator');
        $this->actingAs($pieno)->get(route('admin.giftcards.index'))->assertOk();
    }

    // ── Email al cliente ─────────────────────────────────────────────────

    public function test_alla_consegna_il_cliente_riceve_la_mail_col_codice(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->compra($conto, $utente, $scheda);

        Notification::assertSentTo($utente, GiftCardDeliveredNotification::class, function ($n) use ($utente) {
            $mail = $n->toMail($utente)->render();
            $this->assertStringContainsString('ABCD-EFGH-1234', (string) $mail);
            $this->assertStringContainsString('9876', (string) $mail);

            return true;
        });
    }

    public function test_alla_consegna_il_venditore_riceve_la_mail_senza_codice(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->compra($conto, $utente, $scheda);

        $titolareCassa = $this->knm->primaryBusinessAccount()->ownerUser;
        Notification::assertSentToTimes($titolareCassa, GiftCardSoldNotification::class, 1);
        Notification::assertSentTo($titolareCassa, GiftCardSoldNotification::class, function ($n) use ($titolareCassa) {
            $mail = (string) $n->toMail($titolareCassa)->render();
            $this->assertStringNotContainsString('ABCD-EFGH', $mail);
            $this->assertStringNotContainsString('9876', $mail);
            $this->assertStringContainsString('KY', $mail);
            $this->assertStringNotContainsString('ABCD', json_encode($n->toArray($titolareCassa)));

            return true;
        });
    }

    public function test_la_mail_al_venditore_non_parte_se_la_consegna_fallisce(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');

        $this->compra($conto, $utente, $scheda);

        Notification::assertNothingSentTo($this->knm->primaryBusinessAccount()->ownerUser);
    }

    public function test_il_codice_non_finisce_nella_notifica_del_database(): void
    {
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->compra($conto, $utente, $scheda);

        $riga = DB::table('notifications')->where('notifiable_id', $utente->id)->first();
        $this->assertNotNull($riga);
        $this->assertStringNotContainsString('ABCD-EFGH', (string) $riga->data);
        $this->assertStringNotContainsString('9876', (string) $riga->data);
    }

    public function test_la_mail_parte_una_volta_sola(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $gc = $this->compra($conto, $utente, $scheda);

        // Una seconda consegna (corsa fra due processi) non rimanda la mail.
        $rif = new \ReflectionMethod(GiftCardPurchaseService::class, 'inviaCodiceAlCliente');
        $rif->setAccessible(true);
        $rif->invoke(app(GiftCardPurchaseService::class), $gc->fresh());

        Notification::assertSentToTimes($utente, GiftCardDeliveredNotification::class, 1);
    }

    public function test_se_la_mail_fallisce_la_consegna_resta_valida(): void
    {
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        config(['mail.default' => 'failover', 'mail.mailers.failover' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);

        $gc = $this->compra($conto, $utente, $scheda);

        $this->assertSame('completed', $gc->status);
        $this->assertSame('ABCD-EFGH-1234', $gc->voucher()->first()->code);
    }

    public function test_senza_codice_pronto_non_parte_nessuna_mail(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');

        $this->compra($conto, $utente, $scheda);

        Notification::assertNotSentTo($utente, GiftCardDeliveredNotification::class);
    }

    // ── Avvisi agli admin ────────────────────────────────────────────────

    public function test_acquisto_fermo_da_oltre_un_ora_avvisa_gli_admin_una_volta_sola(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente, $scheda);

        // Ancora fresco: nessun avviso.
        GiftCardOrder::query()->whereKey($gc->id)->update(['created_at' => now()->subMinutes(30)]);
        $this->artisan('giftcards:reconcile')->assertExitCode(0);
        Notification::assertNotSentTo($this->admin, GiftCardAdminAlert::class);

        // Oltre l'ora: parte l'avviso...
        GiftCardOrder::query()->whereKey($gc->id)->update(['created_at' => now()->subMinutes(90)]);
        $this->artisan('giftcards:reconcile')->assertExitCode(0);
        Notification::assertSentToTimes($this->admin, GiftCardAdminAlert::class, 1);

        // ...e il controllo successivo non lo ripete.
        $this->artisan('giftcards:reconcile')->assertExitCode(0);
        Notification::assertSentToTimes($this->admin, GiftCardAdminAlert::class, 1);
    }

    public function test_l_avviso_non_contiene_codici(): void
    {
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente, $scheda);
        GiftCardOrder::query()->whereKey($gc->id)->update(['created_at' => now()->subMinutes(90)]);

        $this->artisan('giftcards:reconcile');

        $riga = DB::table('notifications')->where('notifiable_id', $this->admin->id)->first();
        $this->assertNotNull($riga);
        $this->assertSame('/admin/gift-card', json_decode((string) $riga->data, true)['url']);
        $this->assertStringNotContainsString('ABCD', (string) $riga->data);
    }

    public function test_rimborso_non_riuscito_avvisa_gli_admin(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::network('timeout');
        $gc = $this->compra($conto, $utente, $scheda);

        // Il fornitore adesso dice no, ma Knm non ha piu' i KY da restituire.
        $this->knmAccount->forceFill(['available_balance' => 0])->save();
        $this->driver->onGetOrder = null;
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(400, ['error' => 'invalid_product'], 'Shoppy');

        $dopo = app(GiftCardPurchaseService::class)->reconcile($gc);

        $this->assertSame('failed', $dopo->status);
        Notification::assertSentTo($this->admin, GiftCardAdminAlert::class, function ($n) {
            return str_contains($n->toArray($this->admin)['title'], 'rimborso');
        });
    }

    public function test_rimborso_senza_admin_attivo_non_rompe_niente(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(400, ['error' => 'invalid_product'], 'Shoppy');
        $this->admin->forceFill(['is_active' => false])->save();

        $gc = $this->compra($conto, $utente, $scheda);

        $this->assertSame('failed', $gc->status);
        Notification::assertNothingSent();
    }

    public function test_fornitore_inutilizzabile_avvisa_gli_admin(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->onPlaceOrder = fn () => throw GiftCardDriverException::fromHttp(401, ['error' => 'unauthorized'], 'Shoppy');

        $gc = $this->compra($conto, $utente, $scheda);

        $this->assertSame('refunded', $gc->status);
        Notification::assertSentToTimes($this->admin, GiftCardAdminAlert::class, 1);
    }

    public function test_saldo_del_fornitore_insufficiente_avvisa_gli_admin_e_non_addebita(): void
    {
        Notification::fake();
        $scheda = $this->pubblicata();
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->driver->balanceCents = 100;

        try {
            $this->compra($conto, $utente, $scheda);
            $this->fail('Doveva rifiutare');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        Notification::assertSentToTimes($this->admin, GiftCardAdminAlert::class, 1);
    }

    public function test_il_controllo_orario_del_saldo_avvisa_sotto_soglia_e_poi_tace(): void
    {
        Notification::fake();
        $this->catalogo([FakeGiftCardDriver::fixed('A-50', 5000)]);
        config(['giftcards.alerts.low_balance_cents' => 10000]);

        $this->driver->balanceCents = 50000;
        $this->artisan('giftcards:check-balance')->assertExitCode(0);
        Notification::assertNothingSent();
        $this->assertSame(50000, GiftCardProvider::first()->last_balance_cents);

        $this->driver->balanceCents = 5000;
        $this->artisan('giftcards:check-balance')->assertExitCode(0);
        $this->artisan('giftcards:check-balance')->assertExitCode(0);
        Notification::assertSentToTimes($this->admin, GiftCardAdminAlert::class, 1);
        $this->assertSame(5000, GiftCardProvider::first()->last_balance_cents);
    }

    public function test_dopo_il_silenzio_l_avviso_puo_ripartire(): void
    {
        Notification::fake();
        $this->catalogo([FakeGiftCardDriver::fixed('A-50', 5000)]);
        $this->driver->balanceCents = 100;

        $this->artisan('giftcards:check-balance');
        $this->travel(7)->hours();   // oltre le 3 ore di silenzio dell'avviso
        $this->artisan('giftcards:check-balance');

        Notification::assertSentToTimes($this->admin, GiftCardAdminAlert::class, 2);
    }

    public function test_un_fornitore_non_configurato_non_fa_scattare_avvisi_di_saldo(): void
    {
        Notification::fake();
        $this->driver->configured = false;

        $this->artisan('giftcards:check-balance')->assertExitCode(0);

        Notification::assertNothingSent();
    }
}

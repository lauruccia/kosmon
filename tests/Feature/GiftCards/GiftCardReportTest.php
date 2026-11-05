<?php

namespace Tests\Feature\GiftCards;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\User;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use App\Services\GiftCards\GiftCardSettings;
use App\Services\GiftCards\ProviderOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/** Report, dettaglio acquisto e opzioni delle gift card (pannello admin). */
class GiftCardReportTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private FakeGiftCardDriver $driver;
    private Company $knm;
    private User $admin;
    /** @var array<string, Listing> */
    private array $schede = [];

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

        $this->driver->products = [
            FakeGiftCardDriver::fixed('AMAZON-50', 5000, 5000),
            FakeGiftCardDriver::fixed('TGC-50', 5000, 4750),
        ];
        app(GiftCardCatalogSync::class)->run($this->driver);

        foreach (GiftCardProduct::all() as $p) {
            $this->schede[$p->external_code] = app(GiftCardPublisher::class)->publish($p, $titolare);
        }
    }

    private function compra(string $codice, ProviderOrder $risposta, ?\Illuminate\Support\Carbon $quando = null, ?string $nome = null): GiftCardOrder
    {
        [$utente, $conto] = $this->makeBuyer(500000);

        if ($nome) {
            $utente->forceFill(['name' => $nome])->save();
        }

        $this->driver->onPlaceOrder = fn () => $risposta;

        $gc = app(GiftCardPurchaseService::class)->buy($conto, $utente, $this->schede[$codice]->fresh(), (string) Str::uuid(), '127.0.0.1');

        if ($quando) {
            $gc->forceFill(['created_at' => $quando])->save();
        }

        return $gc->fresh();
    }

    private function po(string $n, int $face, int $cost, ?int $earned, string $margin = 'reward', string $vat = 'MPV', int $bp = 0, string $code = 'SEGRETISSIMO-CODICE'): ProviderOrder
    {
        return new ProviderOrder($n, ProviderOrder::STATUS_COMPLETED, 'X', $face, $cost, $code, null, null, null, $earned, null, 0, $margin, $vat, $bp);
    }

    /** Due card a premi (50 € · 1,50 di premi), una a sconto (50 € a 47,50), in giorni diversi. */
    private function scenario(): void
    {
        $this->compra('AMAZON-50', $this->po('ORD-000501-1', 5000, 5000, 150, 'reward', 'SPV', 2200), now()->subDays(1), 'Mario Rossi');
        $this->compra('AMAZON-50', $this->po('ORD-000502-1', 5000, 5000, 150), now()->subDays(1), 'Anna Bianchi');
        $this->compra('TGC-50', $this->po('ORD-000503-1', 5000, 4750, null, 'discount'), now(), 'Luca Verdi');
    }

    // ── Accessi ───────────────────────────────────────────────────────────

    public function test_le_pagine_sono_solo_per_il_backoffice_pieno(): void
    {
        $this->get(route('admin.giftcards.report'))->assertRedirect();

        [$utente] = $this->makeBuyer(1000);
        foreach (['admin.giftcards.report', 'admin.giftcards.report.csv', 'admin.giftcards.settings'] as $rotta) {
            $this->actingAs($utente)->get(route($rotta))->assertStatus(403);
        }
        $this->actingAs($utente)->post(route('admin.giftcards.settings.save'), ['quiet_minutes' => 10])->assertStatus(403);

        $gc = $this->compra('AMAZON-50', $this->po('ORD-000500-1', 5000, 5000, 150));
        $this->actingAs($utente)->get(route('admin.giftcards.order', $gc))->assertStatus(403);

        foreach (['admin.giftcards.report', 'admin.giftcards.settings'] as $rotta) {
            $this->actingAs($this->admin)->get(route($rotta))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('admin.giftcards.order', $gc))->assertOk();
    }

    public function test_un_operatore_ristretto_non_vede_ne_cambia_niente(): void
    {
        // Come il "Gestore Aziende e Prodotti": backoffice.access senza backoffice.full.
        $ruolo = \App\Models\Role::firstOrCreate(['slug' => 'company-listings-operator'], ['name' => 'op', 'scope' => 'system']);
        $ruolo->permissions()->syncWithoutDetaching(
            collect(['backoffice.access', 'listings.read'])->map(fn ($sl) => \App\Models\Permission::firstOrCreate(['slug' => $sl], ['name' => $sl])->id)->all()
        );
        $op = User::create([
            'name' => 'Operatore', 'email' => 'op-' . Str::random(8) . '@test.test', 'password' => 'secret123',
            'account_holder_type' => 'private', 'company_id' => null, 'is_active' => true,
            'email_verified_at' => now(), 'contract_signed_at' => now(),
        ]);
        $op->roles()->syncWithoutDetaching([$ruolo->id]);
        $op = $op->fresh();
        $this->assertFalse($op->hasFullBackofficeAccess());

        $gc = $this->compra('AMAZON-50', $this->po('ORD-000900-1', 5000, 5000, 150));

        foreach (['admin.giftcards.report', 'admin.giftcards.report.csv', 'admin.giftcards.settings'] as $rotta) {
            $this->actingAs($op)->get(route($rotta))->assertStatus(403);
        }
        $this->actingAs($op)->get(route('admin.giftcards.order', $gc))->assertStatus(403);
        $this->actingAs($op)->post(route('admin.giftcards.settings.save'), ['quiet_minutes' => '10'])->assertStatus(403);
        $this->assertSame(360, GiftCardSettings::quietMinutes());
    }

    // ── Report ────────────────────────────────────────────────────────────

    public function test_i_totali_del_report_tornano(): void
    {
        $this->scenario();

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.report', ['da' => now()->subDays(5)->toDateString(), 'a' => now()->toDateString()]));

        $r->assertOk();
        // 3 card, nominale 150,00, costo 147,50, sconto 2,50, premi 3,00, guadagno 5,50, IVA contenuta 9,02
        $v = $r->viewData('r')['t'];
        $this->assertSame(3, $v['consegnate']);
        $this->assertSame(15000, $v['nominale']);
        $this->assertSame(14750, $v['costo']);
        $this->assertSame(250, $v['sconto']);
        $this->assertSame(300, $v['premi']);
        $this->assertSame(550, $v['margine']);
        $this->assertSame(902, $v['iva']);
        $this->assertSame(15000, $v['ky']);
        $this->assertCount(2, $r->viewData('r')['giorni']);
        $this->assertCount(2, $r->viewData('r')['carte']);
        $r->assertSee('Mario Rossi');
    }

    public function test_il_periodo_esclude_gli_acquisti_fuori_data(): void
    {
        $this->scenario();

        $oggi = now()->toDateString();
        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.report', ['da' => $oggi, 'a' => $oggi]));

        $this->assertSame(1, $r->viewData('r')['t']['consegnate']);
        $r->assertSee('Luca Verdi');
        $r->assertDontSee('Mario Rossi');

        // date invertite o malformate non rompono la pagina
        $this->actingAs($this->admin)->get(route('admin.giftcards.report', ['da' => $oggi, 'a' => '2020-01-01']))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.giftcards.report', ['da' => 'abc', 'a' => '99-99']))->assertOk();
    }

    public function test_i_filtri_card_margine_iva_e_ricerca(): void
    {
        $this->scenario();
        $base = ['da' => now()->subDays(5)->toDateString(), 'a' => now()->toDateString()];
        $tgc = GiftCardProduct::where('external_code', 'TGC-50')->value('id');

        $conta = fn (array $f) => $this->actingAs($this->admin)->get(route('admin.giftcards.report', $base + $f))->viewData('r')['t']['consegnate'];

        $this->assertSame(1, $conta(['card' => $tgc]));
        $this->assertSame(1, $conta(['margine' => 'discount']));
        $this->assertSame(2, $conta(['margine' => 'reward']));
        $this->assertSame(1, $conta(['iva' => 'SPV']));
        $this->assertSame(1, $conta(['q' => 'rossi']));
        $this->assertSame(1, $conta(['q' => 'ORD-000503']));
        $this->assertSame(0, $conta(['q' => 'nessunoqui']));
        $this->assertSame(3, $conta(['stato' => 'consegnate']));
        $this->assertSame(0, $conta(['stato' => 'rimborsate']));
    }

    public function test_il_report_non_mostra_mai_il_codice(): void
    {
        $this->scenario();

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.report', ['da' => now()->subDays(5)->toDateString()]));
        $r->assertDontSee('SEGRETISSIMO-CODICE');
    }

    public function test_acquisti_non_conclusi_e_rimborsati_non_entrano_nei_guadagni(): void
    {
        $this->scenario();
        GiftCardOrder::query()->first()->forceFill(['status' => GiftCardOrder::STATUS_REFUNDED])->save();
        GiftCardOrder::query()->orderByDesc('id')->first()->forceFill(['status' => GiftCardOrder::STATUS_RESERVED])->save();

        $t = $this->actingAs($this->admin)->get(route('admin.giftcards.report', ['da' => now()->subDays(5)->toDateString()]))->viewData('r')['t'];

        $this->assertSame(1, $t['consegnate']);
        $this->assertSame(1, $t['rimborsate']);
        $this->assertSame(1, $t['aperte']);
        $this->assertSame(5000, $t['ky_rimborsati']);
        $this->assertSame(150, $t['margine']);
    }

    // ── CSV ───────────────────────────────────────────────────────────────

    public function test_il_csv_rispetta_i_filtri_e_non_contiene_codici(): void
    {
        $this->scenario();

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.report.csv', [
            'da' => now()->subDays(5)->toDateString(), 'a' => now()->toDateString(), 'margine' => 'discount',
        ]));

        $r->assertOk();
        $csv = $r->streamedContent();

        $this->assertStringContainsString('Luca Verdi', $csv);
        $this->assertStringNotContainsString('Mario Rossi', $csv);
        $this->assertStringContainsString('ORD-000503-1', $csv);
        $this->assertStringContainsString('2,50', $csv);     // sconto
        $this->assertStringNotContainsString('SEGRETISSIMO-CODICE', $csv);

        $evento = AuditLog::where('event', 'giftcard.report_exported')->latest('id')->first();
        $this->assertNotNull($evento);
        $this->assertSame($this->admin->id, $evento->actor_user_id);
        $this->assertSame(1, $evento->context['rows']);
    }

    // ── Dettaglio ─────────────────────────────────────────────────────────

    public function test_il_dettaglio_mostra_le_cifre_e_la_cronologia_senza_codice(): void
    {
        $gc = $this->compra('AMAZON-50', $this->po('ORD-000600-1', 5000, 5000, 150, 'reward', 'SPV', 2200));

        $r = $this->actingAs($this->admin)->get(route('admin.giftcards.order', $gc));

        $r->assertOk();
        $r->assertSee('ORD-000600-1');
        $r->assertSee('giftcard.order_completed');
        $r->assertSee('1,50');
        $r->assertSee('9,02');
        $r->assertDontSee('SEGRETISSIMO-CODICE');
    }

    // ── Opzioni ───────────────────────────────────────────────────────────

    public function test_le_opzioni_si_salvano_e_valgono_subito(): void
    {
        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), [
            'low_balance_eur' => '250,50', 'quiet_minutes' => '90', 'reconcile_days' => '20',
        ])->assertSessionHas('portal_success');

        $this->assertSame(25050, GiftCardSettings::lowBalanceCents());
        $this->assertSame(90, GiftCardSettings::quietMinutes());
        $this->assertSame(20, GiftCardSettings::reconcileDays());
        $this->assertFalse(GiftCardSettings::useRewards());

        $e = AuditLog::where('event', 'giftcard.setting_changed')->where('context->key', 'quiet_minutes')->first();
        $this->assertNotNull($e);
        $this->assertSame(360, $e->context['from']);
        $this->assertSame(90, $e->context['to']);
        $this->assertSame($this->admin->id, $e->actor_user_id);

        $this->actingAs($this->admin)->get(route('admin.giftcards.settings'))->assertSee('Storico delle modifiche')->assertSee('Silenzio fra avvisi');
    }

    public function test_valori_fuori_dai_limiti_si_rifiutano_senza_salvare_niente(): void
    {
        $r = $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), [
            'low_balance_eur' => '100', 'quiet_minutes' => '1', 'reconcile_days' => '500',
        ]);

        $r->assertSessionHas('portal_error');
        $this->assertSame(360, GiftCardSettings::quietMinutes());
        $this->assertSame(35, GiftCardSettings::reconcileDays());

        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), [
            'low_balance_eur' => 'abc', 'quiet_minutes' => '10', 'reconcile_days' => '10',
        ])->assertSessionHas('portal_error');
    }

    public function test_accendere_i_premi_richiede_la_conferma_e_poi_si_usano(): void
    {
        $dati = ['low_balance_eur' => '100,00', 'quiet_minutes' => '360', 'reconcile_days' => '35', 'use_rewards' => '1'];

        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), $dati)->assertSessionHas('portal_error');
        $this->assertFalse(GiftCardSettings::useRewards());

        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), $dati + ['conferma_premi' => '1'])->assertSessionHas('portal_success');
        $this->assertTrue(GiftCardSettings::useRewards());

        $this->driver->rewardCents = 700;
        $this->compra('AMAZON-50', $this->po('ORD-000700-1', 5000, 5000, 150));

        $this->assertSame([700], $this->driver->rewardsAsked);

        // e si spengono
        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), ['low_balance_eur' => '100,00', 'quiet_minutes' => '360', 'reconcile_days' => '35'])->assertSessionHas('portal_success');
        $this->assertFalse(GiftCardSettings::useRewards());
    }

    public function test_senza_modifiche_non_si_registra_niente(): void
    {
        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), ['low_balance_eur' => '100,00', 'quiet_minutes' => '360', 'reconcile_days' => '35'])
            ->assertSessionHas('portal_success', 'Nessuna modifica.');

        $this->assertSame(0, AuditLog::where('event', 'giftcard.setting_changed')->count());
    }

    public function test_senza_la_tabella_delle_opzioni_valgono_i_default(): void
    {
        Schema::drop('gift_card_settings');

        $this->assertSame(360, GiftCardSettings::quietMinutes());
        $this->assertFalse(GiftCardSettings::useRewards());

        $this->actingAs($this->admin)->get(route('admin.giftcards.settings'))->assertOk()->assertSee('gift_card_opzioni');
        $this->actingAs($this->admin)->post(route('admin.giftcards.settings.save'), ['quiet_minutes' => '10'])->assertSessionHas('portal_error');

        // e le vendite continuano
        $this->assertSame('completed', $this->compra('AMAZON-50', $this->po('ORD-000800-1', 5000, 5000, 150))->status);
    }
}

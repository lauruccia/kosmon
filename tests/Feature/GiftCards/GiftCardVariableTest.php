<?php

namespace Tests\Feature\GiftCards;

use App\Models\Account;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\Order;
use App\Models\User;
use App\Services\GiftCards\GiftCardCatalogSync;
use App\Services\GiftCards\GiftCardDrivers;
use App\Services\GiftCards\GiftCardPublisher;
use App\Services\GiftCards\GiftCardPurchaseService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsShopScenarios;
use Tests\Support\FakeGiftCardDriver;
use Tests\TestCase;

/**
 * Le card a importo variabile: il cliente sceglie quanto caricare (fra il
 * minimo e il massimo del fornitore), il prezzo e' l'importo per il rapporto
 * KY/EUR, e a ogni tentativo storto non si muove nemmeno un KY.
 */
class GiftCardVariableTest extends TestCase
{
    use RefreshDatabase;
    use BuildsShopScenarios;

    private FakeGiftCardDriver $driver;
    private GiftCardProduct $product;
    private Listing $listing;
    private $knm;
    private $knmAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeGiftCardDriver();
        $registro = new GiftCardDrivers();
        $registro->extend('shoppy', $this->driver);
        $this->app->instance(GiftCardDrivers::class, $registro);

        [$this->knm, $titolare, $this->knmAccount] = $this->makeSeller(saldo: 1000000);

        ListingCategory::create(['parent_id' => null, 'slug' => 'gift-card', 'name' => 'Gift Card', 'is_active' => true, 'sort_order' => 0]);

        config([
            'giftcards.seller_company_id' => $this->knm->id,
            'giftcards.category_slug'     => 'gift-card',
            'giftcards.pricing.ky_per_eur'     => '1.000',
            'giftcards.pricing.margin_percent' => '0.00',
            'giftcards.variable_step_cents'    => 100,
        ]);

        $this->driver->products = [FakeGiftCardDriver::variable('GPLAY-VAR', 500, 50000)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        $this->product = GiftCardProduct::where('external_code', 'GPLAY-VAR')->firstOrFail();
        $this->listing = app(GiftCardPublisher::class)->publish($this->product, $titolare);
    }

    private function compra(Account $conto, User $utente, ?int $importo, ?string $chiave = null): GiftCardOrder
    {
        return app(GiftCardPurchaseService::class)->buy(
            $conto, $utente, $this->listing->fresh(), $chiave ?? (string) Str::uuid(), '127.0.0.1', $importo
        );
    }

    // ── Acquisto ─────────────────────────────────────────────────────────

    public function test_il_cliente_sceglie_l_importo_e_paga_quello(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $knmPrima = $this->knmAccount->fresh()->available_balance;

        $gc = $this->compra($conto, $utente, 2500);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->status);
        $this->assertSame(2500, $gc->amount_cents);
        $this->assertSame(2500, $gc->ky_charged_cents);
        $this->assertSame(97500, $conto->fresh()->available_balance);
        $this->assertSame($knmPrima + 2500, $this->knmAccount->fresh()->available_balance);

        $ordine = Order::findOrFail($gc->order_id);
        $this->assertSame(2500, (int) $ordine->total_ky);
        $this->assertSame(0, (int) $ordine->total_eur);
        $this->assertSame(2500, (int) $ordine->items()->first()->unit_price_ky);

        // Al fornitore va l'importo scelto, non il minimo della scheda.
        $this->assertCount(1, $this->driver->calls);
        $this->assertSame('GPLAY-VAR', $this->driver->calls[0]['code']);
        $this->assertSame(2500, $this->driver->calls[0]['amount']);
    }

    public function test_la_scheda_non_cambia_prezzo_dopo_un_acquisto(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $this->compra($conto, $utente, 10000);

        $this->assertSame(500, (int) $this->listing->fresh()->price_ky);
    }

    public function test_il_prezzo_segue_il_rapporto_ky_euro(): void
    {
        config(['giftcards.pricing.ky_per_eur' => '0.800']);
        [$utente, $conto] = $this->makeBuyer(100000);

        $gc = $this->compra($conto, $utente, 5000);

        $this->assertSame(4000, $gc->ky_charged_cents);
        $this->assertSame(5000, $gc->amount_cents);
    }

    public function test_il_cliente_puo_pagare_con_il_fido(): void
    {
        [$utente, $conto] = $this->makeBuyer(1000);
        \App\Models\CreditLimit::create(['account_id' => $conto->id, 'credit_limit' => 100000, 'daily_outgoing_limit' => null, 'single_transfer_limit' => 100000]);

        $gc = $this->compra($conto, $utente, 3000);

        $this->assertSame(GiftCardOrder::STATUS_COMPLETED, $gc->status);
        $this->assertSame(-2000, $conto->fresh()->available_balance);
    }

    // ── Importi non validi: niente KY mossi, niente chiamata al fornitore ──

    /** @dataProvider importiNonValidi */
    public function test_importi_fuori_dai_limiti_si_rifiutano_senza_muovere_niente(?int $importo): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);

        try {
            $this->compra($conto, $utente, $importo);
            $this->fail('Doveva rifiutare l\'importo');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(0, Order::count());
        $this->assertSame(0, GiftCardOrder::count());
        $this->assertCount(0, $this->driver->calls);
    }

    public static function importiNonValidi(): array
    {
        return [
            'mancante'            => [null],
            'zero'                => [0],
            'negativo'            => [-500],
            'sotto il minimo'     => [499],
            'sopra il massimo'    => [50100],
            'con i centesimi'     => [2550],
        ];
    }

    public function test_i_limiti_del_fornitore_si_fanno_rispettare_con_il_loro_messaggio(): void
    {
        // Massimo basso, cosi' un importo sopra il massimo resta sotto il limite
        // giornaliero del conto e a fermarlo e' davvero il controllo dei limiti.
        $this->product->forceFill(['variable_max_cents' => 10000])->save();
        [$utente, $conto] = $this->makeBuyer(100000);

        foreach ([400, 10100] as $importo) {
            try {
                $this->compra($conto, $utente, $importo);
                $this->fail("Doveva rifiutare {$importo}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('deve essere fra', $e->getMessage());
            }
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_il_minimo_e_incluso(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->assertSame(500, $this->compra($conto, $utente, 500)->amount_cents);
    }

    public function test_il_massimo_e_incluso(): void
    {
        // In un test a parte: il limite giornaliero di uscita del conto (500 KY
        // di default) e' un'altra regola, che vale anche per le card.
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->assertSame(50000, $this->compra($conto, $utente, 50000)->amount_cents);
    }

    public function test_intervallo_del_fornitore_senza_senso_blocca_la_vendita(): void
    {
        $this->product->forceFill(['variable_max_cents' => 100])->save();
        [$utente, $conto] = $this->makeBuyer(100000);

        $this->expectException(RuntimeException::class);
        $this->compra($conto, $utente, 500);
    }

    public function test_una_card_a_taglio_fisso_ignora_l_importo_del_cliente(): void
    {
        $this->driver->products = [FakeGiftCardDriver::fixed('AMAZON-50', 5000, 4850)];
        app(GiftCardCatalogSync::class)->run($this->driver);
        $fisso = GiftCardProduct::where('external_code', 'AMAZON-50')->firstOrFail();
        $scheda = app(GiftCardPublisher::class)->publish($fisso, User::query()->first());

        [$utente, $conto] = $this->makeBuyer(100000);

        // Prova a pagare 5 KY una card da 50: si paga comunque 50.
        $gc = app(GiftCardPurchaseService::class)->buy($conto, $utente, $scheda->fresh(), (string) Str::uuid(), '127.0.0.1', 500);

        $this->assertSame(5000, $gc->amount_cents);
        $this->assertSame(5000, $gc->ky_charged_cents);
        $this->assertSame(95000, $conto->fresh()->available_balance);
    }

    public function test_fornitore_senza_euro_a_sufficienza_blocca_prima_di_addebitare(): void
    {
        $this->driver->balanceCents = 1000;
        [$utente, $conto] = $this->makeBuyer(100000);

        try {
            $this->compra($conto, $utente, 2500);
            $this->fail('Doveva rifiutare');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertCount(0, $this->driver->calls);
    }

    public function test_la_stessa_chiave_non_compra_due_volte(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $chiave = (string) Str::uuid();

        $a = $this->compra($conto, $utente, 2500, $chiave);
        $b = $this->compra($conto, $utente, 2500, $chiave);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(97500, $conto->fresh()->available_balance);
        $this->assertCount(1, $this->driver->calls);
    }

    // ── Il prezzo imposto non esce dalla strada delle card ────────────────

    public function test_il_prezzo_imposto_non_si_puo_usare_fuori_dalla_strada_delle_card(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);
        $normale = $this->makeListing($this->knm, 1000, 100);

        foreach ([
            ['listing' => $normale, 'permetti' => true],   // card permessa ma prodotto normale
            ['listing' => $this->listing, 'permetti' => false], // prodotto card ma strada normale
        ] as $caso) {
            try {
                app(OrderService::class)->place(
                    $conto, $utente, [['listing' => $caso['listing'], 'quantity' => 1]],
                    permettiGiftCard: $caso['permetti'], prezzoGiftCardKy: 100,
                );
                $this->fail('Doveva rifiutare il prezzo imposto');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(0, Order::count());
    }

    public function test_un_prezzo_imposto_a_zero_o_negativo_si_rifiuta(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);

        foreach ([0, -100] as $prezzo) {
            try {
                app(OrderService::class)->place(
                    $conto, $utente, [['listing' => $this->listing, 'quantity' => 1]],
                    permettiGiftCard: true, prezzoGiftCardKy: $prezzo,
                );
                $this->fail('Doveva rifiutare');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, Order::count());
    }

    // ── Aggiornamento del catalogo ───────────────────────────────────────

    public function test_se_il_minimo_cambia_la_scheda_segue(): void
    {
        $this->driver->products = [FakeGiftCardDriver::variable('GPLAY-VAR', 1000, 50000)];
        app(GiftCardCatalogSync::class)->run($this->driver);

        $this->assertSame(1000, (int) $this->listing->fresh()->price_ky);
        $this->assertSame('published', $this->product->fresh()->status);
    }

    // ── Pagine ───────────────────────────────────────────────────────────

    public function test_la_scheda_della_card_variabile_ha_il_campo_importo_e_niente_carrello(): void
    {
        [$utente] = $this->makeBuyer(100000);

        $r = $this->actingAs($utente)->get(route('portal.shop.show', $this->listing));

        $r->assertOk();
        $r->assertSee('name="importo"', false);
        $r->assertSee('Importo della card');
        $r->assertDontSee('Aggiungi al carrello');
    }

    public function test_il_catalogo_non_offre_il_carrello_per_le_gift_card(): void
    {
        [$utente] = $this->makeBuyer(100000);

        $r = $this->actingAs($utente)->get(route('portal.shop'));

        $r->assertOk();
        $r->assertSee('Vedi la card');
        $r->assertDontSee('Aggiungi al carrello');
        $r->assertDontSee(route('portal.cart.add', $this->listing), false);
    }

    public function test_la_cassa_mostra_il_totale_dell_importo_scelto_e_non_il_minimo(): void
    {
        [$utente] = $this->makeBuyer(100000);

        $r = $this->actingAs($utente)->get(route('portal.shop.buy.form', ['listing' => $this->listing->id, 'quantity' => 1, 'importo' => '25.00']));

        $r->assertOk();
        $r->assertSee('25,00 KY');
        $r->assertSee('name="importo"', false);
        $r->assertSee('value="25.00"', false);
    }

    public function test_la_cassa_con_importo_fuori_dai_limiti_riporta_alla_scheda(): void
    {
        [$utente] = $this->makeBuyer(100000);

        $this->actingAs($utente)
            ->get(route('portal.shop.buy.form', ['listing' => $this->listing->id, 'quantity' => 1, 'importo' => '3']))
            ->assertRedirect(route('portal.shop.show', $this->listing))
            ->assertSessionHas('portal_error');

        $this->actingAs($utente)
            ->get(route('portal.shop.buy.form', ['listing' => $this->listing->id, 'quantity' => 1]))
            ->assertRedirect(route('portal.shop.show', $this->listing));
    }

    public function test_dal_modulo_di_cassa_l_acquisto_arriva_fino_al_codice(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);

        $r = $this->actingAs($utente)->post(route('portal.shop.buy', $this->listing), [
            'quantity'           => 1,
            'importo'            => '25.00',
            'gc_key'             => (string) Str::uuid(),
            'accetto_condizioni' => 1,
        ]);

        $r->assertRedirect();
        $this->assertSame(97500, $conto->fresh()->available_balance);
        $this->assertSame(2500, GiftCardOrder::firstOrFail()->amount_cents);
    }

    public function test_dal_modulo_di_cassa_un_importo_manomesso_non_addebita_niente(): void
    {
        [$utente, $conto] = $this->makeBuyer(100000);

        foreach (['3', '99999', 'abc', '25,555', '', '-5'] as $cattivo) {
            $this->actingAs($utente)->post(route('portal.shop.buy', $this->listing), [
                'quantity'           => 1,
                'importo'            => $cattivo,
                'gc_key'             => (string) Str::uuid(),
                'accetto_condizioni' => 1,
            ])->assertRedirect(route('portal.shop.show', $this->listing));
        }

        $this->assertSame(100000, $conto->fresh()->available_balance);
        $this->assertSame(0, GiftCardOrder::count());
        $this->assertCount(0, $this->driver->calls);
    }
}

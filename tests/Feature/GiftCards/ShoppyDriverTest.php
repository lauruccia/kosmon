<?php

namespace Tests\Feature\GiftCards;

use App\Services\GiftCards\GiftCardDriverException;
use App\Services\GiftCards\ProviderOrder;
use App\Services\GiftCards\ShoppyDriver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Nessun test tocca la rete: le risposte sono quelle documentate dal fornitore,
 * e il catalogo e' una copia di quello vero della sandbox (fixture).
 */
class ShoppyDriverTest extends TestCase
{
    private const BASE   = 'https://api.shoppycode.com/functions/v1/b2b-api-sandbox';
    private const KEY    = 'sk_sandbox_test';
    private const SECRET = 'ss_sandbox_segretissimo';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    private function driver(array $override = []): ShoppyDriver
    {
        return new ShoppyDriver(array_merge([
            'label'        => 'Shoppy Code',
            'base_url'     => self::BASE,
            'api_key'      => self::KEY,
            'api_secret'   => self::SECRET,
            'timeout'      => 5,
            'max_attempts' => 3,
            'backoff_ms'   => [10, 20],
        ], $override));
    }

    /** @return array<string, mixed> */
    private function ordineCompletato(array $extra = []): array
    {
        return array_merge([
            'success' => true, 'order_number' => 'ORD-000112-1', 'status' => 'completed',
            'product_code' => 'AMAZON-50', 'face_value' => '50.00', 'client_price' => '48.50',
            'voucher_code' => 'ABCD-EFGH-IJKL-MNOP', 'voucher_pin' => '1234',
            'voucher_url' => 'https://tool.shoppycode.com/voucher/abc123',
            'expiry_date' => '2027-03-16', 'reward_earned' => '0.75', 'note' => 'ok',
        ], $extra);
    }

    // ── Ambiente e configurazione ────────────────────────────────────────

    public function test_ambiente_sandbox_riconosciuto(): void
    {
        $this->assertSame('sandbox', $this->driver()->environment());
    }

    public function test_ambiente_live_riconosciuto(): void
    {
        $d = $this->driver([
            'base_url' => 'https://api.shoppycode.com/functions/v1/b2b-api',
            'api_key'  => 'sk_production_abc',
        ]);

        $this->assertSame('live', $d->environment());
    }

    public function test_chiavi_di_prova_su_indirizzo_di_produzione_si_rifiutano(): void
    {
        $d = $this->driver(['base_url' => 'https://api.shoppycode.com/functions/v1/b2b-api']);

        $this->expectException(GiftCardDriverException::class);
        $this->expectExceptionMessage('stesso ambiente');
        $d->environment();
    }

    public function test_chiavi_di_produzione_su_indirizzo_di_prova_si_rifiutano(): void
    {
        $d = $this->driver(['api_key' => 'sk_production_abc']);

        $this->expectException(GiftCardDriverException::class);
        $d->environment();
    }

    public function test_senza_configurazione_non_parte_e_non_chiama_la_rete(): void
    {
        Http::fake();
        $d = $this->driver(['api_key' => '', 'api_secret' => '']);

        $this->assertFalse($d->isConfigured());

        try {
            $d->balance();
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_CONFIG, $e->kind);
        }

        Http::assertNothingSent();
    }

    // ── Saldo e catalogo ─────────────────────────────────────────────────

    public function test_saldo(): void
    {
        Http::fake(['*' => Http::response([
            'success' => true, 'currency' => 'EUR', 'company' => 'Knm S.r.l. (Sandbox)', 'membership_plan' => 'plus',
            'euro_balance' => ['accounting' => '1000.00', 'available' => '900.00', 'reserved' => '100.00'],
            'reward_balance' => ['accounting' => '50.00', 'available' => '45.00', 'reserved' => '5.00'],
            'note' => null,
        ])]);

        $b = $this->driver()->balance();

        $this->assertSame(90000, $b->euroAvailableCents);
        $this->assertSame(10000, $b->euroReservedCents);
        $this->assertSame(100000, $b->euroAccountingCents);
        $this->assertSame(4500, $b->rewardAvailableCents);
        $this->assertSame('Knm S.r.l. (Sandbox)', $b->company);

        Http::assertSent(function (Request $r) {
            return $r->method() === 'GET'
                && $r->url() === self::BASE . '/balance'
                && $r->hasHeader('X-API-Key', self::KEY)
                && $r->hasHeader('X-API-Secret', self::SECRET);
        });
    }

    public function test_catalogo_reale_della_sandbox_viene_letto_per_intero(): void
    {
        $json = file_get_contents(base_path('tests/Fixtures/shoppy/catalog_sandbox.json'));
        Http::fake(['*' => Http::response($json, 200, ['Content-Type' => 'application/json'])]);

        $prodotti = collect($this->driver()->catalog())->keyBy('code');

        $this->assertCount(6, $prodotti);

        $amazon = $prodotti['AMAZON-50-TEST'];
        $this->assertSame(5000, $amazon->faceCents);
        $this->assertSame(5000, $amazon->costCents);
        $this->assertSame('reward', $amazon->marginType);
        $this->assertSame(300, $amazon->rewardBp);
        $this->assertSame('MPV', $amazon->vatType);
        $this->assertSame(0, $amazon->vatRateBp);
        $this->assertFalse($amazon->isVariable);
        $this->assertSame('Amazon Gift Card €50 (TEST)', $amazon->name());

        // Taglio con sconto: costa meno del nominale
        $carrefour = $prodotti['CARREFOUR-50-TEST'];
        $this->assertSame(5000, $carrefour->faceCents);
        $this->assertSame(4925, $carrefour->costCents);
        $this->assertSame('discount', $carrefour->marginType);
        $this->assertSame(150, $carrefour->discountBp);
        $this->assertSame('ean13', $carrefour->barcodeType);
        // Le lingue si ricavano dai campi presenti
        $this->assertArrayHasKey('fr', $carrefour->texts);
        $this->assertSame('Carte cadeau Carrefour 50 € (TEST)', $carrefour->name('fr'));

        // IVA ordinaria
        $this->assertSame('SPV', $prodotti['NETFLIX-25-TEST']->vatType);
        $this->assertSame(2200, $prodotti['NETFLIX-25-TEST']->vatRateBp);

        // Importo variabile: niente valore, ma un intervallo
        $gplay = $prodotti['GPLAY-VAR-TEST'];
        $this->assertTrue($gplay->isVariable);
        $this->assertNull($gplay->faceCents);
        $this->assertNull($gplay->costCents);
        $this->assertSame(500, $gplay->variableMinCents);
        $this->assertSame(50000, $gplay->variableMaxCents);
    }

    public function test_un_prodotto_malformato_non_fa_perdere_gli_altri(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'products' => [
            ['product_code' => 'OK-10', 'product_name_it' => 'Buona', 'value_is_variable' => false, 'face_value' => '10.00', 'client_price' => '10.00'],
            ['product_code' => 'SENZA-NOME', 'value_is_variable' => false, 'face_value' => '10.00', 'client_price' => '10.00'],
            ['product_code' => 'SENZA-PREZZO', 'product_name_it' => 'X', 'value_is_variable' => false],
            ['product_code' => 'VAR-STORTO', 'product_name_it' => 'Y', 'value_is_variable' => true, 'variable_min' => '50.00', 'variable_max' => '5.00'],
            ['product_name_it' => 'senza codice', 'face_value' => '5.00'],
            'non un array',
        ]])]);

        $prodotti = $this->driver()->catalog();

        $this->assertCount(1, $prodotti);
        $this->assertSame('OK-10', $prodotti[0]->code);
    }

    public function test_catalogo_senza_elenco_prodotti_e_una_risposta_illeggibile(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);

        try {
            $this->driver()->catalog();
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_RESPONSE, $e->kind);
        }
    }

    public function test_disponibilita_manda_il_valore_con_due_decimali(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'estimated_available' => 120])]);

        $this->assertSame(120, $this->driver()->availability('AMAZON-50', 5000));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/catalog/AMAZON-50/availability')
            && str_contains($r->url(), 'value=50.00'));
    }

    // ── Ordini ───────────────────────────────────────────────────────────

    public function test_ordine_completato_con_voucher(): void
    {
        Http::fake(['*' => Http::response($this->ordineCompletato(), 200)]);

        $o = $this->driver()->placeOrder('AMAZON-50', 5000, 'chiave-123');

        $this->assertTrue($o->isCompleted());
        $this->assertSame('ORD-000112-1', $o->orderNumber);
        $this->assertSame('ABCD-EFGH-IJKL-MNOP', $o->voucherCode);
        $this->assertSame('1234', $o->voucherPin);
        $this->assertSame('2027-03-16', $o->expiresOn);
        $this->assertSame(5000, $o->faceCents);
        $this->assertSame(4850, $o->costCents);
        $this->assertSame(75, $o->rewardEarnedCents);

        Http::assertSent(function (Request $r) {
            return $r->method() === 'POST'
                && $r->url() === self::BASE . '/orders'
                && $r->hasHeader('X-Idempotency-Key', 'chiave-123')
                && $r->data() === ['product_code' => 'AMAZON-50', 'amount' => '50.00', 'use_rewards' => '0.00'];
        });
    }

    public function test_il_codice_del_voucher_non_finisce_nei_log_ne_nei_dump(): void
    {
        Http::fake(['*' => Http::response($this->ordineCompletato(), 200)]);

        $o = $this->driver()->placeOrder('AMAZON-50', 5000, 'k');

        $log = json_encode($o->toLogArray());
        $this->assertStringNotContainsString('ABCD-EFGH', $log);
        $this->assertStringNotContainsString('1234', $log);
        $this->assertStringNotContainsString('tool.shoppycode.com', $log);
        $this->assertTrue($o->toLogArray()['has_voucher']);

        $this->assertStringNotContainsString('ABCD-EFGH', print_r($o->__debugInfo(), true));
    }

    public function test_ordine_prenotato_non_ha_voucher(): void
    {
        Http::fake(['*' => Http::response($this->ordineCompletato([
            'status' => 'reserved', 'voucher_code' => null, 'voucher_pin' => null, 'voucher_url' => null,
            'expiry_date' => null, 'reward_earned' => null,
        ]), 202)]);

        $o = $this->driver()->placeOrder('AMAZON-50', 5000, 'k');

        $this->assertTrue($o->isReserved());
        $this->assertFalse($o->isCompleted());
        $this->assertNull($o->voucherCode);
        $this->assertNull($o->expiresOn);
    }

    public function test_senza_chiave_di_idempotenza_non_si_compra(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->driver()->placeOrder('AMAZON-50', 5000, '');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_saldo_insufficiente_non_si_riprova_e_riporta_i_numeri(): void
    {
        Http::fake(['*' => Http::response([
            'success' => false, 'error' => 'insufficient_balance',
            'note' => 'Not enough available euro balance.', 'required' => '48.50', 'available' => '10.00',
        ], 402)]);

        try {
            $this->driver()->placeOrder('AMAZON-50', 5000, 'k');
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_INSUFFICIENT, $e->kind);
            $this->assertSame(402, $e->httpStatus);
            $this->assertSame('insufficient_balance', $e->providerError);
            $this->assertFalse($e->retryable);
            $this->assertFalse($e->ambiguous, 'Un rifiuto esplicito non e\' ambiguo: i soldi si possono restituire subito.');
            $this->assertSame('48.50', $e->context['required']);
        }

        Http::assertSentCount(1);
    }

    public function test_credenziali_rifiutate_non_si_riprovano(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error' => 'unauthorized', 'note' => 'Bad credentials'], 401)]);

        try {
            $this->driver()->balance();
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_AUTH, $e->kind);
            $this->assertFalse($e->retryable);
        }

        Http::assertSentCount(1);
    }

    public function test_429_si_riprova_e_poi_passa(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['success' => false, 'error' => 'rate_limited'], 429)
            ->push($this->ordineCompletato(), 200)]);

        $o = $this->driver()->placeOrder('AMAZON-50', 5000, 'stessa-chiave');

        $this->assertTrue($o->isCompleted());
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_409_ordine_in_corso_si_riprova_con_la_stessa_chiave(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['success' => false, 'error' => 'order_in_progress'], 409)
            ->push(['success' => false, 'error' => 'order_in_progress'], 409)
            ->push($this->ordineCompletato(), 200)]);

        $this->driver()->placeOrder('AMAZON-50', 5000, 'chiave-unica');

        $chiavi = [];
        Http::assertSent(function (Request $r) use (&$chiavi) {
            $chiavi[] = $r->header('X-Idempotency-Key')[0] ?? null;

            return true;
        });
        $this->assertSame(['chiave-unica', 'chiave-unica', 'chiave-unica'], $chiavi);
    }

    public function test_errore_500_dopo_tutti_i_tentativi_e_ambiguo(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error' => 'internal_error'], 500)]);

        try {
            $this->driver()->placeOrder('AMAZON-50', 5000, 'k');
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_SERVER, $e->kind);
            $this->assertTrue($e->ambiguous, 'Con un 500 non sappiamo se l\'ordine e\' stato creato: NON si rimborsa a occhi chiusi.');
        }

        Http::assertSentCount(3);
    }

    public function test_timeout_su_acquisto_e_ambiguo_e_riprova_con_la_stessa_chiave(): void
    {
        Http::fake(['*' => Http::sequence()
            ->pushFailedConnection('timeout')
            ->pushFailedConnection('timeout')
            ->pushFailedConnection('timeout')]);

        try {
            $this->driver()->placeOrder('AMAZON-50', 5000, 'chiave-timeout');
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_NETWORK, $e->kind);
            $this->assertTrue($e->ambiguous);
        }

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Idempotency-Key', 'chiave-timeout'));
    }

    public function test_timeout_poi_risposta_recupera_l_ordine_senza_duplicare(): void
    {
        Http::fake(['*' => Http::sequence()
            ->pushFailedConnection('timeout')
            ->push($this->ordineCompletato(), 200)]);

        $o = $this->driver()->placeOrder('AMAZON-50', 5000, 'k');

        $this->assertSame('ORD-000112-1', $o->orderNumber);
    }

    public function test_risposta_senza_numero_ordine_e_ambigua(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'status' => 'completed'], 200)]);

        try {
            $this->driver()->placeOrder('AMAZON-50', 5000, 'k');
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_RESPONSE, $e->kind);
            $this->assertTrue($e->ambiguous);
        }
    }

    public function test_dettaglio_ordine(): void
    {
        Http::fake(['*' => Http::response($this->ordineCompletato(['order_number' => 'ORD-000109-2']), 200)]);

        $o = $this->driver()->getOrder('ORD-000109-2');

        $this->assertSame('ORD-000109-2', $o->orderNumber);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::BASE . '/orders/ORD-000109-2');
    }

    public function test_ordine_inesistente_e_404_non_ambiguo(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error' => 'order_not_found'], 404)]);

        try {
            $this->driver()->getOrder('ORD-999999-1');
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame(GiftCardDriverException::KIND_NOT_FOUND, $e->kind);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_annulla_prenotazione_usa_delete(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'status' => 'cancelled', 'order_number' => 'ORD-000109-2'], 200)]);

        $this->driver()->cancelReservation('ORD-000109-2');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::BASE . '/orders/ORD-000109-2');
    }

    public function test_ordine_completato_non_annullabile_e_un_errore_chiaro(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error' => 'not_cancellable', 'note' => 'Only reserved orders can be cancelled.'], 400)]);

        try {
            $this->driver()->cancelReservation('ORD-000112-1');
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertSame('not_cancellable', $e->providerError);
            $this->assertFalse($e->retryable);
        }
    }

    public function test_il_segreto_non_compare_mai_nei_messaggi_d_errore(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error' => 'unauthorized', 'note' => 'Bad credentials'], 401)]);

        try {
            $this->driver()->balance();
        } catch (GiftCardDriverException $e) {
            $tutto = $e->getMessage() . json_encode($e->context) . $e->getTraceAsString();
            $this->assertStringNotContainsString(self::SECRET, $e->getMessage());
            $this->assertStringNotContainsString(self::SECRET, json_encode($e->context));
        }
    }

    public function test_ordine_con_stato_completato_maiuscolo_viene_normalizzato(): void
    {
        Http::fake(['*' => Http::response($this->ordineCompletato(['status' => 'COMPLETED']), 200)]);

        $this->assertSame(ProviderOrder::STATUS_COMPLETED, $this->driver()->getOrder('X')->status);
    }

    public function test_errore_di_rete_spiega_il_motivo_senza_mostrare_le_chiavi(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException(
            'cURL error 60: SSL certificate problem: unable to get local issuer certificate (see https://curl.haxx.se) key ' . self::KEY . "\nseconda riga"
        ));

        try {
            $this->driver()->balance();
            $this->fail('Doveva lanciare');
        } catch (GiftCardDriverException $e) {
            $this->assertStringContainsString('SSL certificate problem', $e->getMessage());
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
            $this->assertStringNotContainsString('seconda riga', $e->getMessage());
        }
    }
}

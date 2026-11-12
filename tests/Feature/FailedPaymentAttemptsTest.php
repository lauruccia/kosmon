<?php

namespace Tests\Feature;

use App\Exceptions\Financial\DailyLimitExceededException;
use App\Jobs\ExpirePaymentRequests;
use App\Models\Account;
use App\Models\Company;
use App\Models\CreditLimit;
use App\Models\FailedPaymentAttempt;
use App\Models\PaymentRequest;
use App\Models\ScheduledPayment;
use App\Models\TextPaymentRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Services\FailedPaymentRecorder;
use App\Services\ScheduledPaymentService;
use App\Services\TransferBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Il registro dei pagamenti non riusciti (12/11/2026).
 *
 * Prima un pagamento rifiutato per limite lasciava solo una riga in audit, e
 * una richiesta scaduta restava nella sua tabella: da nessuna parte si leggeva
 * «questo pagamento non e' passato». Questi test fissano che ogni strada per
 * cui un pagamento finisce male lasci UNA riga in failed_payment_attempts, e
 * che quel registro non possa mai far fallire un pagamento.
 */
class FailedPaymentAttemptsTest extends TestCase
{
    use RefreshDatabase;

    private TransferBookingService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(TransferBookingService::class);
        FailedPaymentRecorder::forgetEngineAttempt();
    }

    public function test_un_pagamento_oltre_il_limite_giornaliero_resta_registrato_come_rifiutato(): void
    {
        [$buyerUser, $buyer, $seller] = $this->scenario(['daily_transaction_limit' => 10000]);

        $this->book($buyerUser, $buyer, $seller, 6000);

        try {
            $this->book($buyerUser, $buyer, $seller, 6000, ['kind' => 'portal_payment', 'description' => 'Fattura 12']);
            $this->fail('Il secondo pagamento doveva essere rifiutato.');
        } catch (DailyLimitExceededException) {
        }

        $this->assertSame(1, FailedPaymentAttempt::count());
        $attempt = FailedPaymentAttempt::firstOrFail();

        $this->assertSame(FailedPaymentAttempt::OUTCOME_REJECTED, $attempt->outcome);
        $this->assertSame('limite_giornaliero', $attempt->reason_code);
        $this->assertSame('contabile', $attempt->reason_class);
        $this->assertSame($buyer->id, $attempt->from_account_id);
        $this->assertSame($seller->id, $attempt->to_account_id);
        $this->assertSame(6000, $attempt->amount);
        $this->assertSame('KY', $attempt->currency);
        $this->assertSame('portal_payment', $attempt->channel);
        $this->assertSame('Fattura 12', $attempt->description);
        $this->assertNotSame('', trim((string) $attempt->reason));

        // Non e' diventato un movimento: in transfers c'e' solo quello riuscito.
        $this->assertSame(1, Transfer::count());
    }

    public function test_un_rifiuto_di_sicurezza_non_e_visibile_a_chi_doveva_incassare(): void
    {
        [, $buyer, $seller, $sellerUser] = $this->scenario();

        // Il venditore prova a muovere soldi dal conto del compratore.
        try {
            $this->book($sellerUser, $buyer, $seller, 1000);
            $this->fail('Doveva essere rifiutato.');
        } catch (\RuntimeException) {
        }

        $attempt = FailedPaymentAttempt::firstOrFail();
        $this->assertSame('sicurezza', $attempt->reason_class);

        $this->assertSame(1, FailedPaymentAttempt::query()->visibleToAccounts([$buyer->id])->count());
        $this->assertSame(0, FailedPaymentAttempt::query()->visibleToAccounts([$seller->id])->count());
    }

    public function test_una_richiesta_qr_scaduta_resta_registrata_una_volta_sola(): void
    {
        [, , $seller, $sellerUser] = $this->scenario();

        $request = PaymentRequest::create([
            'kind'               => 'qr_dynamic',
            'created_by_user_id' => $sellerUser->id,
            'to_account_id'      => $seller->id,
            'amount'             => 2500,
            'description'        => 'Caffè e cornetto',
            'status'             => 'pending',
            'expires_at'         => now()->subMinute(),
        ]);

        (new ExpirePaymentRequests())->handle();
        (new ExpirePaymentRequests())->handle();

        $this->assertSame('expired', $request->fresh()->status);
        $this->assertSame(1, FailedPaymentAttempt::count());

        $attempt = FailedPaymentAttempt::firstOrFail();
        $this->assertSame(FailedPaymentAttempt::OUTCOME_EXPIRED, $attempt->outcome);
        $this->assertSame('non_saldata', $attempt->reason_code);
        $this->assertSame('request_qr_dynamic', $attempt->channel);
        $this->assertNull($attempt->from_account_id);
        $this->assertSame($seller->id, $attempt->to_account_id);
        $this->assertSame(2500, $attempt->amount);
        $this->assertSame($request->id, $attempt->source_id);
    }

    public function test_una_richiesta_annullata_resta_registrata(): void
    {
        [, , $seller, $sellerUser] = $this->scenario();

        $request = PaymentRequest::create([
            'kind' => 'link', 'created_by_user_id' => $sellerUser->id, 'to_account_id' => $seller->id,
            'amount' => 900, 'status' => 'pending', 'expires_at' => now()->addHour(),
        ]);

        $this->assertSame(0, FailedPaymentAttempt::count());

        $request->update(['status' => 'cancelled']);

        $attempt = FailedPaymentAttempt::firstOrFail();
        $this->assertSame(FailedPaymentAttempt::OUTCOME_CANCELLED, $attempt->outcome);
        $this->assertSame('request_link', $attempt->channel);
    }

    public function test_una_richiesta_pagata_non_lascia_nessuna_riga(): void
    {
        [, , $seller, $sellerUser] = $this->scenario();

        $request = PaymentRequest::create([
            'kind' => 'link', 'created_by_user_id' => $sellerUser->id, 'to_account_id' => $seller->id,
            'amount' => 900, 'status' => 'pending', 'expires_at' => now()->addHour(),
        ]);
        $request->update(['status' => 'paid', 'paid_at' => now()]);

        $this->assertSame(0, FailedPaymentAttempt::count());
    }

    public function test_una_richiesta_di_incasso_scaduta_o_rifiutata_resta_registrata(): void
    {
        [$buyerUser, $buyer, $seller, $sellerUser] = $this->scenario();

        $scaduta   = $this->collectionRequest($sellerUser, $buyer, $seller, 4000);
        $rifiutata = $this->collectionRequest($sellerUser, $buyer, $seller, 5000);

        Transfer::query()->whereKey($scaduta->id)->update(['created_at' => now()->subDays(20)]);
        $this->artisan('incassi:scadi-richieste', ['--giorni' => 15])->assertSuccessful();

        $this->svc->rejectRequest($rifiutata, $buyerUser->id, '127.0.0.1');

        $this->assertSame('expired', $scaduta->fresh()->status);
        $this->assertSame(2, FailedPaymentAttempt::count());

        $expired = FailedPaymentAttempt::where('outcome', FailedPaymentAttempt::OUTCOME_EXPIRED)->firstOrFail();
        $this->assertSame($buyer->id, $expired->from_account_id);
        $this->assertSame($seller->id, $expired->to_account_id);
        $this->assertSame(4000, $expired->amount);

        $declined = FailedPaymentAttempt::where('outcome', FailedPaymentAttempt::OUTCOME_DECLINED)->firstOrFail();
        $this->assertSame(5000, $declined->amount);
        $this->assertSame('rifiutata_debitore', $declined->reason_code);
    }

    public function test_la_conferma_di_una_richiesta_oltre_il_limite_resta_registrata_e_la_richiesta_resta_in_attesa(): void
    {
        [$buyerUser, $buyer, $seller, $sellerUser] = $this->scenario(['per_movement_limit' => 5000]);

        $richiesta = $this->collectionRequest($sellerUser, $buyer, $seller, 6000);

        try {
            $this->svc->confirmRequest($richiesta, $buyerUser->id, '127.0.0.1');
            $this->fail('La conferma doveva essere rifiutata.');
        } catch (\RuntimeException) {
        }

        $this->assertSame('pending', $richiesta->fresh()->status);

        $attempt = FailedPaymentAttempt::firstOrFail();
        $this->assertSame(FailedPaymentAttempt::OUTCOME_REJECTED, $attempt->outcome);
        $this->assertSame('limite_per_movimento', $attempt->reason_code);
        $this->assertSame('contabile', $attempt->reason_class);
        $this->assertSame($buyer->id, $attempt->from_account_id);
        $this->assertSame(6000, $attempt->amount);
    }

    public function test_un_doppio_clic_su_una_richiesta_gia_confermata_non_si_registra(): void
    {
        [$buyerUser, $buyer, $seller, $sellerUser] = $this->scenario();

        $richiesta = $this->collectionRequest($sellerUser, $buyer, $seller, 1000);
        $this->svc->confirmRequest($richiesta, $buyerUser->id, '127.0.0.1');

        try {
            $this->svc->confirmRequest($richiesta, $buyerUser->id, '127.0.0.1');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, FailedPaymentAttempt::count());
    }

    public function test_un_programmato_rifiutato_dal_motore_lascia_una_riga_sola(): void
    {
        [$buyerUser, $buyer, $seller] = $this->scenario(['per_movement_limit' => 5000]);

        $programmato = ScheduledPayment::create([
            'from_account_id' => $buyer->id,
            'to_account_id'   => $seller->id,
            'amount'          => 7000,
            'description'     => 'Affitto',
            'scheduled_at'    => now()->subMinute(),
            'status'          => 'pending',
            'created_by'      => $buyerUser->id,
        ]);

        app(ScheduledPaymentService::class)->execute($programmato);

        $this->assertSame('failed', $programmato->fresh()->status);

        // Il rifiuto del motore e il «fallito» del programmato sono lo stesso
        // fatto: una riga, che porta il motivo dell'uno e la sorgente dell'altro.
        $this->assertSame(1, FailedPaymentAttempt::count());

        $attempt = FailedPaymentAttempt::firstOrFail();
        $this->assertSame('limite_per_movimento', $attempt->reason_code);
        $this->assertSame('portal_scheduled', $attempt->channel);
        $this->assertSame($programmato->id, $attempt->source_id);
        $this->assertSame((new ScheduledPayment())->getMorphClass(), $attempt->source_type);
    }

    public function test_nella_richiesta_formale_chi_paga_e_il_destinatario_della_richiesta(): void
    {
        [, $buyer, $seller, $sellerUser] = $this->scenario();

        $richiesta = TextPaymentRequest::create([
            'from_account_id' => $seller->id,
            'to_account_id'   => $buyer->id,
            'amount'          => 3300,
            'causale'         => 'Saldo fattura 7',
            'status'          => 'pending',
            'created_by'      => $sellerUser->id,
        ]);

        $richiesta->update(['status' => 'rejected']);

        $attempt = FailedPaymentAttempt::firstOrFail();
        $this->assertSame(FailedPaymentAttempt::OUTCOME_DECLINED, $attempt->outcome);
        $this->assertSame($buyer->id, $attempt->from_account_id);
        $this->assertSame($seller->id, $attempt->to_account_id);
        $this->assertSame('Saldo fattura 7', $attempt->description);
    }

    public function test_se_la_tabella_non_esiste_il_pagamento_si_comporta_come_prima(): void
    {
        // E' la situazione reale di un deploy in cui il codice arriva sul
        // server prima dell'SQL: il registro non deve rompere niente.
        [$buyerUser, $buyer, $seller] = $this->scenario(['daily_transaction_limit' => 10000]);

        Schema::drop('failed_payment_attempts');

        $this->book($buyerUser, $buyer, $seller, 6000);

        try {
            $this->book($buyerUser, $buyer, $seller, 6000);
            $this->fail('Il secondo pagamento doveva essere rifiutato.');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(DailyLimitExceededException::class, $e);
        }

        $this->assertSame(1, Transfer::where('status', 'booked')->count());
    }

    public function test_le_pagine_mostrano_i_tentativi_a_chi_puo_vederli(): void
    {
        $this->seed();

        $admin   = User::where('email', 'superadmin@kmoney.test')->firstOrFail();
        $payer   = User::where('email', 'operatore-panificio-canale@kmoney.test')->firstOrFail();
        $payerAccount = Account::where('company_id', $payer->company_id)->whereNull('parent_account_id')->firstOrFail();
        $other = Account::where('id', '!=', $payerAccount->id)->whereNotNull('company_id')
            ->where('company_id', '!=', $payer->company_id)->whereNull('parent_account_id')->firstOrFail();

        FailedPaymentAttempt::create([
            'outcome' => FailedPaymentAttempt::OUTCOME_REJECTED, 'reason_class' => 'contabile',
            'reason_code' => 'limite_giornaliero', 'reason' => 'Limite giornaliero di prova superato.',
            'channel' => 'portal_payment', 'amount' => 123456,
            'from_account_id' => $payerAccount->id, 'to_account_id' => $other->id, 'user_id' => $payer->id,
        ]);
        // Un tentativo fra due conti estranei: il panificio non deve vederlo.
        $third = Account::whereNotIn('id', [$payerAccount->id, $other->id])->whereNull('parent_account_id')->firstOrFail();
        FailedPaymentAttempt::create([
            'outcome' => FailedPaymentAttempt::OUTCOME_EXPIRED, 'reason_code' => 'non_saldata',
            'channel' => 'request_link', 'amount' => 777700,
            'from_account_id' => $third->id, 'to_account_id' => $other->id,
        ]);

        $this->actingAs($admin)->get('/admin/pagamenti-non-riusciti')
            ->assertOk()
            ->assertSee('Limite giornaliero di prova superato.', false)
            ->assertSee('1.234,56 KY', false)
            ->assertSee('7.777,00 KY', false);

        $this->actingAs($admin)->get('/admin/pagamenti-non-riusciti?outcome=expired')
            ->assertOk()
            ->assertDontSee('Limite giornaliero di prova superato.', false)
            ->assertSee('7.777,00 KY', false);

        $this->actingAs($payer)->get('/movimenti/non-riusciti')
            ->assertOk()
            ->assertSee('Limite giornaliero di prova superato.', false)
            ->assertSee('1.234,56 KY', false)
            ->assertDontSee('7.777,00 KY', false);

        $this->actingAs($payer)->get('/movimenti')->assertOk()->assertSee(route('portal.movements.failed'), false);
        $this->actingAs($payer)->get('/admin/pagamenti-non-riusciti')->assertForbidden();
    }

    public function test_chi_doveva_incassare_non_legge_il_motivo_finanziario_del_pagatore(): void
    {
        $attempt = new FailedPaymentAttempt([
            'outcome' => FailedPaymentAttempt::OUTCOME_REJECTED, 'reason_class' => 'contabile',
            'reason_code' => 'saldo_insufficiente', 'reason' => 'Saldo disponibile -120,00 KY, fido 100,00 KY.',
            'from_account_id' => 10, 'to_account_id' => 20, 'amount' => 5000,
        ]);

        $this->assertStringContainsString('fido', $attempt->reasonLabelFor([10]));
        $this->assertStringNotContainsString('fido', $attempt->reasonLabelFor([20]));
        $this->assertStringNotContainsString('120', $attempt->reasonLabelFor([20]));
    }

    // ── helper ────────────────────────────────────────────────────────────────

    /** @return array{0: User, 1: Account, 2: Account, 3: User} */
    private function scenario(array $buyerLimits = []): array
    {
        $buyer  = Company::create(['name' => 'Buyer SRL', 'slug' => 'buyer-' . Str::lower(Str::random(6)), 'status' => 'active', 'kyc_status' => 'approved', 'currency_code' => 'KY']);
        $seller = Company::create(['name' => 'Seller SRL', 'slug' => 'seller-' . Str::lower(Str::random(6)), 'status' => 'active', 'kyc_status' => 'approved', 'currency_code' => 'KY']);

        $buyerAccount  = Account::create(['company_id' => $buyer->id, 'type' => 'primary', 'owner_type' => 'company', 'currency_code' => 'KY', 'status' => 'active', 'available_balance' => 0, 'pending_balance' => 0]);
        $sellerAccount = Account::create(['company_id' => $seller->id, 'type' => 'primary', 'owner_type' => 'company', 'currency_code' => 'KY', 'status' => 'active', 'available_balance' => 0, 'pending_balance' => 0]);

        CreditLimit::create(['account_id' => $buyerAccount->id, 'credit_limit' => 100000, 'daily_outgoing_limit' => null, 'single_transfer_limit' => 100000]);

        return [
            $this->makeUser($buyer, $buyerLimits),
            $buyerAccount,
            $sellerAccount,
            $this->makeUser($seller),
        ];
    }

    private function makeUser(Company $company, array $limits = []): User
    {
        $base = [
            'company_id' => $company->id, 'account_holder_type' => 'company', 'name' => 'Operator',
            'email' => 'op-' . Str::lower(Str::random(8)) . '@example.test', 'password' => 'secret123',
            'role' => 'company-manager', 'is_active' => true, 'is_super_admin' => false,
            'email_verified_at' => now(), 'contract_signed_at' => now(),
            'transfer_limits_use_defaults' => true,
        ];

        if ($limits !== []) {
            $base = array_merge($base, ['transfer_limits_use_defaults' => false], $limits);
        }

        return User::create($base);
    }

    private function book(User $by, Account $from, Account $to, int $amount, array $extra = []): Transfer
    {
        return $this->svc->book(array_merge([
            'initiated_by'    => $by->id,
            'from_account_id' => $from->id,
            'to_account_id'   => $to->id,
            'amount'          => $amount,
            'idempotency_key' => (string) Str::uuid(),
            'ip_address'      => '127.0.0.1',
        ], $extra));
    }

    private function collectionRequest(User $creditor, Account $debtor, Account $creditorAccount, int $amount): Transfer
    {
        return $this->svc->requestPayment([
            'initiated_by'    => $creditor->id,
            'from_account_id' => $debtor->id,
            'to_account_id'   => $creditorAccount->id,
            'amount'          => $amount,
            'kind'            => 'portal_collection_request',
            'idempotency_key' => (string) Str::uuid(),
            'ip_address'      => '127.0.0.1',
        ]);
    }
}

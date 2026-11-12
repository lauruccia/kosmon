<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\PostVerificationReturn;
use App\Services\RegistrationPrefillService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pagamento di una richiesta da un portale esterno (Lamèss, 10/11/2026):
 * porta d'ingresso /pay/{token}/inizia, registrazione precompilata con codice
 * breve e ritorno alla richiesta dopo la conferma dell'email.
 */
class PaymentRequestCheckoutPrefillTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: string, 1: Account} */
    private function makeCreditor(): array
    {
        $company = Company::create([
            'name' => 'Knm test', 'slug' => 'knm-' . Str::random(5), 'email' => 'knm@test.test',
            'status' => 'active', 'kyc_status' => 'approved', 'currency_code' => 'KY',
        ]);
        $owner = User::factory()->create(['company_id' => $company->id, 'account_holder_type' => 'company']);
        $account = Account::create([
            'company_id' => $company->id, 'owner_user_id' => $owner->id, 'owner_type' => 'company',
            'type' => 'primary', 'account_name' => 'Cassa', 'currency_code' => 'KY', 'status' => 'active',
        ]);
        [$raw, $hash, $prefix] = ApiToken::generateRaw();
        ApiToken::create([
            'uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'created_by' => $owner->id,
            'name' => 't', 'token_hash' => $hash, 'token_prefix' => $prefix, 'abilities' => ['read', 'write'],
        ]);

        return [$raw, $account];
    }

    private function createRequest(string $raw, array $extra = [])
    {
        return $this->postJson('/api/v1/payment-requests', array_merge([
            'amount' => 15000,
            'external_reference' => 'INC-1',
        ], $extra), ['Authorization' => 'Bearer ' . $raw]);
    }

    public function test_api_returns_checkout_url_with_short_code_and_no_personal_data_in_it(): void
    {
        [$raw] = $this->makeCreditor();

        $response = $this->createRequest($raw, ['payer' => [
            'name' => 'Mario Rossi', 'email' => 'mario@test.test', 'phone' => '+39 333 1', 'fiscal_code' => 'RSSMRA80A01H501Z',
        ]])->assertCreated();

        $url = $response->json('data.checkout_url');
        $this->assertStringContainsString('/pay/', $url);
        $this->assertStringNotContainsString('mario', $url);
        $this->assertStringNotContainsString('RSSMRA', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('Mario Rossi', app(RegistrationPrefillService::class)->peek($query['c'])['name']);
    }

    public function test_idempotent_retry_issues_a_fresh_code_for_the_same_request(): void
    {
        [$raw] = $this->makeCreditor();
        $payer = ['payer' => ['name' => 'Mario Rossi']];

        $first = $this->createRequest($raw, $payer)->assertCreated();
        $second = $this->createRequest($raw, $payer)->assertOk();

        $this->assertSame($first->json('data.uuid'), $second->json('data.uuid'));
        $this->assertNotSame($first->json('data.checkout_url'), $second->json('data.checkout_url'));
        $this->assertSame(1, PaymentRequest::count());
    }

    public function test_guest_start_goes_to_login_keeping_destination_and_code(): void
    {
        [$raw] = $this->makeCreditor();
        $response = $this->createRequest($raw, ['payer' => ['name' => 'Mario Rossi']]);
        $token = PaymentRequest::first()->token;

        $this->get($response->json('data.checkout_url'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('portal.pay-request.show', $token))
            ->assertSessionHas('registration_prefill_code');
    }

    public function test_start_ignores_unknown_code_and_logged_user_goes_straight_to_request(): void
    {
        [$raw] = $this->makeCreditor();
        $this->createRequest($raw);
        $token = PaymentRequest::first()->token;

        $this->get(route('portal.pay-request.start', ['token' => $token, 'c' => 'zzzzzzzzzzzz']))
            ->assertSessionMissing('registration_prefill_code');

        $this->actingAs(User::factory()->create())
            ->get(route('portal.pay-request.start', $token))
            ->assertRedirect(route('portal.pay-request.show', $token));
    }

    public function test_start_with_unknown_token_is_404(): void
    {
        $this->get(route('portal.pay-request.start', 'nonesiste'))->assertNotFound();
    }

    public function test_register_form_is_prefilled_but_typed_values_win(): void
    {
        $code = app(RegistrationPrefillService::class)->issue([
            'name' => 'Mario Rossi', 'email' => 'mario@test.test', 'phone' => '333', 'fiscal_code' => 'RSSMRA80A01H501Z',
        ]);

        $this->withSession(['registration_prefill_code' => $code])
            ->get(route('register'))
            ->assertOk()
            ->assertSee('value="Mario Rossi"', false)
            ->assertSee('value="mario@test.test"', false)
            ->assertSee('value="RSSMRA80A01H501Z"', false);

        $this->get(route('register'))->assertDontSee('Mario Rossi');
    }

    public function test_registration_from_payment_goes_to_verification_then_back_to_the_request(): void
    {
        Notification::fake();
        [$raw] = $this->makeCreditor();
        $this->createRequest($raw);
        $pay = route('portal.pay-request.show', PaymentRequest::first()->token);
        $code = app(RegistrationPrefillService::class)->issue(['name' => 'Mario Rossi']);

        $this->withSession(['url.intended' => $pay, 'registration_prefill_code' => $code])
            ->post(route('register.store'), [
                'account_holder_type' => 'private', 'name' => 'Mario Rossi', 'email' => 'mario@test.test',
                'password' => 'password123', 'password_confirmation' => 'password123',
            ])
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'mario@test.test')->firstOrFail();
        $this->assertSame([], app(RegistrationPrefillService::class)->peek($code), 'il codice si brucia a registrazione riuscita');
        Notification::assertSentTo($user, VerifyEmail::class);

        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($link)->assertRedirect(parse_url($pay, PHP_URL_PATH));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_without_a_stored_return_goes_to_dashboard(): void
    {
        $user = User::factory()->unverified()->create();
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($link)->assertRedirect('/dashboard');
    }

    public function test_return_path_accepts_only_local_payment_paths(): void
    {
        $svc = app(PostVerificationReturn::class);

        $this->assertSame('/pay/abc_DEF-123', $svc->sanitize('/pay/abc_DEF-123'));
        $this->assertSame('/pay/abc', $svc->sanitize(rtrim((string) config('app.url'), '/') . '/pay/abc'));
        $this->assertNull($svc->sanitize('https://evil.test/pay/abc'));
        $this->assertNull($svc->sanitize('//evil.test/pay/abc'));
        $this->assertNull($svc->sanitize('/admin/dashboard'));
        $this->assertNull($svc->sanitize('/pay/abc/../../admin'));
        $this->assertNull($svc->sanitize(null));

        $svc->remember(7, '/pay/xyz');
        $this->assertSame('/pay/xyz', $svc->pull(7));
        $this->assertNull($svc->pull(7), 'si usa una volta sola');
        Cache::flush();
    }

    public function test_topup_link_on_pay_page_is_a_local_path(): void
    {
        [$raw] = $this->makeCreditor();
        $this->createRequest($raw);
        $token = PaymentRequest::first()->token;
        $payer = User::factory()->create();
        Account::create([
            'owner_user_id' => $payer->id, 'owner_type' => 'private', 'type' => 'primary',
            'account_name' => 'P', 'currency_code' => 'KY', 'status' => 'active', 'available_balance' => 0,
        ]);

        $this->actingAs($payer)->get(route('portal.pay-request.show', $token))
            ->assertOk()
            ->assertSee('redirect_to=%2Fpay%2F' . $token, false);
    }
}

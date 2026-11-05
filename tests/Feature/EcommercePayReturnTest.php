<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ritorno al negozio dopo il pagamento di una richiesta e-commerce
 * (WooCommerce / Magento).
 *
 * 17/09/2026: sul modulo Magento la pagina restava ferma su "Pagamento in
 * corso..." a soldi gia' mossi. Il POST di /pay/{token} rispondeva con un 302
 * dritto al dominio del negozio, e la CSP `form-action 'self'` vale su tutta
 * la catena di redirect del form: il browser lo scartava in silenzio. Ora il
 * POST resta sul nostro dominio e il salto al negozio lo fa la pagina.
 */
class EcommercePayReturnTest extends TestCase
{
    use RefreshDatabase;

    private const RETURN_URL = 'https://negozio.test/kmoney/return/index';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_il_pagamento_non_salta_fuori_dominio_dal_post(): void
    {
        [$buyer]   = $this->buyer();
        $seller    = $this->seller();
        $richiesta = $this->richiesta($seller);

        $response = $this->actingAs($buyer)
            ->post(route('portal.pay-request.pay', $richiesta->token));

        $response->assertRedirect(route('portal.pay-request.show', $richiesta->token));
        $this->assertStringNotContainsString('negozio.test', (string) $response->headers->get('Location'));
        $this->assertSame('paid', $richiesta->fresh()->status);
    }

    public function test_dopo_il_pagamento_la_pagina_riporta_al_negozio_con_l_esito(): void
    {
        [$buyer]   = $this->buyer();
        $seller    = $this->seller();
        $richiesta = $this->richiesta($seller);

        $this->actingAs($buyer)
            ->followingRedirects()
            ->post(route('portal.pay-request.pay', $richiesta->token))
            ->assertOk()
            ->assertSee('Ti stiamo riportando al negozio', false)
            ->assertSee('content="2;url=' . e(self::RETURN_URL . '?kmoney_status=paid&kmoney_pr_uuid=' . $richiesta->uuid), false);

        $transferUuid = $richiesta->fresh()->transfer->uuid;
        $this->assertSame(
            self::RETURN_URL . '?kmoney_status=paid&kmoney_pr_uuid=' . $richiesta->uuid . '&kmoney_transfer_uuid=' . $transferUuid,
            $richiesta->fresh()->returnUrlAfterPayment()
        );
    }

    public function test_riaprendo_la_pagina_piu_tardi_non_riparte_da_sola_ma_il_link_c_e(): void
    {
        [$buyer]   = $this->buyer();
        $seller    = $this->seller();
        $richiesta = $this->richiesta($seller);

        $this->actingAs($buyer)->post(route('portal.pay-request.pay', $richiesta->token));
        $this->flushSession();

        $this->actingAs($buyer)
            ->get(route('portal.pay-request.show', $richiesta->token))
            ->assertOk()
            ->assertSee('Già pagato', false)
            ->assertDontSee('http-equiv="refresh"', false)
            ->assertSee('kmoney_pr_uuid=' . $richiesta->uuid, false);
    }

    public function test_senza_return_url_si_resta_nel_portale(): void
    {
        [$buyer]   = $this->buyer();
        $seller    = $this->seller();
        $richiesta = $this->richiesta($seller, returnUrl: null);

        $this->actingAs($buyer)
            ->post(route('portal.pay-request.pay', $richiesta->token))
            ->assertRedirect(route('portal.dashboard'));
    }

    private function richiesta(Account $seller, ?string $returnUrl = self::RETURN_URL): PaymentRequest
    {
        return PaymentRequest::create([
            'kind'               => 'ecommerce',
            'to_account_id'      => $seller->id,
            'amount'             => 10,
            'description'        => 'Order #000000073',
            'external_reference' => '000000073',
            'return_url'         => $returnUrl,
            'cancel_url'         => 'https://negozio.test/checkout/cart',
            'status'             => 'pending',
            'expires_at'         => now()->addMinutes(30),
        ]);
    }

    /** @return array{0: User, 1: Account} */
    private function buyer(int $saldo = 10000): array
    {
        $user = User::create([
            'name'                => 'Laura Test',
            'email'               => 'compratore-' . Str::random(8) . '@test.test',
            'password'            => 'secret123',
            'account_holder_type' => 'private',
            'role'                => 'private-owner',
            'is_active'           => true,
            'is_super_admin'      => false,
            'email_verified_at'   => now(),
            'contract_signed_at'  => now(),
        ]);

        $account = Account::create([
            'owner_user_id'     => $user->id,
            'owner_type'        => 'private',
            'type'              => 'member',
            'status'            => 'active',
            'available_balance' => $saldo,
        ]);

        return [$user->fresh(), $account->fresh()];
    }

    private function seller(): Account
    {
        $slug = 'negozio-' . Str::random(6);

        $company = Company::create([
            'name'          => 'Negozio ' . Str::random(4),
            'slug'          => $slug,
            'email'         => $slug . '@test.test',
            'status'        => 'active',
            'kyc_status'    => 'approved',
            'currency_code' => 'KY',
            'sector'        => 'informatica',
            'description'   => 'Azienda di test',
        ]);

        return Account::create([
            'company_id'        => $company->id,
            'owner_type'        => 'company',
            'type'              => 'member',
            'status'            => 'active',
            'available_balance' => 0,
        ]);
    }
}

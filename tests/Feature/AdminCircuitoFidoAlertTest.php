<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CreditLimit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * L'alert «Conto al limite del fido» di /admin/circuito deve usare lo stesso
 * massimale del motore e della bacheca (12/11/2026). Leggeva solo il fido del
 * conto: un conto con fido 50 e massimale 3.000 sull'intestatario, a -1.372,
 * veniva segnalato HIGH con «fido 50,00 KY».
 */
class AdminCircuitoFidoAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_conto_con_plafond_libero_non_e_segnalato_e_uno_davvero_al_limite_mostra_il_fido_vero(): void
    {
        $this->seed();
        $admin = User::where('email', 'superadmin@kmoney.test')->firstOrFail();

        $this->privato('Lauretta Larga', -137237);   // 46% di 3.000: nessun alert
        $this->privato('Stretto Davvero', -290000);  // 97% di 3.000: alert, col fido vero

        $html = $this->actingAs($admin)->get('/admin/circuito')->assertOk()->getContent();

        $this->assertStringNotContainsString('Lauretta Larga: saldo', $html);
        $this->assertStringContainsString('Stretto Davvero: saldo -2.900,00 KY (fido 3.000,00 KY)', $html);
    }

    private function privato(string $name, int $balance): Account
    {
        $user = User::create([
            'account_holder_type' => 'private', 'name' => $name,
            'email' => 'p-' . Str::lower(Str::random(8)) . '@example.test', 'password' => 'secret123',
            'role' => 'private-member', 'is_active' => true, 'is_super_admin' => false,
            'email_verified_at' => now(), 'contract_signed_at' => now(),
            'transfer_limits_use_defaults' => false, 'negative_balance_limit' => 300000,
        ]);

        $account = Account::create([
            'owner_user_id' => $user->id, 'account_name' => $name, 'type' => 'primary', 'owner_type' => 'user',
            'currency_code' => 'KY', 'status' => 'active', 'allow_negative_balance' => true,
            'available_balance' => $balance, 'pending_balance' => 0,
        ]);

        // Il vecchio fido da 50 KY arrivato con l'import.
        CreditLimit::create(['account_id' => $account->id, 'credit_limit' => 5000]);

        return $account;
    }
}

<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Transfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsShopScenarios;
use Tests\TestCase;

/**
 * Knm srl deve poter RICEVERE KY (06/11/2026).
 *
 * In produzione il conto sistema (la Cassa del circuito, saldo negativo =
 * KY emessi) e' il conto principale di Knm srl: is_system_account = true, ma
 * con un'azienda vera dietro (company_id valorizzato). Diversi flussi lo
 * escludevano come destinatario perche' leggevano solo il flag, pensato per la
 * Cassa "anonima" creata dalla migration (company_id NULL).
 *
 * Qui il conto di Knm e' riprodotto marcando come sistema il conto di un
 * venditore di test. La Cassa anonima della migration resta il controesempio:
 * deve restare fuori da ricerca, NFC e API.
 */
class KnmRiceveKyTest extends TestCase
{
    use BuildsShopScenarios;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array{0: \App\Models\Company, 1: \App\Models\User, 2: Account} */
    private function makeKnm(): array
    {
        [$company, $user, $account] = $this->makeSeller(saldo: 0);
        $account->forceFill(['is_system_account' => true])->save();

        return [$company, $user, $account->fresh()];
    }

    public function test_la_cassa_anonima_si_distingue_dal_conto_sistema_con_azienda(): void
    {
        [, , $knm] = $this->makeKnm();
        $anonima = Account::query()->where('is_system_account', true)->whereNull('company_id')->firstOrFail();

        $this->assertTrue($knm->is_system_account);
        $this->assertFalse($knm->isAnonymousSystemAccount());
        $this->assertTrue($anonima->isAnonymousSystemAccount());
    }

    public function test_si_compra_da_un_annuncio_di_knm_anche_se_il_suo_conto_e_di_sistema(): void
    {
        [$buyer, $buyerAccount] = $this->makeBuyer(saldo: 100000);
        [$company, , $knm] = $this->makeKnm();
        $listing = $this->makeListing($company, prezzo: 5000, kyPercentage: 100);
        $somma = $this->sommaSaldiCircuito();

        $this->actingAs($buyer)
            ->post(route('portal.shop.buy', $listing), ['accetto_condizioni' => '1'])
            ->assertRedirectContains(route('portal.cart.thanks'));

        $this->assertSame(95000, $buyerAccount->fresh()->available_balance);
        $this->assertSame(5000, $knm->fresh()->available_balance);
        $this->assertSame($somma, $this->sommaSaldiCircuito());
        $this->assertTrue(Transfer::where('to_account_id', $knm->id)->where('status', 'booked')->exists());
    }

    public function test_la_ricerca_destinatari_trova_knm_ma_non_la_cassa_anonima(): void
    {
        [$buyer] = $this->makeBuyer();
        [$company, , $knm] = $this->makeKnm();
        $anonima = Account::query()->where('is_system_account', true)->whereNull('company_id')->firstOrFail();

        $trovati = $this->actingAs($buyer)
            ->getJson(route('portal.invia.cerca', ['q' => $company->name]))
            ->assertOk()
            ->json();
        $this->assertContains($knm->id, array_column($trovati, 'id'));

        $perNumero = $this->actingAs($buyer)
            ->getJson(route('portal.invia.cerca', ['q' => (string) $anonima->account_number]))
            ->assertOk()
            ->json();
        $this->assertNotContains($anonima->id, array_column($perNumero, 'id'));
    }

    public function test_la_pagina_di_pagamento_nfc_si_apre_per_knm_e_non_per_la_cassa_anonima(): void
    {
        [$buyer] = $this->makeBuyer();
        [, , $knm] = $this->makeKnm();
        $anonima = Account::query()->where('is_system_account', true)->whereNull('company_id')->firstOrFail();

        $this->actingAs($buyer)->get('/paga/' . $knm->account_number)->assertOk();
        $this->actingAs($buyer)->get('/paga/' . $anonima->account_number)->assertNotFound();
    }

    public function test_si_paga_knm_dal_portale_e_il_circuito_resta_in_equilibrio(): void
    {
        [$buyer, $buyerAccount] = $this->makeBuyer(saldo: 100000);
        [, , $knm] = $this->makeKnm();
        $somma = $this->sommaSaldiCircuito();

        $this->actingAs($buyer)
            ->post(route('portal.invia.esegui'), [
                'to_account_id' => $knm->id,
                'amount'        => '10.00',
                'description'   => 'Pagamento a Knm',
            ]);

        $this->assertSame(99000, $buyerAccount->fresh()->available_balance);
        $this->assertSame(1000, $knm->fresh()->available_balance);
        $this->assertSame($somma, $this->sommaSaldiCircuito());
    }
}

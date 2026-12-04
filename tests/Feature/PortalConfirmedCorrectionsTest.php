<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountManager;
use App\Models\AuditLog;
use App\Models\BalanceAlert;
use App\Models\KyCard;
use App\Models\KyCardPurchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShopScenarios;
use Tests\TestCase;

class PortalConfirmedCorrectionsTest extends TestCase
{
    use BuildsShopScenarios;
    use RefreshDatabase;

    public function test_dashboard_formats_completed_ky_card_totals_from_cents(): void
    {
        [$user, $account] = $this->makeBuyer();
        $card = KyCard::create(['name'=>'Card verifica', 'ky_base_amount'=>12345, 'price_eur_cents'=>10000, 'bonus_type'=>'fixed', 'bonus_value'=>0, 'is_active'=>true]);
        foreach (['completed'=>12345, 'pending'=>900000] as $status=>$amount) {
            KyCardPurchase::create(['ky_card_id'=>$card->id, 'account_id'=>$account->id, 'user_id'=>$user->id, 'price_eur_cents'=>10000, 'ky_amount'=>$amount, 'status'=>$status, 'payment_method'=>'bank_transfer']);
        }

        $this->actingAsWithSession($user)->get(route('portal.dashboard'))
            ->assertOk()->assertViewHas('kyCardCount', 1)->assertSee('123,45 KY')->assertDontSee('12.345 KY');
        $this->assertSame(100000, (int) $account->fresh()->available_balance);
    }

    public function test_private_owner_can_open_alerts_in_the_personal_account_context(): void
    {
        [$user, $account] = $this->makeBuyer();
        $this->actingAsWithSession($user)->get(route('portal.balance-alerts.index'))
            ->assertOk()->assertViewHas('currentAccount', fn ($current) => $current->id === $account->id)
            ->assertSee(route('portal.personal-profile.edit'), false);
    }

    public function test_private_alert_changes_use_integer_cents_and_are_audited(): void
    {
        [$user, $account] = $this->makeBuyer();
        $this->actingAsWithSession($user)->post(route('portal.balance-alerts.store'), ['threshold_ky'=>'0.29'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $alert = BalanceAlert::where('account_id', $account->id)->sole();
        $this->assertSame(29, $alert->threshold_amount);
        $this->actingAsWithSession($user)->patch(route('portal.balance-alerts.toggle', $alert))->assertRedirect();
        $this->assertFalse($alert->fresh()->is_active);
        $this->actingAsWithSession($user)->delete(route('portal.balance-alerts.destroy', $alert))->assertRedirect();
        $this->assertDatabaseMissing('balance_alerts', ['id'=>$alert->id]);
        foreach (['created','toggled','deleted'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event'=>'balance_alert.'.$event, 'actor_user_id'=>$user->id, 'auditable_id'=>$alert->id]);
        }
        $this->assertSame(100000, (int) $account->fresh()->available_balance);
    }

    public function test_a_forged_account_session_cannot_change_another_owners_alert(): void
    {
        [$user] = $this->makeBuyer();
        [, $otherAccount] = $this->makeBuyer();
        $alert = BalanceAlert::create(['account_id'=>$otherAccount->id, 'threshold_amount'=>5000]);
        $this->actingAsWithSession($user, ['active_account_id'=>$otherAccount->id])
            ->patch(route('portal.balance-alerts.toggle', $alert))->assertForbidden()->assertSessionMissing('active_account_id');
        $this->actingAsWithSession($user)->delete(route('portal.balance-alerts.destroy', $alert))->assertForbidden();
        $this->assertDatabaseHas('balance_alerts', ['id'=>$alert->id, 'is_active'=>true]);
        $this->assertSame(0, AuditLog::where('event','like','balance_alert.%')->count());
    }

    public function test_legacy_delegate_uses_only_the_assigned_subaccount_even_with_another_session_selection(): void
    {
        [$owner, $root] = $this->makeBuyer();
        [$delegate, $ownAccount] = $this->makeBuyer();
        $sub = Account::create(['owner_user_id'=>$owner->id, 'owner_type'=>'private', 'type'=>'subaccount', 'parent_account_id'=>$root->id, 'status'=>'active']);
        $delegate->forceFill(['managed_account_id'=>$sub->id])->save();
        BalanceAlert::create(['account_id'=>$root->id, 'threshold_amount'=>90000]);
        $ownAlert = BalanceAlert::create(['account_id'=>$sub->id, 'threshold_amount'=>1000]);
        $this->actingAsWithSession($delegate, ['active_account_id'=>$ownAccount->id])->get(route('portal.balance-alerts.index'))
            ->assertOk()->assertViewHas('currentAccount', fn ($current) => $current->id === $sub->id)
            ->assertViewHas('alerts', fn ($alerts) => $alerts->modelKeys() === [$ownAlert->id]);
    }

    public function test_the_switcher_respects_accepted_delegations_and_rejects_pending_ones(): void
    {
        [$owner, $root] = $this->makeBuyer();
        [$user, $own] = $this->makeBuyer();
        $sub = Account::create(['owner_user_id'=>$owner->id, 'owner_type'=>'private', 'type'=>'subaccount', 'parent_account_id'=>$root->id, 'status'=>'active']);
        $assignment = AccountManager::create(['account_id'=>$sub->id, 'user_id'=>$user->id, 'role'=>'manager']);
        $this->actingAsWithSession($user, ['active_account_id'=>$sub->id])->get(route('portal.balance-alerts.index'))
            ->assertOk()->assertViewHas('currentAccount', fn ($current) => $current->id === $own->id)->assertSessionMissing('active_account_id');
        $assignment->forceFill(['accepted_at'=>now()])->save();
        $this->actingAsWithSession($user, ['active_account_id'=>$sub->id])->get(route('portal.balance-alerts.index'))
            ->assertOk()->assertViewHas('currentAccount', fn ($current) => $current->id === $sub->id);
    }

    public function test_security_has_a_title_and_the_personal_profile_link_without_changing_2fa_state(): void
    {
        [$user, $account] = $this->makeBuyer();
        $this->actingAsWithSession($user)->get(route('portal.security'))
            ->assertOk()->assertViewHas('pageTitle', 'Sicurezza')->assertViewHas('activeNav', 'security')
            ->assertViewHas('currentAccount', fn ($current) => $current->id === $account->id)
            ->assertSee(route('portal.personal-profile.edit'), false)->assertDontSee(route('portal.profile.edit'), false);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_security_keeps_the_company_profile_for_a_company_account(): void
    {
        [, $user, $account] = $this->makeSeller();
        $this->actingAsWithSession($user)->get(route('portal.security'))
            ->assertOk()->assertViewHas('currentAccount', fn ($current) => $current->id === $account->id)
            ->assertSee(route('portal.profile.edit'), false);
    }
}

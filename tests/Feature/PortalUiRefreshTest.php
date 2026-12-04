<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalUiRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_browsing_the_new_dashboard_and_previews_does_not_book_or_change_balances(): void
    {
        $this->seed();
        $user = User::where('email', 'maria.ferri@kmoney.test')->firstOrFail();
        $balances = Account::orderBy('id')->pluck('available_balance', 'id')->all();
        $transfers = Transfer::count();
        $entries = LedgerEntry::count();

        $this->actingAsWithSession($user)->get('/dashboard')->assertOk();
        $response = $this->get('/movimenti')->assertOk();
        $transfer = $response->viewData('transfers')->first();
        $this->assertNotNull($transfer);
        $response->assertSee(route('portal.movements.show', $transfer), false)
            ->assertSee('Apri dettaglio completo e azioni')
            ->assertSee('data-movement-preview', false);

        $this->assertSame($balances, Account::orderBy('id')->pluck('available_balance', 'id')->all());
        $this->assertSame($transfers, Transfer::count());
        $this->assertSame($entries, LedgerEntry::count());
    }

    public function test_advanced_filters_are_visible_when_active_and_the_export_keeps_the_same_filters(): void
    {
        $this->seed();
        $user = User::where('email', 'maria.ferri@kmoney.test')->firstOrFail();
        $response = $this->actingAsWithSession($user)
            ->get('/movimenti?direction=in&status=booked&kind=portal_cashback&search=bonus')->assertOk();
        $filters = $response->viewData('filters');
        $this->assertSame('in', $filters['direction']);
        $this->assertSame('booked', $filters['status']);
        $this->assertSame('portal_cashback', $filters['kind']);
        $response->assertSee('<details class="mv-advanced"  open ', false)
            ->assertSee(e(route('portal.movements.export-csv', array_filter($filters))), false)
            ->assertSee(route('portal.movements.failed'), false);
    }

    public function test_the_preview_escapes_transaction_text_instead_of_inserting_executable_markup(): void
    {
        $this->seed();
        $user = User::where('email', 'maria.ferri@kmoney.test')->firstOrFail();
        $response = $this->actingAsWithSession($user)->get('/movimenti')->assertOk();
        $transfer = $response->viewData('transfers')->first();
        $this->assertNotNull($transfer);
        $description = '<img src=x onerror="window.attacked=true"> & "prova"';
        $transfer->forceFill(['description' => $description])->save();

        $this->get('/movimenti')->assertOk()
            ->assertSee(e($description), false)
            ->assertDontSee('<img src=x onerror=', false);
    }
}

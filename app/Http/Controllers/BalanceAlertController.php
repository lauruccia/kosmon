<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\BalanceAlert;
use App\Support\PortalAccountContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BalanceAlertController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $account = $this->resolveAccount($request);
        if ($account instanceof RedirectResponse) {
            return $account;
        }

        $alerts = BalanceAlert::where('account_id', $account->id)
            ->orderByDesc('created_at')
            ->get();

        return view('portal.balance-alerts', [
            'pageTitle' => 'Avvisi saldo',
            'activeNav' => 'balance-alerts',
            'alerts'    => $alerts,
            'account'   => $account,
            'currentAccount' => $account,
            'currentUser' => $request->user(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'threshold_ky'   => 'required|numeric|min:0.01|max:9999999',
            'notify_email'   => 'nullable|boolean',
            'notify_inapp'   => 'nullable|boolean',
            'cooldown_hours' => 'nullable|integer|min:1|max:720',
        ]);

        $account = $this->resolveAccount($request);
        if ($account instanceof RedirectResponse) {
            return $account;
        }

        if (BalanceAlert::where('account_id', $account->id)->count() >= 5) {
            return back()->withErrors(['threshold_ky' => 'Puoi configurare al massimo 5 avvisi per conto.']);
        }

        DB::transaction(function () use ($request, $data, $account): void {
            $alert = BalanceAlert::create([
                'account_id'       => $account->id,
                'threshold_amount' => ky_to_cents((string) $data['threshold_ky']),
                'notify_email'     => $request->boolean('notify_email', true),
                'notify_inapp'     => $request->boolean('notify_inapp', true),
                'cooldown_hours'   => (int) ($data['cooldown_hours'] ?? 24),
                'is_active'        => true,
            ]);

            $this->audit($request, $alert, 'balance_alert.created');
        });

        return back()->with('portal_success', 'Avviso saldo creato. Riceverai una notifica quando il saldo scendera\' sotto la soglia.');
    }

    public function toggle(Request $request, BalanceAlert $balanceAlert): RedirectResponse
    {
        $account = $this->resolveAccount($request);
        if ($account instanceof RedirectResponse) {
            return $account;
        }

        abort_unless($balanceAlert->account_id === $account->id, 403);

        DB::transaction(function () use ($request, $balanceAlert): void {
            $balanceAlert->forceFill(['is_active' => ! $balanceAlert->is_active])->save();
            $this->audit($request, $balanceAlert, 'balance_alert.toggled');
        });

        $msg = $balanceAlert->is_active ? 'Avviso attivato.' : 'Avviso disattivato.';
        return back()->with('portal_success', $msg);
    }

    public function destroy(Request $request, BalanceAlert $balanceAlert): RedirectResponse
    {
        $account = $this->resolveAccount($request);
        if ($account instanceof RedirectResponse) {
            return $account;
        }

        abort_unless($balanceAlert->account_id === $account->id, 403);

        DB::transaction(function () use ($request, $balanceAlert): void {
            $this->audit($request, $balanceAlert, 'balance_alert.deleted');
            $balanceAlert->delete();
        });

        return back()->with('portal_success', 'Avviso eliminato.');
    }

    private function resolveAccount(Request $request): Account|RedirectResponse
    {
        $account = PortalAccountContext::resolve($request);

        if (! $account) {
            return redirect()->route('portal.dashboard');
        }

        return $account;
    }

    private function audit(Request $request, BalanceAlert $alert, string $event): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => $event,
            'auditable_type' => BalanceAlert::class,
            'auditable_id' => $alert->id,
            'ip_address' => $request->ip(),
            'context' => [
                'account_id' => $alert->account_id,
                'threshold_amount' => $alert->threshold_amount,
                'is_active' => (bool) $alert->is_active,
            ],
        ]);
    }
}

<?php

namespace App\Support;

use App\Models\Account;
use Illuminate\Http\Request;

/** Conto corrente per le pagine accessorie del portale, con le regole dello switcher. */
class PortalAccountContext
{
    public static function resolve(Request $request): ?Account
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $query = fn () => Account::query()
            ->with(['company', 'ownerUser', 'parentAccount'])
            ->where('status', 'active');

        // Il delegato legacy rimane vincolato al sottoconto assegnato.
        if ($user->managed_account_id !== null) {
            return $query()->find($user->managed_account_id);
        }

        if ($accountId = $request->session()->get('active_account_id')) {
            $account = $query()->find($accountId);
            if ($account && $user->canOperateOnAccount($account)) {
                return $account;
            }

            $request->session()->forget('active_account_id');
        }

        $root = $query()->whereNull('parent_account_id');
        if ($user->company_id !== null) {
            $root->where('company_id', $user->company_id);
        } else {
            $root->where('owner_user_id', $user->id);
        }

        return $root->orderBy('id')->first();
    }
}

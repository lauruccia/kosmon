<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\AuthorizesBackoffice;
use App\Http\Controllers\Controller;
use App\Models\FailedPaymentAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Backoffice: l'elenco dei pagamenti non andati a buon fine (rifiutati,
 * scaduti, annullati, falliti al checkout). Sola lettura: qui non si corregge
 * e non si cancella niente, si guarda cosa non e' passato e perche'.
 */
class FailedPaymentController extends Controller
{
    use AuthorizesBackoffice;

    public function index(Request $request): View
    {
        $this->authorizeBackoffice($request->user());

        $outcome  = trim((string) $request->query('outcome', ''));
        $currency = trim((string) $request->query('currency', ''));
        $reason   = trim((string) $request->query('reason', ''));
        $search   = trim((string) $request->query('search', ''));
        $from     = (string) $request->query('from', '');
        $to       = (string) $request->query('to', '');

        $isDate = fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);

        $base = FailedPaymentAttempt::query()
            ->when($isDate($from), fn (Builder $q) => $q->where('occurred_at', '>=', $from . ' 00:00:00'))
            ->when($isDate($to), fn (Builder $q) => $q->where('occurred_at', '<=', $to . ' 23:59:59'));

        // I conteggi per esito seguono il periodo ma non gli altri filtri:
        // sono le linguette con cui si sceglie cosa guardare.
        $countsByOutcome = (clone $base)
            ->selectRaw('outcome, count(*) as total')
            ->groupBy('outcome')
            ->pluck('total', 'outcome');

        $attempts = $base
            ->with(['fromAccount.company', 'fromAccount.ownerUser', 'toAccount.company', 'toAccount.ownerUser', 'user'])
            ->when(array_key_exists($outcome, FailedPaymentAttempt::OUTCOME_LABELS), fn (Builder $q) => $q->where('outcome', $outcome))
            ->when(in_array($currency, ['KY', 'EUR'], true), fn (Builder $q) => $q->where('currency', $currency))
            ->when(array_key_exists($reason, FailedPaymentAttempt::REASON_CODE_LABELS), fn (Builder $q) => $q->where('reason_code', $reason))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%' . $search . '%';
                $account = function (Builder $a) use ($like): void {
                    $a->where('account_name', 'like', $like)
                        ->orWhere('uuid', 'like', $like)
                        ->orWhereHas('ownerUser', fn (Builder $u) => $u->where('name', 'like', $like))
                        ->orWhereHas('company', fn (Builder $c) => $c->where('name', 'like', $like));
                };
                $q->where(function (Builder $w) use ($like, $account): void {
                    $w->whereHas('fromAccount', $account)
                        ->orWhereHas('toAccount', $account)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.failed-payments', [
            'pageTitle'       => 'Pagamenti non riusciti',
            'activeNav'       => 'failed-payments',
            'attempts'        => $attempts,
            'countsByOutcome' => $countsByOutcome,
            'filters'         => compact('outcome', 'currency', 'reason', 'search', 'from', 'to'),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Services\ListingCsv\ListingChangeTracker;
use App\Services\ListingCsv\WooCommerceExporter;
use App\Services\ListingCsv\WooCommerceImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export/import CSV dei prodotti, formato WooCommerce (05/11/2026).
 *
 * Lo stesso file si importa in WooCommerce e in ksm; da WooCommerce si importa
 * qui. Nessuna sincronizzazione: kmoney e' la base, e la pagina dice quali
 * prodotti sono cambiati (prezzo, giacenza, % KY) dall'ultimo file. Vedi
 * WooCommerceExporter / WooCommerceImporter / ListingChangeTracker.
 *
 * Due ingressi, stesso codice: il venditore lavora sui prodotti della propria
 * azienda (rotte portal.shop.csv.*), il backoffice sceglie l'azienda
 * (rotte admin.listings.csv.*).
 */
class ListingCsvController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $ctx = $this->context($request, needCompany: false);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }
        [$company, , $admin] = $ctx;

        return view('portal.listing-csv', $this->viewData($request, $company, $admin) + ['plan' => null]);
    }

    public function export(Request $request, WooCommerceExporter $exporter): StreamedResponse|RedirectResponse
    {
        $ctx = $this->context($request, allowAll: true);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }
        [$company] = $ctx;   // null = tutte le aziende (solo backoffice, con ?tutte=1)

        $category = $request->filled('categoria') ? Str::limit((string) $request->input('categoria'), 80, '') : null;
        // Selezione manuale dall'elenco prodotti: solo questi id (e sempre solo quelli dell'azienda del venditore).
        // Via POST la selezione c'e' sempre: nessun id spuntato vuol dire "niente", mai "tutto".
        $ids = $request->isMethod('post')
            ? array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids')))))
            : null;
        $built = $exporter->build($company, $request->boolean('solo_modificati'), $category, $ids);

        if ($built['listings'] === []) {
            return back()->with('portal_error', $request->boolean('solo_modificati')
                ? 'Nessun prodotto e\' cambiato dall\'ultimo file: niente da esportare.'
                : ($ids !== null ? 'Seleziona almeno un prodotto da esportare.'
                    : 'Non ci sono prodotti da esportare' . ($category ? ' in questa categoria.' : '.')));
        }

        $name = 'prodotti-' . ($company ? Str::slug($company->name) : 'tutte-le-aziende')
            . ($ids !== null ? '-selezione' : '') . ($category ? '-' . Str::slug($category) : '') . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($exporter, $built) {
            $out = fopen('php://output', 'w');
            $exporter->write($out, $built['rows']);
            fclose($out);

            // Da adesso i prodotti sono "allineati" a questo file.
            foreach ($built['listings'] as $listing) {
                ListingChangeTracker::mark($listing);
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Primo tempo dell'import: legge il file e mostra cosa succederebbe. */
    public function analyze(Request $request, WooCommerceImporter $importer): View|RedirectResponse
    {
        $ctx = $this->context($request, forImport: true);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }
        [$company, $account, $admin] = $ctx;

        $request->validate([
            'csv' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ] + $this->optionRules());

        $dir = 'listing-csv/' . $request->user()->id;
        $this->purgeOldFiles($dir);

        $token = (string) Str::uuid();
        $request->file('csv')->storeAs($dir, $token . '.csv', 'local');

        $opts = $this->options($request);
        $plan = $importer->plan(Storage::disk('local')->path("{$dir}/{$token}.csv"), $company, $account, $opts);

        if ($plan['fatal'] !== null) {
            Storage::disk('local')->delete("{$dir}/{$token}.csv");

            return back()->withInput()->with('portal_error', $plan['fatal']);
        }

        return view('portal.listing-csv', $this->viewData($request, $company, $admin) + [
            'plan'  => $plan,
            'token' => $token,
            'opts'  => $opts,
        ]);
    }

    /** Secondo tempo: rilegge lo stesso file e lo applica. */
    public function import(Request $request, WooCommerceImporter $importer): RedirectResponse
    {
        $ctx = $this->context($request, forImport: true);
        if ($ctx instanceof RedirectResponse) {
            return $ctx;
        }
        [$company, $account, $admin] = $ctx;

        $request->validate(['token' => ['required', 'uuid']] + $this->optionRules());

        $rel = 'listing-csv/' . $request->user()->id . '/' . $request->input('token') . '.csv';
        if (! Storage::disk('local')->exists($rel)) {
            return redirect()->route($this->routeName($admin, 'index'), $admin ? ['company_id' => $company->id] : [])
                ->with('portal_error', 'Il file non c\'e\' piu\': ricaricalo.');
        }

        $opts = $this->options($request);
        $plan = $importer->plan(Storage::disk('local')->path($rel), $company, $account, $opts);

        if ($plan['fatal'] !== null) {
            return back()->with('portal_error', $plan['fatal']);
        }

        $result = $importer->apply($plan, $company, $request->user(), $opts);
        Storage::disk('local')->delete($rel);

        $msg = "Import finito: {$result['created']} nuovi, {$result['updated']} aggiornati, {$result['skipped']} gia' uguali.";

        return redirect()->route($this->routeName($admin, 'index'), $admin ? ['company_id' => $company->id] : [])
            ->with($result['errors'] === [] ? 'portal_success' : 'portal_error', $msg . ($result['errors'] ? ' Non importati: ' . count($result['errors']) . '.' : ''))
            ->with('csv_errors', $result['errors']);
    }

    // ── Interni ──────────────────────────────────────────────────────────────

    /** @return array{0: ?Company, 1: ?\App\Models\Account, 2: bool}|RedirectResponse */
    private function context(Request $request, bool $needCompany = true, bool $forImport = false, bool $allowAll = false): array|RedirectResponse
    {
        $user = $request->user();
        $admin = str_starts_with((string) $request->route()?->getName(), 'admin.');

        if ($admin) {
            abort_unless($user->canAccessBackoffice(), 403);
            $id = (int) $request->input('company_id', $request->query('company_id'));
            $company = $id > 0 ? Company::find($id) : null;
        } else {
            abort_unless($user->canSellInMarketplace(), 403);
            $company = $user->company;

            if (! $company) {
                return redirect()->route('portal.shop')
                    ->with('portal_error', 'L\'esportazione dei prodotti e\' disponibile solo per utenti collegati a un\'azienda.');
            }
        }

        if ($company === null && $allowAll && $admin && ($request->boolean('tutte') || $request->isMethod('post'))) {
            return [null, null, true];
        }

        if ($company === null) {
            return $needCompany
                ? redirect()->route($this->routeName($admin, 'index'))->with('portal_error', 'Scegli un\'azienda.')
                : [null, null, $admin];
        }

        $account = $company->primaryBusinessAccount();

        if ($forImport) {
            if (! $account) {
                return back()->with('portal_error', 'Questa azienda non ha un conto business principale: impossibile importare prodotti.');
            }
            // Stesse porte del form "Nuovo prodotto" (ListingController::store).
            if (! $admin && ! $company->isInDirectory()) {
                abort(403);
            }
            if ($account->isAtCeiling()) {
                return back()->with('portal_error', 'Il conto ha raggiunto il tetto massimo: non si possono pubblicare nuovi prodotti.');
            }
        }

        return [$company, $account, $admin];
    }

    private function routeName(bool $admin, string $action): string
    {
        return ($admin ? 'admin.listings.csv.' : 'portal.shop.csv.') . $action;
    }

    private function viewData(Request $request, ?Company $company, bool $admin): array
    {
        $q = $admin && $company ? ['company_id' => $company->id] : [];

        $changed = [];
        $total = 0;
        if ($company) {
            Listing::query()
                ->where('company_id', $company->id)
                ->where(fn ($w) => $w->whereNull('external_source')->orWhere('external_source', '!=', 'giftcard'))
                ->with(['variants', 'exportMark'])
                ->orderBy('title')
                ->get()
                ->each(function (Listing $l) use (&$changed, &$total) {
                    $total++;
                    $diff = ListingChangeTracker::changes($l, $l->exportMark);
                    if ($diff !== []) {
                        $changed[] = ['listing' => $l, 'diff' => $diff, 'never' => $l->exportMark === null];
                    }
                });
        }

        return [
            'pageTitle'  => 'Esporta / importa prodotti',
            'currentUser' => $request->user(),
            'currentAccount' => \App\Models\Account::operativoPer($request->user()),
            'activeNav'  => $admin ? 'admin-listings' : 'shop',
            'admin'      => $admin,
            'company'    => $company,
            'companies'  => $admin ? Company::orderBy('name')->get(['id', 'name']) : collect(),
            'changed'    => $changed,
            'total'      => $total,
            'categories' => ListingCategory::activeTopLevelOptions(),
            'urls'       => [
                'index'   => route($this->routeName($admin, 'index')),
                'export'  => route($this->routeName($admin, 'export'), $q),
                'export_base' => route($this->routeName($admin, 'export')),
                'analyze' => route($this->routeName($admin, 'analyze')),
                'import'  => route($this->routeName($admin, 'import')),
            ],
        ];
    }

    private function optionRules(): array
    {
        return [
            'default_category'   => ['required', Rule::in(ListingCategory::selectableTopLevelSlugs())],
            'default_percentage' => ['nullable', 'integer', Rule::in(Listing::KY_PERCENTAGES)],
            'images'             => ['nullable', 'boolean'],
        ];
    }

    private function options(Request $request): array
    {
        return [
            'default_category'   => (string) $request->input('default_category'),
            'default_percentage' => $request->filled('default_percentage') ? (int) $request->input('default_percentage') : null,
            'images'             => $request->boolean('images'),
        ];
    }

    /** I file in attesa di conferma servono pochi minuti: via quelli di piu' di un giorno. */
    private function purgeOldFiles(string $dir): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files($dir) as $f) {
            if ($disk->lastModified($f) < now()->subDay()->getTimestamp()) {
                $disk->delete($f);
            }
        }
    }
}

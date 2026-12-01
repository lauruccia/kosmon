<?php

namespace App\Http\Controllers;

use App\Models\KyCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminKyCardController extends Controller
{
    public function index(): View
    {
        $cards = KyCard::orderBy('sort_order')->orderBy('price_eur_cents')->get();
        return view('admin.ky-cards.index', compact('cards'));
    }

    public function create(): View
    {
        return view('admin.ky-cards.form', [
            'card'      => new KyCard(),
            'pageTitle' => 'Nuova KYCard',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $warning = null;
        if (empty($data['stripe_price_id']) && config('services.stripe.secret')) {
            $data['stripe_price_id'] = $this->createStripePrice($data['name'], $data['price_eur_cents']);
            if (empty($data['stripe_price_id'])) {
                $warning = ' Attenzione: creazione automatica del prezzo Stripe non riuscita (controlla i log) — per ora la card è pagabile solo con bonifico.';
            }
        }

        KyCard::create($data);

        return redirect()->route('admin.ky-cards.index')
            ->with('success', 'KYCard creata con successo.' . $warning);
    }

    public function edit(KyCard $kyCard): View
    {
        return view('admin.ky-cards.form', [
            'card'      => $kyCard,
            'pageTitle' => 'Modifica KYCard',
        ]);
    }

    public function update(Request $request, KyCard $kyCard): RedirectResponse
    {
        $data = $this->validated($request, $kyCard);

        $warning       = null;
        $manualPriceId = $data['stripe_price_id'];
        $needsNewPrice = empty($manualPriceId) && (
            empty($kyCard->stripe_price_id)
            || $kyCard->price_eur_cents !== $data['price_eur_cents']
            || $kyCard->name !== $data['name']
        );

        if ($needsNewPrice && config('services.stripe.secret')) {
            $newPriceId = $this->createStripePrice($data['name'], $data['price_eur_cents']);
            if ($newPriceId) {
                // Il prezzo vecchio non è più agganciato a questa card: lo disattiviamo
                // su Stripe per non lasciare prezzi "orfani" attivi nel dashboard.
                $this->archiveStripePrice($kyCard->stripe_price_id);
                $data['stripe_price_id'] = $newPriceId;
            } else {
                // Generazione fallita: manteniamo il prezzo precedente per non
                // disattivare un metodo di pagamento già funzionante.
                $data['stripe_price_id'] = $kyCard->stripe_price_id;
                $warning = ' Attenzione: aggiornamento automatico del prezzo Stripe non riuscito (controlla i log) — è rimasto attivo il prezzo precedente.';
            }
        } elseif (empty($manualPriceId)) {
            $data['stripe_price_id'] = $kyCard->stripe_price_id;
        }

        $kyCard->update($data);

        return redirect()->route('admin.ky-cards.index')
            ->with('success', 'KYCard aggiornata.' . $warning);
    }

    public function destroy(KyCard $kyCard): RedirectResponse
    {
        if ($kyCard->purchases()->whereIn('status', ['pending', 'completed'])->exists()) {
            return back()->with('error', 'Impossibile eliminare: esistono acquisti associati.');
        }
        $kyCard->delete();
        return redirect()->route('admin.ky-cards.index')
            ->with('success', 'KYCard eliminata.');
    }

    public function toggle(KyCard $kyCard): RedirectResponse
    {
        $kyCard->update(['is_active' => !$kyCard->is_active]);
        return back()->with('success', $kyCard->is_active ? 'Card attivata.' : 'Card disattivata.');
    }

    // ── Bonifici in attesa ─────────────────────────────────────────────────

    public function pendingTransfers(): \Illuminate\View\View
    {
        // Stessa domanda, stessa query del contatore sul pulsante: lo scope
        // e' l'unico posto dove e' scritta (vedi KyCardPurchase).
        $pending = \App\Models\KyCardPurchase::awaitingBankTransfer()
            ->with(['kyCard', 'user', 'account'])
            ->latest()
            ->get();

        return view('admin.ky-cards.pending-transfers', compact('pending'));
    }

    // ── Stripe: sincronizzazione automatica del prezzo ──────────────────────

    /**
     * Crea un Price su Stripe (con Product inline) per la card e ne
     * restituisce l'id, oppure null se la chiamata fallisce.
     */
    private function createStripePrice(string $name, int $priceEurCents): ?string
    {
        try {
            \Stripe\Stripe::setApiKey(config('services.stripe.secret'));

            $price = \Stripe\Price::create([
                'unit_amount'  => $priceEurCents,
                'currency'     => 'eur',
                'product_data' => ['name' => 'KYCard: ' . $name],
            ]);

            return $price->id;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Stripe price auto-create failed', [
                'error' => $e->getMessage(),
                'name'  => $name,
            ]);
            return null;
        }
    }

    /**
     * Disattiva un vecchio Price (+ il suo Product dedicato) su Stripe.
     * Best-effort: non blocca mai il flusso di salvataggio della card.
     *
     * Nota: un Price non si può archiviare finché è il "default price" del
     * suo Product (caso normale qui, dato che ogni Price viene creato con
     * un Product inline dedicato via product_data). Va quindi archiviato
     * prima il Product — a quel punto anche il Price si lascia archiviare,
     * e lo facciamo per non lasciarlo elencato tra i prezzi attivi.
     */
    private function archiveStripePrice(?string $priceId): void
    {
        if (!$priceId) {
            return;
        }

        try {
            \Stripe\Stripe::setApiKey(config('services.stripe.secret'));

            $price = \Stripe\Price::retrieve($priceId);

            if ($price->product) {
                \Stripe\Product::update(is_string($price->product) ? $price->product : $price->product->id, ['active' => false]);
            }

            \Stripe\Price::update($priceId, ['active' => false]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('Stripe price archive failed', [
                'error'    => $e->getMessage(),
                'price_id' => $priceId,
            ]);
        }
    }

    // ── Validation ─────────────────────────────────────────────────────────

    private function validated(Request $request, ?KyCard $existing = null): array
    {
        $raw = $request->validate([
            'name'             => 'required|string|max:100',
            'description'      => 'nullable|string|max:500',
            'price_eur'        => 'required|numeric|min:0.01|max:99999',
            'bonus_type'       => 'required|in:fixed,percentage',
            'ky_base_amount'   => 'required|numeric|min:0.01|max:999999',
            'bonus_value'      => 'required|numeric|min:0',
            // Cashback % dell'acquisto singolo (26/10/2026): vuoto = vale `bonus_value`.
            'single_bonus_value' => 'nullable|numeric|min:0|max:1000',
            'stripe_price_id'  => 'nullable|string|max:100',
            'sort_order'       => 'nullable|integer|min:0',
            'is_active'        => 'nullable|boolean',
            // Punti MLM per l'agente diretto (2026-07-22): i tagli di
            // ricarica sono le card reali. Campi presenti nel form solo con
            // MLM attivo: se assenti si mantengono i valori esistenti.
            'mlm_points'               => 'nullable|numeric|min:0|max:999999',
            'mlm_points_duration_days' => 'nullable|integer|min:0|max:36500',
            // Pagamento rateale / ricorrente (22/10/2026).
            'installments_enabled'  => 'nullable|boolean',
            'installment_options'   => 'nullable|array',
            'installment_options.*' => 'integer|min:2|max:36',
            'recurring_enabled'     => 'nullable|boolean',
        ]);

        $priceCents = (int) round($raw['price_eur'] * 100);
        $kyBaseCents = (int) round($raw['ky_base_amount'] * 100);
        $bonusForTotal = $raw['bonus_type'] === 'fixed'
            ? (float) round($raw['bonus_value'] * 100)
            : (float) $raw['bonus_value'];
        $kyTotalCents = $raw['bonus_type'] === 'fixed'
            ? (int) ($kyBaseCents + $bonusForTotal)
            : (int) round($kyBaseCents * (1 + $bonusForTotal / 100));

        // Solo i numeri di rate che dividono ESATTAMENTE prezzo e KY: Stripe
        // addebita sempre lo stesso importo a ogni rata, non esistono resti.
        $options = collect($raw['installment_options'] ?? [])
            ->map(fn ($n) => (int) $n)
            ->filter(fn (int $n) => $priceCents % $n === 0 && $kyTotalCents % $n === 0)
            ->unique()->sort()->values()->all();

        if (! empty($raw['installments_enabled']) && $options === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'installment_options' => 'Scegli almeno un numero di rate che divida esattamente prezzo e KY di questa card.',
            ]);
        }

        // Il form lavora sempre in "KY umani" (come per price_eur -> price_eur_cents):
        // "Fisso" è KY extra nella stessa unità di ky_base_amount, quindi va convertito
        // anch'esso in centesimi; "Percentuale" è un numero puro (es. 25 = 25%), non si tocca.
        $bonusValueCents = $raw['bonus_type'] === 'fixed'
            ? (float) round($raw['bonus_value'] * 100)
            : (float) $raw['bonus_value'];

        return [
            'name'            => $raw['name'],
            'description'     => $raw['description'] ?? null,
            'price_eur_cents' => (int) round($raw['price_eur'] * 100),
            'bonus_type'      => $raw['bonus_type'],
            'ky_base_amount'  => (int) round($raw['ky_base_amount'] * 100),
            'bonus_value'     => $bonusValueCents,
            'single_bonus_value' => isset($raw['single_bonus_value']) && $raw['single_bonus_value'] !== ''
                ? round((float) $raw['single_bonus_value'], 2)
                : null,
            'stripe_price_id' => $raw['stripe_price_id'] ?? null,
            'sort_order'      => (int) ($raw['sort_order'] ?? 0),
            'is_active'       => (bool) ($raw['is_active'] ?? true),
            'installments_enabled' => (bool) ($raw['installments_enabled'] ?? false),
            'installment_options'  => $options ?: null,
            'recurring_enabled'    => (bool) ($raw['recurring_enabled'] ?? false),
            'mlm_points'      => isset($raw['mlm_points'])
                ? round((float) $raw['mlm_points'], 2)
                : (float) ($existing->mlm_points ?? 0),
            'mlm_points_duration_days' => isset($raw['mlm_points_duration_days'])
                ? (int) $raw['mlm_points_duration_days']
                : (int) ($existing->mlm_points_duration_days ?? 0),
        ];
    }
}

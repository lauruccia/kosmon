<?php

namespace App\Http\Controllers;

use App\Models\KyCard;
use App\Models\KyCardOrder;
use App\Services\KyCardOrderService;
use App\Services\PayPalOrderVerifier;
use App\Services\StripeCheckoutVerifier;
use App\Services\StripeSubscriptionGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;

/**
 * Carrello e checkout delle KYCard (26/10/2026): piu' card, un pagamento.
 *
 * Il percorso, in pochi click:
 *   /ricarica  -> sceglie taglio, modalita' e quantita'  -> «Aggiungi al carrello» / «Acquista ora»
 *   /ricarica/carrello -> controlla il totale e paga (carta, PayPal o bonifico)
 *
 * Nel carrello entra solo l'ACQUISTO SINGOLO: rate e rinnovo mensile restano
 * abbonamenti Stripe a parte (KyCardController::subscriptionCheckout).
 * Tutta la logica sui soldi sta in KyCardOrderService; qui ci sono solo le
 * porte d'ingresso e le tre strade di pagamento.
 */
class KyCardCartController extends PortalController
{
    public function __construct(private readonly KyCardOrderService $orders) {}

    // ── Carrello ───────────────────────────────────────────────────────────

    public function show(Request $request): View
    {
        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );

        $items  = $this->orders->items($currentAccount);
        $totals = $this->orders->totals($items);

        return view('portal.ky-cart', compact('currentAccount', 'currentUser', 'items', 'totals') + [
            'pageTitle'  => 'Carrello ricarica',
            'activeNav'  => 'ky-cards',
            'redirectTo' => $this->redirectTarget($request),
            'hasStripe'  => (bool) config('services.stripe.secret') && (bool) config('services.stripe.key'),
            'hasPaypal'  => (bool) config('services.paypal.client_id'),
        ]);
    }

    /** POST /ricarica/carrello/aggiungi — `subito=1` porta dritto alla cassa. */
    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ky_card_id' => ['required', 'integer'],
            'quantity'   => ['nullable', 'integer', 'min:1', 'max:' . KyCardOrderService::MAX_PER_LINE],
            'subito'     => ['nullable', 'boolean'],
        ]);

        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );

        $card = KyCard::active()->whereKey($data['ky_card_id'])->first();
        $params = array_filter(['redirect_to' => $this->redirectTarget($request)]);

        if (! $card) {
            return redirect()->route('portal.ky-cards.index', $params)
                ->with('error', 'Questa card non è più disponibile.');
        }

        try {
            $this->orders->add($currentAccount, $currentUser, $card, (int) ($data['quantity'] ?? 1));
        } catch (RuntimeException $e) {
            return redirect()->route('portal.ky-cards.index', $params)->with('error', $e->getMessage());
        }

        // «Acquista ora» e «Aggiungi» finiscono nello stesso posto: il
        // carrello e' la cassa, con il totale sempre sotto gli occhi. La
        // differenza e' solo nel messaggio.
        return redirect()->route('portal.ky-cart.show', $params)->with(
            'success',
            ! empty($data['subito']) ? null : $card->name . ' aggiunta al carrello.'
        );
    }

    /** POST /ricarica/carrello/{kyCard}/quantita */
    public function update(Request $request, KyCard $kyCard): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:' . KyCardOrderService::MAX_PER_LINE]]);

        [$currentAccount] = $this->resolveCurrentContext($request->user(), $this->requestedCompanyId($request));

        try {
            $this->orders->setQuantity($currentAccount, $kyCard, (int) $data['quantity']);
        } catch (RuntimeException $e) {
            return redirect()->route('portal.ky-cart.show')->with('error', $e->getMessage());
        }

        return redirect()->route('portal.ky-cart.show', array_filter(['redirect_to' => $this->redirectTarget($request)]));
    }

    /** POST /ricarica/carrello/{kyCard}/rimuovi */
    public function remove(Request $request, KyCard $kyCard): RedirectResponse
    {
        [$currentAccount] = $this->resolveCurrentContext($request->user(), $this->requestedCompanyId($request));

        $this->orders->remove($currentAccount, $kyCard);

        return redirect()->route('portal.ky-cart.show', array_filter(['redirect_to' => $this->redirectTarget($request)]));
    }

    // ── Pagamento: CARTA (Stripe Checkout) ─────────────────────────────────

    public function payByCard(Request $request, StripeSubscriptionGateway $stripe): RedirectResponse
    {
        abort_unless(config('services.stripe.secret'), 503, 'Stripe non configurato.');

        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );
        $redirectTo = $this->redirectTarget($request);

        try {
            $order = $this->orders->placeOrder($currentAccount, $currentUser, 'stripe');
        } catch (RuntimeException $e) {
            return redirect()->route('portal.ky-cart.show')->with('error', $e->getMessage());
        }

        try {
            $lineItems = [];
            foreach ($order->purchases()->with('kyCard')->get()->groupBy('ky_card_id') as $rows) {
                $first = $rows->first();
                $lineItems[] = [
                    'quantity'   => $rows->count(),
                    'price_data' => [
                        'currency'     => 'eur',
                        'unit_amount'  => (int) $first->price_eur_cents,
                        'product_data' => [
                            'name'        => 'KYCard ' . ($first->kyCard->name ?? ''),
                            'description' => 'Ricevi ' . ky_format($first->ky_amount) . ' KY',
                        ],
                    ],
                ];
            }

            $successUrl = route('portal.ky-orders.success', ['order' => $order->uuid]) . '?session_id={CHECKOUT_SESSION_ID}';
            if ($redirectTo) {
                $successUrl .= '&redirect_to=' . urlencode($redirectTo);
            }

            $session = $stripe->createCheckoutSession([
                'mode'                 => 'payment',
                'payment_method_types' => ['card'],
                'line_items'           => $lineItems,
                'success_url'          => $successUrl,
                'cancel_url'           => route('portal.ky-orders.reopen', array_filter(['order' => $order->uuid, 'redirect_to' => $redirectTo])),
                'client_reference_id'  => $order->uuid,
                'metadata'             => ['ky_order_uuid' => $order->uuid],
                'customer_email'       => $currentUser->email,
            ]);

            $order->update(['stripe_checkout_session_id' => $session->id]);

            return redirect((string) $session->url);
        } catch (\Throwable $e) {
            Log::error('KyCard ordine: errore avvio Stripe', ['order' => $order->uuid, 'error' => $e->getMessage()]);
            $this->orders->reopenIntoCart($order, $currentAccount, $currentUser);

            return redirect()->route('portal.ky-cart.show', array_filter(['redirect_to' => $redirectTo]))
                ->with('error', 'Errore avvio pagamento con carta. Riprova o scegli un altro metodo.');
        }
    }

    // ── Pagamento: PAYPAL ──────────────────────────────────────────────────

    /** POST (AJAX) — crea l'ordine e l'ordine PayPal; ritorna gli id per il bottone. */
    public function paypalCreate(Request $request): JsonResponse
    {
        abort_unless(config('services.paypal.client_id'), 503, 'PayPal non configurato.');

        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );

        try {
            $order = $this->orders->placeOrder($currentAccount, $currentUser, 'paypal');
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        try {
            $token = $this->paypalToken();
            $response = Http::withToken($token)->post($this->paypalApiBase() . '/v2/checkout/orders', [
                'intent'         => 'CAPTURE',
                'purchase_units' => [[
                    'amount'      => ['currency_code' => 'EUR', 'value' => number_format($order->total_eur_cents / 100, 2, '.', '')],
                    'description' => 'KYCard x' . $order->items_count . ' — ' . ky_format($order->total_ky) . ' KY',
                    'custom_id'   => $order->uuid,
                ]],
                'application_context' => ['brand_name' => 'KMoney', 'user_action' => 'PAY_NOW'],
            ]);

            $paypalId = $response->json('id');
            if (! $paypalId) {
                throw new \RuntimeException('PayPal non ha restituito un id ordine.');
            }

            $order->update(['paypal_order_id' => $paypalId]);

            return response()->json(['id' => $paypalId, 'order_uuid' => $order->uuid]);
        } catch (\Throwable $e) {
            Log::error('KyCard ordine: errore creazione ordine PayPal', ['order' => $order->uuid, 'error' => $e->getMessage()]);
            $this->orders->reopenIntoCart($order, $currentAccount, $currentUser);

            return response()->json(['error' => 'Errore PayPal. Riprova.'], 500);
        }
    }

    /** GET — dopo l'approvazione su PayPal: cattura, VERIFICA, accredita. */
    public function paypalCapture(Request $request, string $order): RedirectResponse
    {
        $order = $this->ownOrder($request, $order);

        if ($order->payment_method !== 'paypal' || $order->isCompleted() || $order->isRefunded()) {
            return redirect()->route('portal.ky-orders.success', ['order' => $order->uuid]);
        }

        try {
            Http::withToken($this->paypalToken())
                ->post($this->paypalApiBase() . '/v2/checkout/orders/' . $order->paypal_order_id . '/capture');

            // La prova non e' la risposta della capture ma l'ordine riletto da
            // PayPal: incassato, in euro, dell'importo esatto e con custom_id
            // uguale all'uuid di QUESTO ordine (vedi PayPalOrderVerifier).
            $pagata = app(PayPalOrderVerifier::class)->isCompletedFor(
                $order->paypal_order_id,
                (int) $order->total_eur_cents,
                $order->uuid,
                'kycard-order-paypal:' . $order->uuid,
            );

            if ($pagata) {
                $this->orders->creditOrder($order);
            }
        } catch (\Throwable $e) {
            Log::error('KyCard ordine: errore capture PayPal', ['order' => $order->uuid, 'error' => $e->getMessage()]);
        }

        return redirect()->route('portal.ky-orders.success', array_filter([
            'order'       => $order->uuid,
            'redirect_to' => $this->redirectTarget($request),
        ]));
    }

    // ── Pagamento: BONIFICO ────────────────────────────────────────────────

    public function payByBankTransfer(Request $request): RedirectResponse
    {
        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );

        try {
            $order = $this->orders->placeOrder($currentAccount, $currentUser, 'bank_transfer');
        } catch (RuntimeException $e) {
            return redirect()->route('portal.ky-cart.show')->with('error', $e->getMessage());
        }

        return redirect()->route('portal.ky-orders.bank-transfer', array_filter([
            'order'       => $order->uuid,
            'redirect_to' => $this->redirectTarget($request),
        ]));
    }

    public function bankTransfer(Request $request, string $order): View
    {
        $order = $this->ownOrder($request, $order);
        abort_unless($order->payment_method === 'bank_transfer', 404);

        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );

        return view('portal.ky-order-bank-transfer', compact('order', 'currentAccount', 'currentUser') + [
            'lines'           => $this->linesOf($order),
            'pageTitle'       => 'Istruzioni bonifico',
            'activeNav'       => 'ky-cards',
            'bankIban'        => config('kmoney.bank_iban'),
            'bankName'        => config('kmoney.bank_name'),
            'bankBeneficiary' => config('kmoney.bank_beneficiary'),
            'redirectTo'      => $this->redirectTarget($request),
        ]);
    }

    // ── Esito e annullamento ───────────────────────────────────────────────

    public function success(Request $request, string $order): View
    {
        $order = $this->ownOrder($request, $order);

        // Come per la singola card: la prova e' la sessione SALVATA sull'ordine,
        // mai il ?session_id= che arriva dal browser, e solo se l'ordine non e'
        // gia' chiuso. Una riga `failed` (tentativo dato per abbandonato) si
        // accredita lo stesso se il gestore di pagamento conferma l'incasso.
        if (! $order->isCompleted() && ! $order->isRefunded()) {
            $pagata = false;

            if ($order->payment_method === 'stripe') {
                $pagata = app(StripeCheckoutVerifier::class)->isPaidFor(
                    $order->stripe_checkout_session_id,
                    (int) $order->total_eur_cents,
                    $order->uuid,
                    'kycard-order:' . $order->uuid,
                );
            } elseif ($order->payment_method === 'paypal') {
                $pagata = app(PayPalOrderVerifier::class)->isCompletedFor(
                    $order->paypal_order_id,
                    (int) $order->total_eur_cents,
                    $order->uuid,
                    'kycard-order-paypal-recupero:' . $order->uuid,
                );
            }

            if ($pagata) {
                $this->orders->creditOrder($order);
            }

            $order->refresh();
        }

        return view('portal.ky-order-success', [
            'order'          => $order,
            'lines'          => $this->linesOf($order),
            'pageTitle'      => $order->isCompleted() ? 'Ricarica completata!' : 'Ricarica in attesa',
            'activeNav'      => 'ky-cards',
            'currentAccount' => $order->account,
            'currentUser'    => $request->user(),
            'redirectTo'     => $this->redirectTarget($request),
        ]);
    }

    /**
     * Il cliente torna indietro da Stripe senza pagare (cancel_url) o chiude il
     * popup PayPal: le card tornano nel carrello. Non tocca ordini chiusi.
     */
    public function reopen(Request $request, string $order): RedirectResponse
    {
        $order = $this->ownOrder($request, $order);

        [$currentAccount, $currentUser] = $this->resolveCurrentContext(
            $request->user(), $this->requestedCompanyId($request)
        );

        $this->orders->reopenIntoCart($order, $currentAccount, $currentUser);

        if ($request->expectsJson()) {
            return redirect()->route('portal.ky-cart.show');
        }

        return redirect()->route('portal.ky-cart.show', array_filter(['redirect_to' => $this->redirectTarget($request)]))
            ->with('info', 'Pagamento non completato: le tue card sono ancora nel carrello.');
    }

    // ── Helper ─────────────────────────────────────────────────────────────

    private function ownOrder(Request $request, string $uuid): KyCardOrder
    {
        return KyCardOrder::where('uuid', $uuid)
            ->where('user_id', $request->user()->id)
            ->with('account')
            ->firstOrFail();
    }

    /** Righe dell'ordine raggruppate per taglio: [['card' => KyCard, 'qty' => int, 'price' => int, 'ky' => int]]. */
    private function linesOf(KyCardOrder $order): array
    {
        return $order->purchases()->with('kyCard')->get()->groupBy('ky_card_id')->map(function ($rows) {
            $first = $rows->first();

            return [
                'card'  => $first->kyCard,
                'qty'   => $rows->count(),
                'price' => (int) $first->price_eur_cents,
                'ky'    => (int) $first->ky_amount,
            ];
        })->values()->all();
    }

    private function redirectTarget(Request $request): ?string
    {
        $target = $request->input('redirect_to');
        if (! is_string($target)) {
            return null;
        }
        $target = trim($target);

        if ($target === '' || ! str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '://')) {
            return null;
        }

        return $target;
    }

    private function paypalApiBase(): string
    {
        return config('services.paypal.mode', 'sandbox') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    private function paypalToken(): string
    {
        $token = (string) Http::asForm()
            ->withBasicAuth(config('services.paypal.client_id'), config('services.paypal.secret'))
            ->post($this->paypalApiBase() . '/v1/oauth2/token', ['grant_type' => 'client_credentials'])
            ->json('access_token');

        if ($token === '') {
            throw new \RuntimeException('Token PayPal non ottenuto.');
        }

        return $token;
    }
}

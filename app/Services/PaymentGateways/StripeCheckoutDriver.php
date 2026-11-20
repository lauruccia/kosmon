<?php

namespace App\Services\PaymentGateways;

use App\Models\GiftCardOrder;
use App\Models\MarketplaceOrderPayment;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Driver Stripe: usa la Checkout Session REST API di Stripe direttamente via
 * Http:: (niente SDK Composer, per compatibilità col deploy cPanel che non
 * esegue "composer install"). Autenticazione con la secret key PROPRIA
 * dell'azienda venditrice — il pagamento arriva sul suo account Stripe.
 */
class StripeCheckoutDriver implements PaymentGatewayDriver
{
    private const API_BASE = 'https://api.stripe.com/v1';

    public function initiate(
        PaymentGateway $gateway,
        MarketplaceOrderPayment $payment,
        string $successUrl,
        string $cancelUrl
    ): ?string {
        $secretKey = $gateway->credential('secret_key');

        $productName = $payment->listing?->title ?? 'Ordine Kosmopay #' . $payment->uuid;

        // Gift card: la sessione scade da sola (minimo consentito da Stripe: 30
        // minuti), cosi' un link vecchio non si puo' pagare dopo l'annullamento.
        $scadenza = $payment->isForGiftCard() ? time() + 31 * 60 : null;

        $response = Http::asForm()
            ->withToken($secretKey)
            ->post(self::API_BASE . '/checkout/sessions', array_filter([
                'expires_at'                                        => $scadenza,
                'mode'                                              => 'payment',
                'success_url'                                       => $successUrl,
                'cancel_url'                                        => $cancelUrl,
                'client_reference_id'                                => $payment->uuid,
                'metadata[marketplace_order_payment_id]'             => (string) $payment->id,
                'line_items[0][quantity]'                            => 1,
                'line_items[0][price_data][currency]'                => strtolower($payment->currency_code),
                'line_items[0][price_data][unit_amount]'             => $payment->amount,
                'line_items[0][price_data][product_data][name]'      => $productName,
            ], fn ($v) => $v !== null));

        if ($response->failed()) {
            Log::error('Stripe checkout session creation failed', [
                'payment_id' => $payment->id,
                'status'     => $response->status(),
                'body'       => $response->body(),
            ]);

            $payment->update(['status' => MarketplaceOrderPayment::STATUS_FAILED]);

            return null;
        }

        $session = $response->json();

        $payment->update([
            'provider'           => PaymentGateway::PROVIDER_STRIPE,
            'payment_gateway_id' => $gateway->id,
            'provider_reference' => $session['id'] ?? null,
            'status'             => MarketplaceOrderPayment::STATUS_AWAITING_CONFIRMATION,
        ]);

        // Il tempo concesso alla card non puo' finire prima della sessione: se
        // il cliente apre il pagamento tardi, si allunga la scadenza (con un
        // margine) invece di annullare sotto i suoi occhi.
        if ($scadenza) {
            $gc = GiftCardOrder::query()->where('order_id', $payment->order_id)->first();
            $fine = Carbon::createFromTimestamp($scadenza + 120);

            if ($gc && (! $gc->payment_expires_at || $gc->payment_expires_at->lt($fine))) {
                $gc->forceFill(['payment_expires_at' => $fine])->save();
            }
        }

        return $session['url'] ?? null;
    }

    /**
     * Com'e' la sessione di pagamento, SENZA toccare niente:
     * 'paid' | 'expired' | 'open' | 'unknown' (Stripe non risponde o risposta
     * illeggibile: chi chiama non deve mai annullare in questo caso).
     */
    public function inspect(PaymentGateway $gateway, MarketplaceOrderPayment $payment): string
    {
        if (! $payment->provider_reference) {
            return 'unknown';
        }

        try {
            $response = Http::withToken($gateway->credential('secret_key'))
                ->get(self::API_BASE.'/checkout/sessions/'.$payment->provider_reference);
        } catch (\Throwable $e) {
            Log::warning('Stripe inspect failed', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);

            return 'unknown';
        }

        if ($response->failed()) {
            return 'unknown';
        }

        $session = $response->json();

        if (($session['payment_status'] ?? null) === 'paid') {
            return 'paid';
        }

        return match ($session['status'] ?? null) {
            'expired' => 'expired',
            'open' => 'open',
            default => 'unknown',
        };
    }

    /**
     * Chiude una sessione ancora aperta cosi' non si puo' piu' pagare. Se nel
     * frattempo e' stata pagata Stripe rifiuta la chiusura: lo si scopre
     * rileggendo la sessione. Ritorna lo stesso vocabolario di inspect().
     */
    public function closeSession(PaymentGateway $gateway, MarketplaceOrderPayment $payment): string
    {
        try {
            Http::asForm()
                ->withToken($gateway->credential('secret_key'))
                ->post(self::API_BASE.'/checkout/sessions/'.$payment->provider_reference.'/expire');
        } catch (\Throwable $e) {
            Log::warning('Stripe expire failed', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);
        }

        return $this->inspect($gateway, $payment);
    }

    public function verify(
        PaymentGateway $gateway,
        MarketplaceOrderPayment $payment,
        Request $request
    ): bool {
        if (! $payment->provider_reference) {
            return false;
        }

        $secretKey = $gateway->credential('secret_key');

        $response = Http::withToken($secretKey)
            ->get(self::API_BASE . '/checkout/sessions/' . $payment->provider_reference);

        if ($response->failed()) {
            Log::error('Stripe checkout session verify failed', [
                'payment_id' => $payment->id,
                'status'     => $response->status(),
                'body'       => $response->body(),
            ]);

            return false;
        }

        $session = $response->json();

        if (($session['payment_status'] ?? null) === 'paid') {
            $payment->update([
                'status'  => MarketplaceOrderPayment::STATUS_PAID,
                'paid_at' => now(),
            ]);

            return true;
        }

        return false;
    }
}

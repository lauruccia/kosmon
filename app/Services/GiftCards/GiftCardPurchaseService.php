<?php

namespace App\Services\GiftCards;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\GiftCardOrder;
use App\Models\GiftCardProduct;
use App\Models\GiftCardProvider;
use App\Models\GiftCardVoucher;
use App\Models\Listing;
use App\Models\MarketplaceOrderPayment;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentGateways\StripeCheckoutDriver;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Notifications\GiftCardDeliveredNotification;
use App\Notifications\GiftCardSoldNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * L'acquisto di una gift card: il cliente paga in KY a Knm srl, Knm compra la
 * card dal fornitore, il codice arriva al cliente.
 *
 * L'ORDINE DELLE COSE e' la parte che conta, perche' qui si mescolano due
 * mondi che non condividono una transazione: il nostro database e la rete.
 *
 *   1. Prima di toccare i KY si controlla tutto quello che si puo' controllare
 *      (card in vendita, fornitore acceso e nello stesso ambiente, prezzo
 *      coerente, saldo del fornitore). Un rifiuto qui non costa niente a
 *      nessuno.
 *   2. Il pagamento in KY e il record dell'acquisto nascono INSIEME, in una
 *      transazione: o ci sono tutti e due o nessuno. Il pagamento usa
 *      `OrderService::place()`, lo stesso di ogni altro acquisto dello shop,
 *      quindi saldo, fido, sospensioni e permessi sono quelli di sempre.
 *   3. Solo DOPO, fuori da ogni transazione, si chiama il fornitore. Una
 *      chiamata di rete dentro una transazione terrebbe bloccati i conti per
 *      tutta la durata di un timeout.
 *   4. L'esito del fornitore decide: voucher (consegna), rifiuto chiaro
 *      (rimborso), silenzio o risposta illeggibile (si aspetta e si
 *      ricontrolla, MAI un rimborso a occhi chiusi: potrebbe aver comprato).
 *
 * Il fornitore riceve sempre la stessa chiave di idempotenza per lo stesso
 * acquisto, quindi ripetere la chiamata non puo' comprare due volte.
 *
 * Dopo l'emissione del voucher non si annulla niente (decisione di Laura): il
 * codice e' un bene consegnato e non si puo' ritirare.
 *
 * CARD PAGATE IN PARTE IN EURO (20/11/2026). L'admin decide per ogni card la
 * percentuale pagata in KY (25/50/75/100). Con meno di 100 la card ha una quota
 * in euro, incassata con Stripe sul conto di Knm srl. La regola che tiene in
 * piedi tutto: il fornitore si chiama SOLO a quota in euro incassata. Prima la
 * card sta in `awaiting_payment` (KY gia' incassati, fornitore mai chiamato);
 * se la quota non arriva entro 60 minuti l'ordine si annulla e i KY tornano.
 * Con 100% KY niente di tutto questo esiste: la strada e' quella di sempre.
 */
class GiftCardPurchaseService
{
    /** Quanto tempo ha il cliente per pagare la quota in euro. */
    public const PAYMENT_WINDOW_MINUTES = 60;

    public function __construct(
        private readonly OrderService $orders,
        private readonly GiftCardDrivers $drivers,
        private readonly GiftCardAlerts $alerts,
    ) {
    }

    /**
     * @throws RuntimeException con un messaggio gia' pronto per il cliente
     *                          (in quel caso nessun KY e' stato mosso)
     */
    public function buy(
        Account $buyerAccount,
        User $user,
        Listing $listing,
        ?string $requestKey = null,
        ?string $ip = null,
        ?int $amountCents = null,
    ): GiftCardOrder {
        $key = $this->chiave($requestKey);

        // Lo stesso modulo inviato due volte (doppio clic, F5) arriva qui con
        // la stessa chiave: si restituisce l'acquisto di prima, non se ne fa
        // un secondo e non si addebita niente.
        if ($esistente = GiftCardOrder::query()->where('idempotency_key', $key)->first()) {
            return $this->dellUtente($esistente, $user);
        }

        // Tutto quello che si puo' controllare PRIMA di muovere i KY: card in
        // vendita, limite d'acquisto, quota in euro incassabile. Un rifiuto qui
        // non costa niente a nessuno.
        [
            'product' => $product,
            'amount' => $amount,
            'ky' => $kyPrice,
            'ky_part' => $kyAtteso,
            'eur_part' => $eurAtteso,
        ] = $this->preflight($buyerAccount, $listing, $amountCents);

        $driver = $this->drivers->driver($product->provider->key);

        $this->assertFornitoreRaggiungibile($driver, $product, $amount);

        try {
            $gc = DB::transaction(function () use ($buyerAccount, $user, $listing, $product, $amount, $kyPrice, $kyAtteso, $eurAtteso, $key, $ip) {
                $ordine = $this->orders->place(
                    buyerAccount: $buyerAccount,
                    user: $user,
                    righe: [['listing' => $listing, 'quantity' => 1]],
                    ipAddress: $ip,
                    permettiGiftCard: true,
                    // Solo per le card a importo variabile: il prezzo e' quello
                    // dell'importo scelto, non quello della scheda.
                    prezzoGiftCardKy: $product->value_is_variable ? $kyPrice : null,
                );

                if ((int) $ordine->total_ky !== $kyAtteso || (int) $ordine->total_eur !== $eurAtteso) {
                    // Non deve succedere (prezzo e percentuale verificati qui
                    // sopra): se succede, meglio fermare tutto che incassare una
                    // cifra diversa dal prezzo della card. Il lancio annulla il
                    // pagamento.
                    throw new RuntimeException('Il prezzo di questa card è in aggiornamento: riprova fra poco.');
                }

                // Il controllo vero sul limite d'acquisto: OrderService::place()
                // ha bloccato la scheda, quindi due acquisti simultanei della
                // stessa card si mettono in fila e il secondo vede il primo.
                // Un rifiuto qui annulla anche il pagamento appena fatto.
                $this->limits()->assertCanBuy($buyerAccount, $product);

                $inAttesa = $eurAtteso > 0;

                return GiftCardOrder::create([
                    'provider_id'      => $product->provider_id,
                    'product_id'       => $product->id,
                    'order_id'         => $ordine->id,
                    'idempotency_key'  => $key,
                    'status'           => $inAttesa ? GiftCardOrder::STATUS_AWAITING_PAYMENT : GiftCardOrder::STATUS_PENDING,
                    'amount_cents'     => $amount,
                    'ky_charged_cents' => (int) $ordine->total_ky,
                ] + ($inAttesa ? [
                    // Le colonne nuove si scrivono SOLO quando servono: un
                    // acquisto tutto in KY non le tocca.
                    'eur_charged_cents'  => (int) $ordine->total_eur,
                    'payment_expires_at' => now()->addMinutes(self::PAYMENT_WINDOW_MINUTES),
                ] : []));
            });
        } catch (UniqueConstraintViolationException) {
            // Due invii simultanei con la stessa chiave: il secondo ha perso la
            // corsa e la sua transazione, pagamento compreso, e' stata annullata.
            $gc = GiftCardOrder::query()->where('idempotency_key', $key)->firstOrFail();

            return $this->dellUtente($gc, $user);
        }

        // Quota in euro da incassare: il fornitore NON si chiama adesso. Lo
        // chiamera' onQuotaPaid() quando Stripe conferma il pagamento.
        if ($gc->isAwaitingPayment()) {
            return $gc;
        }

        return $this->fulfil($gc);
    }

    // ── Quota in euro: preflight, incasso, scadenza ──────────────────────

    /**
     * Cosa si compra, a che prezzo e come si divide fra KY ed euro, dopo aver
     * controllato che si possa davvero comprare: limite d'acquisto e quota in
     * euro incassabile. Non muove niente. Lo usano la cassa (per dirlo prima
     * di mostrare il totale) e buy().
     *
     * @return array{product: GiftCardProduct, amount: int, ky: int, ky_part: int, eur_part: int}
     *
     * @throws RuntimeException con un messaggio gia' pronto per il cliente
     */
    public function preflight(Account $account, Listing $listing, ?int $amountCents = null): array
    {
        $q = $this->quote($listing, $amountCents);

        // Un acquisto dello stesso cliente rimasto ad aspettare la quota in
        // euro oltre il tempo concesso non deve occupare un posto nel limite:
        // lo si chiude adesso, senza aspettare il cron.
        $this->scadiDelCliente($account, $q['product']);

        $this->limits()->assertCanBuy($account, $q['product']);

        [$kyPart, $eurPart] = $this->split($listing, $q['ky']);

        $this->assertQuotaInEuroIncassabile($listing, $eurPart);

        return $q + ['ky_part' => $kyPart, 'eur_part' => $eurPart];
    }

    /**
     * Come si divide un prezzo in KY fra KY ed euro: la stessa regola dello
     * shop (`Listing::effective_ky_amount`), arrotondata allo stesso modo.
     * Con 100% la quota in euro e' zero e tutto torna come prima.
     *
     * @return array{0: int, 1: int} [quota KY, quota euro] in centesimi
     */
    public function split(Listing $listing, int $kyPrice): array
    {
        $pct = (int) $listing->effective_ky_percentage;
        $ky = (int) round($kyPrice * $pct / 100);

        return [$ky, $kyPrice - $ky];
    }

    /**
     * La quota in euro delle card si incassa SOLO con Stripe (decisione di
     * Laura, 20/11/2026): e' istantaneo e la card si emette appena arriva.
     * Il bonifico richiede una conferma a mano e PayPal qui non e' previsto.
     * Se Knm non ha Stripe attivo si rifiuta PRIMA di muovere i KY.
     *
     * @throws RuntimeException
     */
    public function assertQuotaInEuroIncassabile(Listing $listing, int $eur): void
    {
        if ($eur <= 0) {
            return;
        }

        $nonDisponibile = 'Il pagamento in euro di questa card non è al momento disponibile: riprova più tardi.';

        $stripe = PaymentGateway::query()
            ->where('company_id', $listing->company_id)
            ->where('provider', PaymentGateway::PROVIDER_STRIPE)
            ->active()
            ->get()
            ->first(fn (PaymentGateway $g) => $g->is_configured);

        if (! $stripe) {
            Log::critical('giftcard.stripe.missing', ['company_id' => $listing->company_id]);

            $this->alerts->raise(
                'stripe_missing',
                'le gift card in euro non si possono vendere',
                [
                    'Un cliente ha provato a comprare una gift card con una quota in euro, ma il venditore delle card non ha Stripe attivo e configurato.',
                    'Attivalo da /azienda/pagamenti (o dal pannello dell\'azienda): finché manca, quelle card risultano "non disponibili".',
                ],
            );

            throw new RuntimeException($nonDisponibile);
        }

        $minimo = (int) config('kmoney.shop.min_euro_quota', 50);

        if ($minimo > 0 && $eur < $minimo) {
            throw new RuntimeException(
                'La quota in euro di questa card ('.number_format($eur / 100, 2, ',', '.').' €) è troppo bassa per essere incassata con la carta: '
                .'il minimo è '.number_format($minimo / 100, 2, ',', '.').' €. Scegli un importo più alto.'
            );
        }
    }

    /**
     * La quota in euro risulta incassata: ora, e solo ora, si compra la card.
     * Si puo' chiamare quante volte si vuole (ritorno del cliente, cron,
     * pulsante admin): il passaggio awaiting_payment -> pending e' atomico,
     * quindi vince un chiamante solo e il fornitore non viene chiamato due
     * volte (e comunque ha la sua chiave di idempotenza).
     */
    public function onQuotaPaid(MarketplaceOrderPayment $payment): ?GiftCardOrder
    {
        $gc = GiftCardOrder::query()->where('order_id', $payment->order_id)->first();

        if (! $gc || $payment->status !== MarketplaceOrderPayment::STATUS_PAID) {
            return $gc;
        }

        // Pagata dopo che l'ordine era gia' stato chiuso: gli euro sono arrivati
        // ma la card non c'e'. Non si inventa niente, si avvisa chi deve rimborsare.
        if (in_array($gc->status, [GiftCardOrder::STATUS_FAILED, GiftCardOrder::STATUS_REFUNDED], true)) {
            $this->avvisaRimborsoEuro($gc, true);

            return $gc;
        }

        $passato = GiftCardOrder::query()
            ->whereKey($gc->id)
            ->where('status', GiftCardOrder::STATUS_AWAITING_PAYMENT)
            ->update(['status' => GiftCardOrder::STATUS_PENDING, 'last_error' => null]);

        if ($passato === 0) {
            return $gc->refresh();
        }

        AuditLog::create([
            'actor_user_id' => null,
            'event' => 'giftcard.quota_paid',
            'auditable_type' => GiftCardOrder::class,
            'auditable_id' => $gc->id,
            'context' => ['order_id' => $gc->order_id, 'eur' => $gc->eur_charged_cents, 'ky' => $gc->ky_charged_cents],
        ]);

        return $this->fulfil($gc->refresh());
    }

    /**
     * Un acquisto che aspetta la quota in euro: se e' arrivata si consegna, se
     * il tempo e' scaduto si annulla e si restituiscono i KY, altrimenti si
     * aspetta. Mai un annullamento al buio: prima si chiede a Stripe, perche'
     * il cliente puo' aver pagato e chiuso il browser prima di tornare da noi.
     */
    private function controllaPagamento(GiftCardOrder $gc): GiftCardOrder
    {
        $payment = MarketplaceOrderPayment::query()->with('paymentGateway')->where('order_id', $gc->order_id)->first();

        if (! $payment) {
            Log::critical('giftcard.awaiting.no_payment', ['gift_card_order' => $gc->uuid]);

            return $gc;
        }

        if ($payment->isPaid()) {
            return $this->onQuotaPaid($payment) ?? $gc;
        }

        // Annullato a mano da un admin o dal venditore mentre aspettava: i KY
        // sono gia' tornati, qui si chiude solo la scheda della card.
        $ordine = Order::query()->find($gc->order_id);
        if ($ordine && $ordine->status === Order::STATUS_CANCELLED) {
            $gc->forceFill([
                'status' => GiftCardOrder::STATUS_REFUNDED,
                'refunded_at' => now(),
                'refund_transfer_id' => $ordine->refund_transfer_id,
                'last_error' => 'Ordine annullato prima del pagamento in euro.',
            ])->save();

            return $gc;
        }

        if (! $gc->paymentIsDue()) {
            return $gc;
        }

        if ($payment->provider === PaymentGateway::PROVIDER_STRIPE && $payment->provider_reference && $payment->paymentGateway) {
            $stripe = app(StripeCheckoutDriver::class);
            $stato = $stripe->inspect($payment->paymentGateway, $payment);

            // Il tempo e' scaduto ma la sessione e' ancora aperta: la si chiude
            // noi, cosi' nessuno puo' piu' pagarla dopo l'annullamento.
            if ($stato === 'open') {
                $stato = $stripe->closeSession($payment->paymentGateway, $payment);
            }

            if ($stato === 'paid') {
                // Pagato e mai tornato sul sito: si registra adesso.
                $stripe->verify($payment->paymentGateway, $payment, Request::create('/'));

                return $this->onQuotaPaid($payment->refresh()) ?? $gc;
            }

            // Stripe non risponde o la sessione non e' (ancora) scaduta: si
            // riprova al prossimo giro, MAI si annulla senza saperlo.
            if ($stato !== 'expired') {
                return $gc;
            }
        }

        return $this->fallisci(
            $gc,
            'Il pagamento in euro non è arrivato entro '.self::PAYMENT_WINDOW_MINUTES.' minuti: ordine annullato e KY restituiti.',
            null
        );
    }

    /** Chiude gli acquisti scaduti di QUESTO cliente (per questa card), senza aspettare il cron. */
    public function scadiDelCliente(Account $account, ?GiftCardProduct $product = null): void
    {
        $scaduti = GiftCardOrder::query()
            ->where('status', GiftCardOrder::STATUS_AWAITING_PAYMENT)
            ->where('payment_expires_at', '<=', now())
            ->when($product, fn ($q) => $q->where('product_id', $product->id))
            ->whereHas('order', fn ($q) => $q->where('buyer_account_id', $account->id))
            ->limit(10)
            ->get();

        foreach ($scaduti as $gc) {
            $this->chiudiSeScaduto($gc);
        }
    }

    /** Come reconcile(), ma pensato per chi lo chiama da una pagina: non lancia mai. */
    public function chiudiSeScaduto(GiftCardOrder $gc): GiftCardOrder
    {
        try {
            return $this->reconcile($gc);
        } catch (Throwable $e) {
            Log::error('giftcard.awaiting.check_failed', ['gift_card_order' => $gc->uuid, 'error' => $e->getMessage()]);

            return $gc;
        }
    }

    private function limits(): GiftCardPurchaseLimits
    {
        return app(GiftCardPurchaseLimits::class);
    }

    /**
     * Compra la card dal fornitore e chiude l'acquisto in un modo o nell'altro.
     * Si puo' richiamare quante volte serve su un acquisto non concluso:
     * la chiave di idempotenza garantisce che il fornitore non venda due volte.
     */
    public function fulfil(GiftCardOrder $gc): GiftCardOrder
    {
        $gc->refresh();

        if ($gc->status !== GiftCardOrder::STATUS_PENDING) {
            return $gc;
        }

        $gc->loadMissing('product', 'provider');
        $driver = $this->drivers->driver($gc->provider->key);

        $gc->forceFill(['attempts' => $gc->attempts + 1, 'last_attempt_at' => now()])->save();

        try {
            $ordineFornitore = $driver->placeOrder(
                $gc->product->external_code,
                (int) $gc->amount_cents,
                $gc->idempotency_key,
                $this->premiDaUsare($driver, $gc),
            );
        } catch (GiftCardDriverException $e) {
            return $this->gestisciErrore($gc, $e);
        }

        return $this->gestisciOrdineFornitore($gc, $ordineFornitore);
    }

    /**
     * Rimette in moto un acquisto rimasto a meta': lo chiama il comando
     * pianificato. Non fa mai niente di irreversibile da solo, a parte quello
     * che l'esito del fornitore dimostra.
     */
    public function reconcile(GiftCardOrder $gc): GiftCardOrder
    {
        $gc->refresh();

        return match ($gc->status) {
            GiftCardOrder::STATUS_AWAITING_PAYMENT => $this->controllaPagamento($gc),
            GiftCardOrder::STATUS_PENDING  => $this->fulfil($gc),
            GiftCardOrder::STATUS_RESERVED => $this->controllaPrenotazione($gc),
            GiftCardOrder::STATUS_FAILED   => $this->rimborsa($gc, (string) ($gc->last_error ?: 'Acquisto non riuscito')),
            default                        => $gc,
        };
    }

    // ── Esiti del fornitore ──────────────────────────────────────────────

    /**
     * Quanti premi del fornitore usare a copertura di questo acquisto. Zero se
     * l'interruttore e' spento, se la card e' a importo variabile (il costo
     * non e' noto prima) o se i premi non si riescono a leggere: i premi sono
     * un risparmio, mai una ragione per non vendere.
     */
    private function premiDaUsare(GiftCardDriver $driver, GiftCardOrder $gc): int
    {
        if (! GiftCardSettings::useRewards() || $gc->product->value_is_variable) {
            return 0;
        }

        try {
            $costo = (int) ($gc->product->cost_cents ?? 0);

            return max(0, min($driver->balance()->rewardAvailableCents, $costo));
        } catch (GiftCardDriverException) {
            return 0;
        }
    }

    private function gestisciOrdineFornitore(GiftCardOrder $gc, ProviderOrder $po): GiftCardOrder
    {
        if ($po->isCancelled()) {
            return $this->fallisci($gc, 'Il fornitore ha annullato l\'ordine.', $po->orderNumber);
        }

        if ($po->isCompleted() && ($po->voucherCode === null || $po->voucherCode === '')) {
            // "Completato" senza codice e' una risposta che non si capisce: si
            // tiene l'ordine e si richiede il dettaglio, senza rimborsare.
            $gc->forceFill([
                'status'                => GiftCardOrder::STATUS_RESERVED,
                'external_order_number' => $po->orderNumber,
                'last_error'            => 'Il fornitore ha confermato senza codice: ricontrollo.',
            ])->save();

            return $gc;
        }

        if ($po->isCompleted()) {
            return $this->consegna($gc, $po);
        }

        // Prenotato: il fornitore ci lavora, il codice arrivera'.
        $gc->forceFill([
            'status'                => GiftCardOrder::STATUS_RESERVED,
            'external_order_number' => $po->orderNumber,
            'last_error'            => null,
        ])->save();

        return $gc;
    }

    private function gestisciErrore(GiftCardOrder $gc, GiftCardDriverException $e): GiftCardOrder
    {
        $gc->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();

        // Si rimborsa SOLO davanti a un rifiuto definitivo: il fornitore ha
        // detto no e non puo' aver comprato. Un errore ritentabile (429, 409:
        // "ordine gia' in corso" vuol dire che esiste!) o ambiguo (timeout,
        // 500, risposta illeggibile) lascia l'acquisto in attesa: potrebbe
        // essere andato a buon fine, e rimborsare un codice gia' emesso
        // vorrebbe dire regalarlo.
        if ($e->ambiguous || $e->retryable) {
            Log::warning('giftcard.purchase.pending', [
                'gift_card_order' => $gc->uuid,
                'kind'            => $e->kind,
                'status'          => $e->httpStatus,
            ]);

            return $gc;
        }

        // Credenziali, indirizzo o saldo del fornitore: e' un problema NOSTRO
        // che il cliente non puo' risolvere e che l'admin deve vedere subito.
        if (in_array($e->kind, [GiftCardDriverException::KIND_AUTH, GiftCardDriverException::KIND_CONFIG, GiftCardDriverException::KIND_INSUFFICIENT], true)) {
            Log::critical('giftcard.provider.unusable', [
                'gift_card_order' => $gc->uuid,
                'kind'            => $e->kind,
                'provider_error'  => $e->providerError,
            ]);

            $this->alerts->raise(
                'unusable:' . $e->kind,
                'il fornitore non accetta più gli acquisti',
                [
                    'Il fornitore ha rifiutato un acquisto per un problema nostro (' . $e->kind . '): le card non si possono vendere finché non è risolto.',
                    'Causa riportata: ' . mb_substr((string) $e->getMessage(), 0, 300),
                    $e->kind === GiftCardDriverException::KIND_INSUFFICIENT
                        ? 'Ricarica il saldo in euro presso il fornitore.'
                        : 'Controlla le chiavi API e l\'indirizzo del fornitore nel file .env del server.',
                ],
                180,
            );
        }

        return $this->fallisci($gc, $e->getMessage(), null);
    }

    private function controllaPrenotazione(GiftCardOrder $gc): GiftCardOrder
    {
        $gc->loadMissing('provider');
        $driver = $this->drivers->driver($gc->provider->key);

        try {
            $po = $driver->getOrder((string) $gc->external_order_number);
        } catch (GiftCardDriverException $e) {
            $gc->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();

            return $gc;
        }

        if ($po->isCompleted() && $po->voucherCode) {
            return $this->consegna($gc, $po);
        }

        if ($po->isCancelled()) {
            return $this->fallisci($gc, 'Il fornitore ha annullato l\'ordine.', $po->orderNumber);
        }

        return $gc;
    }

    // ── Consegna e rimborso ──────────────────────────────────────────────

    private function consegna(GiftCardOrder $gc, ProviderOrder $po): GiftCardOrder
    {
        DB::transaction(function () use ($gc, $po) {
            GiftCardVoucher::updateOrCreate(
                ['gift_card_order_id' => $gc->id],
                [
                    'code'       => $po->voucherCode,
                    'pin'        => $po->voucherPin,
                    'url'        => $po->voucherUrl,
                    'expires_on' => $po->expiresOn,
                ],
            );

            // Il saldo memorizzato scende del costo della card appena comprata:
            // resta credibile fra un controllo programmato e l'altro.
            if ((int) $po->costCents > 0) {
                GiftCardProvider::query()
                    ->whereKey($gc->provider_id)
                    ->where('last_balance_cents', '>=', (int) $po->costCents)
                    ->decrement('last_balance_cents', (int) $po->costCents);
            }

            $gc->forceFill([
                'status'                => GiftCardOrder::STATUS_COMPLETED,
                'external_order_number' => $po->orderNumber,
                'cost_cents'            => $po->costCents,
                'completed_at'          => now(),
                'last_error'            => null,
                // La foto dei conti: premi, tipo di margine e IVA del momento.
                'reward_earned_cents'   => $po->rewardEarnedCents,
                'reward_used_cents'     => $po->rewardUsedCents,
                'margin_type'           => $po->marginType ?? $gc->product?->margin_type,
                'vat_type'              => $po->vatType ?? $gc->product?->vat_type,
                'vat_rate_bp'           => $po->vatRateBp ?? $gc->product?->vat_rate_bp,
            ])->save();

            // La card e' un bene digitale: nasce gia' consegnata. Da qui
            // l'ordine non e' piu' annullabile ne' rimborsabile col reso.
            Order::query()->whereKey($gc->order_id)->update([
                'status'       => Order::STATUS_DELIVERED,
                'shipped_at'   => now(),
                'delivered_at' => now(),
            ]);

            AuditLog::create([
                'actor_user_id'  => null,
                'event'          => 'giftcard.order_completed',
                'auditable_type' => GiftCardOrder::class,
                'auditable_id'   => $gc->id,
                // Mai il codice: solo i numeri che servono a ricostruire i conti.
                'context'        => [
                    'order_id'      => $gc->order_id,
                    'provider_order' => $po->orderNumber,
                    'face_cents'    => $gc->amount_cents,
                    'cost_cents'    => $po->costCents,
                    'reward_earned' => $po->rewardEarnedCents,
                    'reward_used'   => $po->rewardUsedCents,
                    'ky_charged'    => $gc->ky_charged_cents,
                ],
            ]);
        });

        $gc->refresh();
        $this->inviaCodiceAlCliente($gc);

        return $gc;
    }

    /**
     * La mail col codice. Parte una volta sola per card (la chiave in cache
     * regge anche due processi che consegnano insieme) e non puo' mai far
     * fallire la consegna: il codice e' gia' salvato e visibile nella pagina
     * dell'ordine.
     */
    private function inviaCodiceAlCliente(GiftCardOrder $gc): void
    {
        try {
            if (! Cache::add('giftcard.mail.' . $gc->id, 1, now()->addDays(30))) {
                return;
            }

            $ordine  = Order::query()->find($gc->order_id);
            $utente  = $ordine ? User::query()->find($ordine->buyer_user_id) : null;
            $voucher = $gc->voucher()->first();

            if (! $ordine || ! $utente || ! $utente->email || ! $voucher) {
                return;
            }

            $gc->loadMissing('product');
            $utente->notify(new GiftCardDeliveredNotification($gc, $voucher, $ordine));
            $this->avvisaVenditore($gc, $ordine, $utente);
        } catch (Throwable $e) {
            Log::error('giftcard.delivery_mail_failed', ['gift_card_order' => $gc->uuid, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Avviso al venditore. Una volta sola per card, mai senza il codice, e un
     * errore qui non tocca ne' la consegna ne' la mail al cliente.
     */
    private function avvisaVenditore(GiftCardOrder $gc, Order $ordine, User $compratore): void
    {
        try {
            if (! Cache::add('giftcard.mail.seller.' . $gc->id, 1, now()->addDays(30))) {
                return;
            }

            $azienda      = Company::query()->find(config('giftcards.seller_company_id'));
            $destinatario = ($azienda ? GiftCardSeller::contoIncasso($azienda) : null)?->ownerUser
                ?? ($azienda ? User::query()->where('company_id', $azienda->id)->where('is_active', true)->orderBy('id')->first() : null);

            if (! $destinatario || ! $destinatario->email) {
                return;
            }

            $gc->loadMissing('product');
            $destinatario->notify(new GiftCardSoldNotification($gc, $ordine, (string) ($compratore->name ?: $compratore->email)));
        } catch (Throwable $e) {
            Log::error('giftcard.seller_mail_failed', ['gift_card_order' => $gc->uuid, 'error' => $e->getMessage()]);
        }
    }

    private function fallisci(GiftCardOrder $gc, string $motivo, ?string $numeroFornitore): GiftCardOrder
    {
        $gc->forceFill([
            'status'                => GiftCardOrder::STATUS_FAILED,
            'last_error'            => mb_substr($motivo, 0, 500),
            'external_order_number' => $numeroFornitore ?? $gc->external_order_number,
        ])->save();

        return $this->rimborsa($gc, $motivo);
    }

    /**
     * Restituisce i KY al cliente, con la macchina degli annullamenti che lo
     * shop ha gia' (`OrderService::annulla`): stessi controlli, stesso
     * movimento di rimborso, stesso audit. Se non riesce (Knm senza capienza,
     * nessun super admin attivo) l'acquisto resta "failed" e il comando
     * pianificato riprova: i soldi del cliente non restano mai nel limbo
     * senza che qualcuno lo veda.
     */
    private function rimborsa(GiftCardOrder $gc, string $motivo): GiftCardOrder
    {
        $ordine = Order::query()->find($gc->order_id);

        if (! $ordine) {
            return $gc;
        }

        // Il rimborso lo "firma" un super admin, come per il cashback: il
        // venditore non ha dato il consenso al singolo addebito.
        $attore = User::query()->where('is_super_admin', true)->where('is_active', true)->orderBy('id')->first();

        if (! $attore) {
            Log::critical('giftcard.refund.no_actor', ['gift_card_order' => $gc->uuid]);
            $this->avvisaRimborso($gc, 'nessun super admin attivo può firmare il rimborso');

            return $gc;
        }

        try {
            $rimborsato = $this->orders->annulla($ordine, $attore, 'Gift card non consegnata: ' . $motivo);
        } catch (RuntimeException $e) {
            $gc->forceFill(['last_error' => mb_substr('RIMBORSO DA FARE: ' . $e->getMessage(), 0, 500)])->save();
            Log::critical('giftcard.refund.failed', ['gift_card_order' => $gc->uuid, 'error' => $e->getMessage()]);
            $this->avvisaRimborso($gc, $e->getMessage());

            return $gc;
        } catch (Throwable $e) {
            Log::critical('giftcard.refund.error', ['gift_card_order' => $gc->uuid, 'error' => $e->getMessage()]);
            $this->avvisaRimborso($gc, $e->getMessage());

            return $gc;
        }

        $gc->forceFill([
            'status'             => GiftCardOrder::STATUS_REFUNDED,
            'refunded_at'        => now(),
            'refund_transfer_id' => $rimborsato->refund_transfer_id,
        ])->save();

        $this->avvisaRimborsoEuro($gc);

        AuditLog::create([
            'actor_user_id'  => $attore->id,
            'event'          => 'giftcard.order_refunded',
            'auditable_type' => GiftCardOrder::class,
            'auditable_id'   => $gc->id,
            'context'        => ['order_id' => $gc->order_id, 'ky' => $gc->ky_charged_cents, 'motivo' => mb_substr($motivo, 0, 200)],
        ]);

        return $gc->refresh();
    }

    /** Un cliente ha pagato, la card non e' arrivata e il rimborso non e' riuscito: soldi suoi fermi. */
    private function avvisaRimborso(GiftCardOrder $gc, string $causa): void
    {
        $this->alerts->raise(
            'refund:' . $gc->uuid,
            'rimborso da fare a mano',
            [
                'Un cliente ha pagato ' . ky_format((int) $gc->ky_charged_cents) . ' KY una gift card che non è stata consegnata, e il rimborso automatico non è riuscito.',
                'Acquisto: ' . $gc->uuid . ' (ordine shop n. ' . $gc->order_id . ').',
                'Causa: ' . mb_substr($causa, 0, 300),
                'Il sistema riprova da solo ogni cinque minuti; se resta fermo, rimborsa dai Movimenti.',
            ],
        );
    }

    /**
     * I KY tornano da soli, gli euro NO: sono passati da Stripe sul conto di
     * Knm e nessuno qui dentro li restituisce da solo. Se la card non e' stata
     * emessa ma la quota in euro risulta incassata, serve un rimborso a mano.
     */
    private function avvisaRimborsoEuro(GiftCardOrder $gc, bool $arrivatiDopo = false): void
    {
        if ((int) $gc->eur_charged_cents <= 0) {
            return;
        }

        $incassata = MarketplaceOrderPayment::query()
            ->where('order_id', $gc->order_id)
            ->where('status', MarketplaceOrderPayment::STATUS_PAID)
            ->exists();

        if (! $incassata) {
            return;
        }

        $this->alerts->raise(
            'refund_eur:'.$gc->uuid,
            'rimborso in euro da fare a mano',
            [
                'La gift card non è stata emessa ma il cliente ha pagato '.number_format((int) $gc->eur_charged_cents / 100, 2, ',', '.').' € con la carta'
                    .($arrivatiDopo ? ' (il pagamento è arrivato dopo la chiusura dell\'ordine)' : '').'.',
                'Acquisto: '.$gc->uuid.' (ordine shop n. '.$gc->order_id.').',
                'I KY sono già tornati al cliente; gli euro vanno rimborsati dalla dashboard Stripe del conto di Knm srl.',
            ],
        );
    }

    /** Avviso a chi deve ricaricare: senza euro presso il fornitore non si vende niente. */
    private function avvisaSaldoBasso(GiftCardProduct $product, int $disponibile, int $serve): void
    {
        $this->alerts->raise(
            'balance_low:' . $product->provider->key,
            'euro in esaurimento presso il fornitore',
            [
                'Un cliente ha provato a comprare una card da ' . Money::toDecimalString($serve) . ' euro ma presso ' . $product->provider->name . ' restano ' . Money::toDecimalString($disponibile) . ' euro.',
                'Finché non ricarichi il saldo, quella card risulta "non disponibile" ai clienti.',
            ],
            180,
        );
    }

    // ── Controlli prima di muovere i KY ──────────────────────────────────

    /**
     * Cosa si compra e a che prezzo, senza muovere niente. Lo usa anche la
     * cassa per mostrare il totale: cosi' la cifra che il cliente vede e
     * quella che viene addebitata nascono dallo stesso calcolo.
     *
     * Card a taglio fisso: importo e prezzo sono quelli della card, e un
     * importo passato dal cliente viene ignorato. Card a importo variabile:
     * l'importo e' obbligatorio, dentro i limiti del fornitore e a multipli del
     * passo configurato; il prezzo e' l'importo per il rapporto KY/EUR.
     *
     * @return array{product: GiftCardProduct, amount: int, ky: int}
     *
     * @throws RuntimeException con un messaggio gia' pronto per il cliente
     */
    public function quote(Listing $listing, ?int $amountCents = null): array
    {
        $product = $this->prodottoVendibile($listing);

        if (! $product->value_is_variable) {
            return [
                'product' => $product,
                'amount'  => (int) $product->face_value_cents,
                'ky'      => (int) $product->ky_price_cents,
            ];
        }

        $min  = GiftCardPricing::effectiveMinCents((int) $product->variable_min_cents);
        $max  = (int) $product->variable_max_cents;
        $step = max(1, (int) config('giftcards.variable_step_cents', 100));

        if ($amountCents === null || $amountCents <= 0) {
            throw new RuntimeException('Scegli l\'importo della card.');
        }

        if ($amountCents < $min || $amountCents > $max) {
            throw new RuntimeException(
                'L\'importo deve essere fra ' . Money::toDecimalString($min) . ' e ' . Money::toDecimalString($max) . ' euro.'
            );
        }

        if ($amountCents % $step !== 0) {
            throw new RuntimeException(
                $step % 100 === 0
                    ? 'L\'importo deve essere in euro interi.'
                    : 'L\'importo non è valido: usa multipli di ' . Money::toDecimalString($step) . ' euro.'
            );
        }

        $ky = GiftCardPricing::kyPriceCents($amountCents);

        if ($ky <= 0) {
            throw new RuntimeException('Questa card non è al momento disponibile.');
        }

        return ['product' => $product, 'amount' => $amountCents, 'ky' => $ky];
    }

    private function prodottoVendibile(Listing $listing): GiftCardProduct
    {
        $nonDisponibile = 'Questa card non è al momento disponibile.';

        if (! $listing->isGiftCard()) {
            throw new RuntimeException($nonDisponibile);
        }

        $product = GiftCardProduct::query()->with('provider')->where('uuid', $listing->external_ref)->first();

        if (! $product || ! $product->isPublished() || ! $product->provider?->is_active) {
            throw new RuntimeException($nonDisponibile);
        }

        if ($product->value_is_variable) {
            // Intervallo del fornitore senza senso: non si vende.
            if ((int) $product->variable_min_cents <= 0 || (int) $product->variable_max_cents < (int) $product->variable_min_cents) {
                throw new RuntimeException($nonDisponibile);
            }

            return $product;
        }

        if ((int) $product->face_value_cents <= 0) {
            throw new RuntimeException($nonDisponibile);
        }

        // La scheda deve valere ESATTAMENTE il prezzo della card: se un'offerta
        // o una modifica a mano l'ha abbassata, la card si venderebbe sotto
        // costo. Meglio non venderla che venderla male. (Le card a importo
        // variabile non hanno un prezzo sulla scheda: lo decide l'importo.)
        if ((int) $listing->effective_price_ky !== (int) $product->ky_price_cents) {
            Log::warning('giftcard.price_mismatch', [
                'listing_id' => $listing->id,
                'listino'    => (int) $listing->effective_price_ky,
                'atteso'     => (int) $product->ky_price_cents,
            ]);

            throw new RuntimeException($nonDisponibile);
        }

        return $product;
    }

    private function assertFornitoreRaggiungibile(GiftCardDriver $driver, GiftCardProduct $product, int $amount): void
    {
        $nonDisponibile = 'Questa card non è al momento disponibile: riprova più tardi.';

        try {
            if (! $driver->isConfigured() || $driver->environment() !== $product->provider->environment) {
                Log::critical('giftcard.provider.misconfigured', ['provider' => $product->provider->key]);

                throw new RuntimeException($nonDisponibile);
            }

            // Se il fornitore non ha piu' euro per comprare, si dice "non
            // disponibile" PRIMA di addebitare il cliente: niente KY mossi e
            // restituiti per niente. E' un controllo di cortesia, non di
            // sicurezza: la difesa vera e' il rimborso.
            // A importo variabile il costo non e' noto prima: si controlla
            // contro l'importo intero, che e' il caso peggiore.
            $costo = $product->value_is_variable
                ? $amount
                : (int) ($product->cost_cents ?? $product->face_value_cents);

            // Il saldo si legge dal vivo SOLO se quello memorizzato (controllo
            // programmato ogni poche ore, aggiornato a ogni card consegnata) non
            // basta o e' vecchio: cosi' non si chiama il fornitore a ogni
            // acquisto. Se il saldo reale fosse comunque piu' basso, il rifiuto
            // del fornitore porta al rimborso, come sempre.
            $memorizzato = $product->provider->freshBalanceCents();

            if ($memorizzato !== null && $memorizzato >= $costo) {
                $disponibile = $memorizzato;
            } else {
                $bilancio    = $driver->balance();
                $disponibile = $bilancio->euroAvailableCents;
                $product->provider->rememberBalance($bilancio);
            }

            if ($disponibile < $costo) {
                Log::critical('giftcard.provider.balance_low', ['provider' => $product->provider->key]);
                $this->avvisaSaldoBasso($product, $disponibile, $costo);

                throw new RuntimeException($nonDisponibile);
            }

            // Giacenza: se il fornitore dice che non ce ne sono, meglio dirlo
            // prima di addebitare (altrimenti l'ordine diventa una
            // prenotazione che il cliente non si aspetta). E' una STIMA: se
            // non risponde o non la sa, si vende lo stesso.
            try {
                $giacenza = $driver->availability($product->external_code, $amount);
            } catch (GiftCardDriverException) {
                $giacenza = null;
            }

            if ($giacenza !== null && $giacenza <= 0) {
                Log::warning('giftcard.provider.out_of_stock', ['provider' => $product->provider->key, 'product' => $product->external_code]);

                throw new RuntimeException($nonDisponibile);
            }
        } catch (GiftCardDriverException $e) {
            Log::error('giftcard.provider.precheck_failed', ['provider' => $product->provider->key, 'kind' => $e->kind]);

            throw new RuntimeException($nonDisponibile);
        }
    }

    private function chiave(?string $requestKey): string
    {
        $token = ($requestKey !== null && Str::isUuid($requestKey)) ? strtolower($requestKey) : (string) Str::uuid();

        return 'kmgc-' . $token;
    }

    private function dellUtente(GiftCardOrder $gc, User $user): GiftCardOrder
    {
        $proprietario = (int) Order::query()->whereKey($gc->order_id)->value('buyer_user_id');

        if ($proprietario !== (int) $user->id) {
            throw new RuntimeException('Operazione non valida: ricarica la pagina e riprova.');
        }

        return $gc;
    }
}

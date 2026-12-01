<?php

namespace App\Services\GiftCards;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use InvalidArgumentException;

/**
 * Driver per le API B2B di Shoppy Code (documentazione "API B2B", 03/11/2026).
 *
 * Quello che il fornitore garantisce e che qui si sfrutta:
 *  - tutti gli importi sono stringhe a due decimali, valuta sempre EUR;
 *  - POST /orders con la stessa X-Idempotency-Key restituisce l'ordine gia'
 *    creato, senza un secondo addebito: e' cio' che rende sicuro riprovare dopo
 *    un timeout;
 *  - 429, 409 e 5xx si riprovano con attese progressive.
 *
 * Quello che il fornitore NON fa e che qui si presidia:
 *  - la disponibilita' e' solo una stima;
 *  - un ordine completato non si annulla (solo le prenotazioni);
 *  - un ordine alla volta per account: il 409 non e' un errore, e' "riprova".
 *
 * Mai nei log, mai nei messaggi d'errore: chiave, segreto, codice voucher.
 */
class ShoppyDriver implements GiftCardDriver
{
    /** @param array<string, mixed> $config  config('giftcards.providers.shoppy') */
    public function __construct(private readonly array $config)
    {
    }

    public function key(): string
    {
        return 'shoppy';
    }

    public function label(): string
    {
        return (string) ($this->config['label'] ?? 'Shoppy Code');
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->apiKey() !== '' && $this->apiSecret() !== '';
    }

    public function environment(): string
    {
        if (! $this->isConfigured()) {
            throw GiftCardDriverException::config('Shoppy non è configurato: mancano indirizzo o chiavi nel .env (SHOPPY_BASE_URL, SHOPPY_API_KEY, SHOPPY_API_SECRET).');
        }

        $chiaveDiProva  = str_starts_with($this->apiKey(), 'sk_sandbox_');
        $indirizzoProva = str_contains($this->baseUrl(), 'b2b-api-sandbox');

        if ($chiaveDiProva !== $indirizzoProva) {
            // Il caso pericoloso: chiavi vere su indirizzo di prova non
            // comprano niente, ma chiavi di prova su indirizzo vero o il
            // contrario fanno credere di provare mentre si compra (o
            // viceversa). Si rifiuta di partire.
            throw GiftCardDriverException::config('Le chiavi di Shoppy e l\'indirizzo non appartengono allo stesso ambiente (prova/produzione): controlla il .env.');
        }

        return $chiaveDiProva ? 'sandbox' : 'live';
    }

    public function balance(): ProviderBalance
    {
        [, $d] = $this->send('GET', '/balance');

        try {
            return new ProviderBalance(
                euroAvailableCents:   Money::scaled($d['euro_balance']['available'] ?? null, 2, true),
                euroReservedCents:    Money::scaled($d['euro_balance']['reserved'] ?? '0.00', 2, true),
                euroAccountingCents:  Money::scaled($d['euro_balance']['accounting'] ?? null, 2, true),
                rewardAvailableCents: Money::scaled($d['reward_balance']['available'] ?? '0.00', 2, true),
                rewardReservedCents:  Money::scaled($d['reward_balance']['reserved'] ?? '0.00', 2, true),
                rewardAccountingCents: Money::scaled($d['reward_balance']['accounting'] ?? '0.00', 2, true),
                company: isset($d['company']) ? (string) $d['company'] : null,
                plan:    isset($d['membership_plan']) ? (string) $d['membership_plan'] : null,
            );
        } catch (InvalidArgumentException $e) {
            throw GiftCardDriverException::badResponse('Shoppy: il saldo ricevuto non è leggibile (' . $e->getMessage() . ').');
        }
    }

    public function catalog(): array
    {
        [, $d] = $this->send('GET', '/catalog');

        if (! isset($d['products']) || ! is_array($d['products'])) {
            throw GiftCardDriverException::badResponse('Shoppy: il catalogo ricevuto non ha l\'elenco dei prodotti.');
        }

        $prodotti = [];

        foreach ($d['products'] as $voce) {
            if (! is_array($voce)) {
                continue;
            }

            try {
                $prodotti[] = $this->parseProduct($voce);
            } catch (InvalidArgumentException $e) {
                // Un prodotto malformato non deve far perdere tutti gli altri.
                Log::warning('Shoppy: prodotto del catalogo scartato', [
                    'product_code' => $voce['product_code'] ?? null,
                    'motivo'       => $e->getMessage(),
                ]);
            }
        }

        return $prodotti;
    }

    public function availability(string $productCode, int $valueCents): ?int
    {
        [, $d] = $this->send(
            'GET',
            '/catalog/' . rawurlencode($productCode) . '/availability',
            ['value' => Money::toDecimalString($valueCents)],
        );

        return isset($d['estimated_available']) && is_numeric($d['estimated_available'])
            ? (int) $d['estimated_available']
            : null;
    }

    public function placeOrder(string $productCode, int $amountCents, string $idempotencyKey, int $useRewardsCents = 0): ProviderOrder
    {
        if ($idempotencyKey === '') {
            throw new InvalidArgumentException('La chiave di idempotenza è obbligatoria: senza, un nuovo tentativo potrebbe comprare due volte.');
        }

        [, $d] = $this->send('POST', '/orders', json: [
            'product_code' => $productCode,
            'amount'       => Money::toDecimalString($amountCents),
            // Di norma 0: l'ordine si paga coi soli euro. Si usano i premi
            // solo se l'admin lo ha acceso (giftcards.use_rewards).
            'use_rewards'  => Money::toDecimalString(max(0, $useRewardsCents)),
        ], idempotencyKey: $idempotencyKey);

        return $this->parseOrder($d);
    }

    public function transactions(string $from, string $to): array
    {
        $gruppi = [];

        // Le pagine si leggono tutte, con un tetto di sicurezza.
        for ($pagina = 1; $pagina <= 50; $pagina++) {
            [, $d] = $this->send('GET', '/transactions', ['page' => $pagina, 'per_page' => 100, 'from' => $from, 'to' => $to]);

            if (! isset($d['transactions']) || ! is_array($d['transactions'])) {
                throw GiftCardDriverException::badResponse('Shoppy: l\'elenco delle transazioni non è leggibile.');
            }

            foreach ($d['transactions'] as $t) {
                try {
                    $gruppi[] = new ProviderTransactionGroup(
                        groupNumber:           trim((string) ($t['order_group_number'] ?? '')),
                        status:                strtolower(trim((string) ($t['status'] ?? ''))),
                        totalItems:            (int) ($t['total_items'] ?? 0),
                        totalFaceCents:        Money::scaled($t['total_face_value'] ?? '0.00'),
                        totalClientPriceCents: Money::scaled($t['total_client_price'] ?? '0.00'),
                        rewardUsedCents:       Money::scaled($t['total_reward_used'] ?? '0.00'),
                        rewardEarnedCents:     Money::scaled($t['total_reward_earned'] ?? '0.00'),
                        createdAt:             $this->str($t['created_at'] ?? null),
                    );
                } catch (InvalidArgumentException $e) {
                    throw GiftCardDriverException::badResponse('Shoppy: importi di una transazione non leggibili (' . $e->getMessage() . ').');
                }
            }

            if ($pagina >= (int) ($d['total_pages'] ?? 1)) {
                break;
            }
        }

        return $gruppi;
    }

    public function getOrder(string $orderNumber): ProviderOrder
    {
        [, $d] = $this->send('GET', '/orders/' . rawurlencode($orderNumber));

        return $this->parseOrder($d);
    }

    public function cancelReservation(string $orderNumber): void
    {
        // La chiave e' derivata dal numero d'ordine e distinta da quelle degli
        // acquisti: la guida dice che servono "header di identificazione" su
        // POST/DELETE /orders, e una chiave fissa per questo ordine rende
        // innocuo anche un secondo tentativo.
        $this->send('DELETE', '/orders/' . rawurlencode($orderNumber), idempotencyKey: 'cancel-' . $orderNumber);
    }

    // ── Rete ─────────────────────────────────────────────────────────────

    /**
     * @param  array<string, string>      $query
     * @param  array<string, mixed>|null  $json
     * @return array{0: int, 1: array<string, mixed>}  [stato HTTP, corpo]
     *
     * @throws GiftCardDriverException
     */
    private function send(string $method, string $path, array $query = [], ?array $json = null, ?string $idempotencyKey = null): array
    {
        if (! $this->isConfigured()) {
            throw GiftCardDriverException::config('Shoppy non è configurato: mancano indirizzo o chiavi nel .env.');
        }

        $tentativi = max(1, (int) ($this->config['max_attempts'] ?? 3));
        $attese    = array_values((array) ($this->config['backoff_ms'] ?? [400, 1500]));

        for ($n = 1; $n <= $tentativi; $n++) {
            $ultimo = $n === $tentativi;

            try {
                $risposta = $this->call($method, $path, $query, $json, $idempotencyKey);
            } catch (ConnectionException $e) {
                // Il messaggio di cURL dice PERCHE' (certificato SSL, DNS, timeout):
                // senza, in locale non si capisce cosa sistemare. Le chiavi
                // viaggiano negli header e non ci sono, ma si tolgono comunque.
                $errore = GiftCardDriverException::network(
                    'Shoppy non risponde (timeout o rete caduta): ' . $this->ripulisci($e->getMessage())
                );

                if ($ultimo) {
                    throw $errore;
                }

                $this->attendi($attese, $n);
                continue;
            }

            if ($risposta->successful()) {
                $corpo = $risposta->json();

                if (! is_array($corpo)) {
                    throw GiftCardDriverException::badResponse('Shoppy ha risposto ' . $risposta->status() . ' con un corpo illeggibile.', $risposta->status());
                }

                if (($corpo['success'] ?? true) === false) {
                    throw GiftCardDriverException::fromHttp(400, $corpo, $this->label());
                }

                return [$risposta->status(), $corpo];
            }

            $corpo   = $risposta->json();
            $errore  = GiftCardDriverException::fromHttp($risposta->status(), is_array($corpo) ? $corpo : [], $this->label());

            if ($errore->retryable && ! $ultimo) {
                $this->attendi($attese, $n);
                continue;
            }

            throw $errore;
        }

        // Irraggiungibile (l'ultimo giro o lancia o ritorna), ma PHP vuole un return.
        throw GiftCardDriverException::network('Shoppy non risponde.');
    }

    /**
     * @param array<string, string>     $query
     * @param array<string, mixed>|null $json
     */
    private function call(string $method, string $path, array $query, ?array $json, ?string $idempotencyKey): Response
    {
        $richiesta = $this->http();

        if ($idempotencyKey !== null) {
            $richiesta = $richiesta->withHeaders(['X-Idempotency-Key' => $idempotencyKey]);
        }

        return match ($method) {
            'GET'    => $richiesta->get($path, $query),
            'POST'   => $richiesta->asJson()->post($path, $json ?? []),
            'DELETE' => $richiesta->delete($path),
            default  => throw new InvalidArgumentException('Metodo HTTP non previsto: ' . $method),
        };
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->withHeaders([
                'X-API-Key'    => $this->apiKey(),
                'X-API-Secret' => $this->apiSecret(),
            ])
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout((int) ($this->config['timeout'] ?? 25));
    }

    /** @param list<int> $attese */
    private function attendi(array $attese, int $tentativoFatto): void
    {
        $ms = $attese[$tentativoFatto - 1] ?? (end($attese) ?: 0);

        if ($ms > 0) {
            Sleep::for((int) $ms)->milliseconds();
        }
    }

    private function baseUrl(): string
    {
        return rtrim(trim((string) ($this->config['base_url'] ?? '')), '/');
    }

    private function apiKey(): string
    {
        return trim((string) ($this->config['api_key'] ?? ''));
    }

    private function apiSecret(): string
    {
        return trim((string) ($this->config['api_secret'] ?? ''));
    }

    // ── Lettura delle risposte ───────────────────────────────────────────

    /**
     * @param  array<string, mixed> $d
     * @throws InvalidArgumentException  se la voce non e' utilizzabile
     */
    private function parseProduct(array $d): ProviderProduct
    {
        $codice = isset($d['product_code']) ? trim((string) $d['product_code']) : '';

        if ($codice === '') {
            throw new InvalidArgumentException('manca product_code');
        }

        // Le lingue si ricavano dai nomi dei campi (product_name_it,
        // product_name_fr, ...): country_language dice dove e' venduto, non
        // quali testi esistono davvero.
        $testi = [];

        foreach (array_keys($d) as $chiave) {
            if (preg_match('/^product_name_([a-z]{2})$/', (string) $chiave, $m)) {
                $lang = $m[1];
                $testi[$lang] = [
                    'name'        => $this->str($d["product_name_{$lang}"] ?? null),
                    'description' => $this->str($d["description_{$lang}"] ?? null),
                    'terms'       => $this->str($d["terms_of_use_{$lang}"] ?? null),
                    'image'       => $this->str($d["image_url_{$lang}"] ?? null),
                ];
            }
        }

        if ($testi === [] || empty(array_filter(array_column($testi, 'name')))) {
            throw new InvalidArgumentException('nessun nome in nessuna lingua');
        }

        $variabile = ($d['value_is_variable'] ?? false) === true;

        $face = Money::scaledOrNull($d['face_value'] ?? null);
        $costo = Money::scaledOrNull($d['client_price'] ?? null);
        $min  = Money::scaledOrNull($d['variable_min'] ?? null);
        $max  = Money::scaledOrNull($d['variable_max'] ?? null);

        if ($variabile) {
            if ($min === null || $max === null || $min <= 0 || $max < $min) {
                throw new InvalidArgumentException('prodotto variabile senza un intervallo valido');
            }
        } elseif ($face === null || $face <= 0 || $costo === null) {
            throw new InvalidArgumentException('prodotto a taglio fisso senza valore o prezzo');
        }

        return new ProviderProduct(
            code:             $codice,
            texts:            $testi,
            countryLanguage:  $this->str($d['country_language'] ?? null),
            isVariable:       $variabile,
            faceCents:        $variabile ? null : $face,
            costCents:        $variabile ? null : $costo,
            variableMinCents: $variabile ? $min : null,
            variableMaxCents: $variabile ? $max : null,
            marginType:       ($m = $this->str($d['margin_type'] ?? null)) !== null ? strtolower($m) : null,
            rewardBp:         Money::scaledOrNull($d['reward_percent'] ?? null),
            discountBp:       Money::scaledOrNull($d['discount_percent'] ?? null),
            vatType:          ($v = $this->str($d['vat_type'] ?? null)) !== null ? strtoupper($v) : null,
            vatRateBp:        Money::scaledOrNull($d['vat_rate'] ?? null) ?? 0,
            barcodeType:      $this->str($d['barcode_type'] ?? null),
            raw:              $d,
        );
    }

    /**
     * @param  array<string, mixed> $d
     * @throws GiftCardDriverException
     */
    private function parseOrder(array $d): ProviderOrder
    {
        $numero = isset($d['order_number']) ? trim((string) $d['order_number']) : '';
        $stato  = isset($d['status']) ? strtolower(trim((string) $d['status'])) : '';

        if ($numero === '' || $stato === '') {
            // L'ordine puo' esistere comunque: e' un caso ambiguo, non un rifiuto.
            throw GiftCardDriverException::badResponse('Shoppy: la risposta non riporta numero o stato dell\'ordine.');
        }

        $scadenza = $this->str($d['expiry_date'] ?? null);

        try {
            return new ProviderOrder(
                orderNumber:       $numero,
                status:            $stato,
                productCode:       (string) ($d['product_code'] ?? ''),
                faceCents:         Money::scaledOrNull($d['face_value'] ?? null),
                costCents:         Money::scaledOrNull($d['client_price'] ?? null),
                voucherCode:       $this->str($d['voucher_code'] ?? null),
                voucherPin:        $this->str($d['voucher_pin'] ?? null),
                voucherUrl:        $this->str($d['voucher_url'] ?? null),
                expiresOn:         ($scadenza !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $scadenza)) ? $scadenza : null,
                rewardEarnedCents: Money::scaledOrNull($d['reward_earned'] ?? null),
                note:              $this->str($d['note'] ?? null),
                rewardUsedCents:   Money::scaledOrNull($d['reward_used'] ?? null),
                marginType:        ($m = $this->str($d['margin_type'] ?? null)) !== null ? strtolower($m) : null,
                vatType:           ($v = $this->str($d['vat_type'] ?? null)) !== null ? strtoupper($v) : null,
                vatRateBp:         Money::scaledOrNull($d['vat_rate'] ?? null),
            );
        } catch (InvalidArgumentException $e) {
            throw GiftCardDriverException::badResponse('Shoppy: importi dell\'ordine non leggibili (' . $e->getMessage() . ').');
        }
    }

    private function str(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }

        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    private function ripulisci(string $messaggio): string
    {
        $messaggio = strtok($messaggio, "\n") ?: $messaggio;

        foreach ([(string) ($this->config['api_key'] ?? ''), (string) ($this->config['api_secret'] ?? '')] as $segreto) {
            if ($segreto !== '') {
                $messaggio = str_replace($segreto, '***', $messaggio);
            }
        }

        return mb_substr($messaggio, 0, 300);
    }
}

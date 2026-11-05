<?php

namespace App\Services\GiftCards;

use RuntimeException;

/**
 * Un errore parlando con un fornitore di gift card.
 *
 * Porta con se' le due cose che servono a chi decide cosa fare dopo:
 *
 *  - `retryable`: ripetere la STESSA richiesta ha senso (429, 409, 5xx, rete);
 *  - `ambiguous`: non sappiamo se il fornitore ha eseguito l'ordine. Succede
 *    quando una POST finisce in timeout o in errore 5xx dopo essere partita.
 *    E' il caso in cui NON si rimborsa il cliente: prima si richiede lo stato
 *    dell'ordine con la stessa chiave di idempotenza.
 *
 * Il messaggio non contiene mai chiavi, segreti o codici voucher.
 */
class GiftCardDriverException extends RuntimeException
{
    public const KIND_CONFIG       = 'config';        // driver non configurato o incoerente
    public const KIND_AUTH         = 'auth';          // 401: credenziali rifiutate
    public const KIND_INSUFFICIENT = 'insufficient';  // 402: saldo del fornitore insufficiente
    public const KIND_INVALID      = 'invalid';       // 400: richiesta sbagliata
    public const KIND_NOT_FOUND    = 'not_found';     // 404
    public const KIND_CONFLICT     = 'conflict';      // 409: altro ordine in corso
    public const KIND_RATE_LIMIT   = 'rate_limit';    // 429
    public const KIND_SERVER       = 'server';        // 5xx
    public const KIND_NETWORK      = 'network';       // timeout, DNS, connessione caduta
    public const KIND_RESPONSE     = 'response';      // risposta 2xx ma illeggibile

    /**
     * @param array<string, mixed> $context  dettagli non sensibili (es. required/available)
     */
    public function __construct(
        string $message,
        public readonly string $kind,
        public readonly ?int $httpStatus = null,
        public readonly ?string $providerError = null,
        public readonly bool $retryable = false,
        public readonly bool $ambiguous = false,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public static function config(string $message): self
    {
        return new self($message, self::KIND_CONFIG);
    }

    public static function network(string $message): self
    {
        return new self($message, self::KIND_NETWORK, retryable: true, ambiguous: true);
    }

    public static function badResponse(string $message, ?int $httpStatus = null): self
    {
        // Una risposta 2xx che non si capisce: l'ordine PUO' essere stato eseguito.
        return new self($message, self::KIND_RESPONSE, $httpStatus, ambiguous: true);
    }

    /**
     * @param array<string, mixed> $body  corpo JSON della risposta (se c'era)
     */
    public static function fromHttp(int $status, array $body, string $label): self
    {
        $codice = isset($body['error']) && is_string($body['error']) ? $body['error'] : null;
        $nota   = isset($body['note']) && is_string($body['note']) ? $body['note'] : null;

        $dettagli = array_filter([
            'required'  => $body['required'] ?? null,
            'available' => $body['available'] ?? null,
        ], fn ($v) => $v !== null);

        $messaggio = $label . ' ha risposto ' . $status
            . ($codice ? " ({$codice})" : '')
            . ($nota ? ': ' . $nota : '.');

        return match (true) {
            $status === 401 => new self($messaggio, self::KIND_AUTH, $status, $codice),
            $status === 402 => new self($messaggio, self::KIND_INSUFFICIENT, $status, $codice, context: $dettagli),
            $status === 404 => new self($messaggio, self::KIND_NOT_FOUND, $status, $codice),
            $status === 409 => new self($messaggio, self::KIND_CONFLICT, $status, $codice, retryable: true),
            $status === 429 => new self($messaggio, self::KIND_RATE_LIMIT, $status, $codice, retryable: true),
            $status >= 500  => new self($messaggio, self::KIND_SERVER, $status, $codice, retryable: true, ambiguous: true),
            default         => new self($messaggio, self::KIND_INVALID, $status, $codice, context: $dettagli),
        };
    }
}

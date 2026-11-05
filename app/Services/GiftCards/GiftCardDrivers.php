<?php

namespace App\Services\GiftCards;

/**
 * Il registro dei driver: dato l'identificativo di un fornitore ("shoppy")
 * restituisce il driver configurato in config/giftcards.php.
 *
 * Nei test si sostituisce con `app()->instance(GiftCardDrivers::class, ...)`
 * oppure con extend(), cosi' nessun test tocca la rete.
 */
class GiftCardDrivers
{
    /** @var array<string, GiftCardDriver> */
    private array $istanze = [];

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys((array) config('giftcards.providers', []));
    }

    /** @throws GiftCardDriverException se il fornitore non e' in config */
    public function driver(string $key): GiftCardDriver
    {
        if (isset($this->istanze[$key])) {
            return $this->istanze[$key];
        }

        $config = config("giftcards.providers.{$key}");

        if (! is_array($config) || empty($config['driver'])) {
            throw GiftCardDriverException::config("Fornitore di gift card sconosciuto: \"{$key}\".");
        }

        $classe = $config['driver'];

        return $this->istanze[$key] = new $classe($config);
    }

    /** Registra (o sostituisce) un driver gia' costruito. Pensato per i test. */
    public function extend(string $key, GiftCardDriver $driver): static
    {
        $this->istanze[$key] = $driver;

        return $this;
    }
}

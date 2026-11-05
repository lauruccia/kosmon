<?php

namespace App\Services\GiftCards;

/**
 * Un prodotto del catalogo di un fornitore, normalizzato: importi in centesimi,
 * percentuali in punti base (3,50% = 350), testi per lingua. Il resto del
 * codice non vede mai il formato originale del fornitore.
 */
final class ProviderProduct
{
    /**
     * @param array<string, array{name: ?string, description: ?string, terms: ?string, image: ?string}> $texts
     *        chiave = codice lingua a due lettere ("it", "en", ...)
     * @param array<string, mixed> $raw  la voce originale del fornitore
     */
    public function __construct(
        public readonly string $code,
        public readonly array $texts,
        public readonly ?string $countryLanguage,
        public readonly bool $isVariable,
        public readonly ?int $faceCents,
        public readonly ?int $costCents,
        public readonly ?int $variableMinCents,
        public readonly ?int $variableMaxCents,
        public readonly ?string $marginType,
        public readonly ?int $rewardBp,
        public readonly ?int $discountBp,
        public readonly ?string $vatType,
        public readonly int $vatRateBp,
        public readonly ?string $barcodeType,
        public readonly array $raw = [],
    ) {
    }

    /** Il nome nella lingua chiesta, con ricaduta sull'italiano e poi sulla prima disponibile. */
    public function name(string $lang = 'it'): string
    {
        foreach ([$lang, 'it'] as $l) {
            if (! empty($this->texts[$l]['name'])) {
                return (string) $this->texts[$l]['name'];
            }
        }

        foreach ($this->texts as $t) {
            if (! empty($t['name'])) {
                return (string) $t['name'];
            }
        }

        return $this->code;
    }
}

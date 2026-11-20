<?php

namespace Tests\Support;

use App\Services\GiftCards\GiftCardDriver;
use App\Services\GiftCards\ProviderBalance;
use App\Services\GiftCards\ProviderOrder;
use App\Services\GiftCards\ProviderProduct;
use LogicException;

/**
 * Un fornitore finto per i test che non devono toccare la rete: il catalogo e'
 * un array che il test riempie e svuota a piacere.
 */
class FakeGiftCardDriver implements GiftCardDriver
{
    /** @var list<ProviderProduct> */
    public array $products = [];

    public string $env = 'sandbox';

    public bool $configured = true;

    /** Euro disponibili presso il fornitore, in centesimi. */
    public int $balanceCents = 100000;

    /** @var list<array{code: string, amount: int, key: string}> gli acquisti richiesti, in ordine */
    public array $calls = [];

    /** Cosa fa placeOrder: riceve (code, amount, key) e restituisce un ProviderOrder o lancia. */
    public ?\Closure $onPlaceOrder = null;

    public ?\Closure $onGetOrder = null;

    /** Giacenza stimata che risponde availability() (null = sconosciuta). */
    public ?int $stock = 10;

    /** Premi disponibili presso il fornitore, in centesimi. */
    public int $rewardCents = 0;

    /** @var list<\App\Services\GiftCards\ProviderTransactionGroup> */
    public array $groups = [];

    /** @var list<int> i premi chiesti a ogni acquisto */
    public array $rewardsAsked = [];

    public function __construct(private readonly string $chiave = 'shoppy')
    {
    }

    public function key(): string
    {
        return $this->chiave;
    }

    public function label(): string
    {
        return 'Fornitore finto';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function environment(): string
    {
        return $this->env;
    }

    /** Quante volte e' stato chiesto il saldo al fornitore. */
    public int $balanceCalls = 0;

    public function balance(): ProviderBalance
    {
        $this->balanceCalls++;

        return new ProviderBalance($this->balanceCents, 0, $this->balanceCents, $this->rewardCents);
    }

    public function catalog(): array
    {
        return $this->products;
    }

    public function availability(string $productCode, int $valueCents): ?int
    {
        return $this->stock;
    }

    public function placeOrder(string $productCode, int $amountCents, string $idempotencyKey, int $useRewardsCents = 0): ProviderOrder
    {
        $this->rewardsAsked[] = $useRewardsCents;
        $this->calls[] = ['code' => $productCode, 'amount' => $amountCents, 'key' => $idempotencyKey];

        return $this->onPlaceOrder
            ? ($this->onPlaceOrder)($productCode, $amountCents, $idempotencyKey)
            : self::completed($productCode, $amountCents);
    }

    public function transactions(string $from, string $to): array
    {
        return $this->groups;
    }

    public function getOrder(string $orderNumber): ProviderOrder
    {
        if (! $this->onGetOrder) {
            throw new LogicException('getOrder non previsto in questo test.');
        }

        return ($this->onGetOrder)($orderNumber);
    }

    /** Un ordine completato, con voucher. */
    public static function completed(string $code, int $amount, string $voucher = 'ABCD-EFGH-1234', ?int $cost = null): ProviderOrder
    {
        return new ProviderOrder('ORD-1', ProviderOrder::STATUS_COMPLETED, $code, $amount, $cost ?? $amount, $voucher, '9876', 'https://tool.example/v/1', '2027-12-31', null, null);
    }

    public static function reserved(string $code, int $amount): ProviderOrder
    {
        return new ProviderOrder('ORD-2', ProviderOrder::STATUS_RESERVED, $code, $amount, $amount, null, null, null, null, null, null);
    }

    public function cancelReservation(string $orderNumber): void
    {
        throw new LogicException('Non usato in questi test.');
    }

    /** Un prodotto a taglio fisso, con testi in italiano (e inglese se richiesto). */
    public static function fixed(string $code, int $faceCents, ?int $costCents = null, ?string $imageUrl = null): ProviderProduct
    {
        return new ProviderProduct(
            code: $code,
            texts: [
                'it' => ['name' => "Card {$code}", 'description' => "Descrizione {$code}", 'terms' => 'Valida 12 mesi.', 'image' => $imageUrl],
            ],
            countryLanguage: 'IT_IT',
            isVariable: false,
            faceCents: $faceCents,
            costCents: $costCents ?? $faceCents,
            variableMinCents: null,
            variableMaxCents: null,
            marginType: 'reward',
            rewardBp: 300,
            discountBp: null,
            vatType: 'MPV',
            vatRateBp: 0,
            barcodeType: null,
            raw: ['product_code' => $code],
        );
    }

    public static function variable(string $code, int $minCents, int $maxCents): ProviderProduct
    {
        return new ProviderProduct(
            code: $code,
            texts: ['it' => ['name' => "Card {$code}", 'description' => null, 'terms' => null, 'image' => null]],
            countryLanguage: 'EU_IT',
            isVariable: true,
            faceCents: null,
            costCents: null,
            variableMinCents: $minCents,
            variableMaxCents: $maxCents,
            marginType: 'reward',
            rewardBp: 400,
            discountBp: null,
            vatType: 'SPV',
            vatRateBp: 2200,
            barcodeType: null,
            raw: ['product_code' => $code],
        );
    }
}

<?php

namespace App\Services\GiftCards;

/**
 * Un ordine presso un fornitore, normalizzato.
 *
 * Contiene il codice del voucher: per questo ha un __debugInfo che lo nasconde
 * (var_dump, dd, log di eccezioni) e non offre nessun toArray() che lo includa.
 * Il codice esce da qui solo leggendo ->voucherCode di proposito.
 */
final class ProviderOrder
{
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_RESERVED  = 'reserved';
    public const STATUS_CANCELLED = 'cancelled';

    public function __construct(
        public readonly string $orderNumber,
        public readonly string $status,
        public readonly string $productCode,
        public readonly ?int $faceCents,
        public readonly ?int $costCents,
        public readonly ?string $voucherCode,
        public readonly ?string $voucherPin,
        public readonly ?string $voucherUrl,
        public readonly ?string $expiresOn,          // Y-m-d
        public readonly ?int $rewardEarnedCents,
        public readonly ?string $note,
        public readonly ?int $rewardUsedCents = null,
        public readonly ?string $marginType = null,
        public readonly ?string $vatType = null,
        public readonly ?int $vatRateBp = null,
    ) {
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isReserved(): bool
    {
        return $this->status === self::STATUS_RESERVED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Cio' che si puo' scrivere in un log: tutto tranne codice, PIN e link.
     *
     * @return array<string, mixed>
     */
    public function toLogArray(): array
    {
        return [
            'order_number' => $this->orderNumber,
            'status'       => $this->status,
            'product_code' => $this->productCode,
            'face_cents'   => $this->faceCents,
            'cost_cents'   => $this->costCents,
            'has_voucher'  => $this->voucherCode !== null,
            'expires_on'   => $this->expiresOn,
        ];
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return $this->toLogArray();
    }
}

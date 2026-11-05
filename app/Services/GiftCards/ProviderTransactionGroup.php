<?php

namespace App\Services\GiftCards;

/**
 * Un gruppo di transazione del fornitore (es. "ORD-000109"): i totali che il
 * fornitore dichiara di averci addebitato. Serve a riconciliare i conti.
 */
final class ProviderTransactionGroup
{
    public function __construct(
        public readonly string $groupNumber,
        public readonly string $status,
        public readonly int $totalItems,
        public readonly int $totalFaceCents,
        public readonly int $totalClientPriceCents,
        public readonly int $rewardUsedCents,
        public readonly int $rewardEarnedCents,
        public readonly ?string $createdAt,
    ) {
    }
}

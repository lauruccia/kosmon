<?php

namespace App\Services\GiftCards;

/** Il saldo che abbiamo presso un fornitore, in centesimi di euro. */
final class ProviderBalance
{
    public function __construct(
        public readonly int $euroAvailableCents,
        public readonly int $euroReservedCents,
        public readonly int $euroAccountingCents,
        public readonly int $rewardAvailableCents,
        public readonly ?string $company = null,
        public readonly ?string $plan = null,
        public readonly int $rewardReservedCents = 0,
        public readonly int $rewardAccountingCents = 0,
    ) {
    }
}

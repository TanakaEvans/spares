<?php

namespace App\Platform\Billing;

/** One message from the provider, in our own words. */
class PaymentEventData
{
    /** @param 'paid'|'failed'|'other' $type */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly ?string $businessId = null,
        public readonly float $amount = 0.0,
        public readonly ?string $providerRef = null,
    ) {}
}

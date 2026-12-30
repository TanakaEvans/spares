<?php

namespace App\Platform\Billing;

use App\Platform\Models\PaymentMethod;
use App\Platform\Models\PlatformInvoice;
use Illuminate\Http\Request;

/**
 * A card or debit-order provider. No provider is built in yet (decision D13);
 * adding one is one class that implements this, named in PLATFORM_PAYMENT_GATEWAY.
 */
interface PaymentGateway
{
    public function name(): string;

    /** Ask for the money. The answer arrives as an event. The key stops the same charge happening twice. */
    public function charge(PaymentMethod $method, PlatformInvoice $invoice, string $key): void;

    /** Read a message from the provider. Null when its signature is not genuine. */
    public function event(Request $request): ?PaymentEventData;
}

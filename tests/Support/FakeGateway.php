<?php

namespace Tests\Support;

use App\Platform\Billing\PaymentEventData;
use App\Platform\Billing\PaymentGateway;
use App\Platform\Models\PaymentMethod;
use App\Platform\Models\PlatformInvoice;
use Illuminate\Http\Request;

class FakeGateway implements PaymentGateway
{
    public static array $charges = [];

    public function name(): string
    {
        return 'fake';
    }

    public function charge(PaymentMethod $method, PlatformInvoice $invoice, string $key): void
    {
        self::$charges[] = $key;
    }

    public function event(Request $request): ?PaymentEventData
    {
        if (! hash_equals(hash_hmac('sha256', $request->getContent(), 'secret'), (string) $request->header('X-Signature'))) {
            return null;
        }

        return new PaymentEventData($request->json('id'), $request->json('type'), $request->json('business'), (float) $request->json('amount'), $request->json('ref'));
    }
}

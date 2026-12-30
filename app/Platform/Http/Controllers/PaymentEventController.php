<?php

namespace App\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Platform\Models\PaymentEvent;
use App\Platform\Models\PlatformPayment;
use App\Platform\Models\Subscription;
use App\Platform\Services\BillingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Messages from the payment provider: only genuine ones, each handled once. */
class PaymentEventController extends Controller
{
    public function __invoke(Request $request, BillingService $billing): Response
    {
        $gateway = $billing->gateway() ?? abort(404);
        $event = $gateway->event($request);
        if (! $event) {
            Log::warning('platform.payment_event_forged', ['ip' => $request->ip()]);
            abort(403);
        }

        DB::connection('central')->transaction(function () use ($event, $gateway, $billing) {
            // The unique index decides when the same message arrives twice at once.
            if (PaymentEvent::insertOrIgnore(['provider' => $gateway->name(), 'event_id' => $event->id, 'type' => $event->type, 'created_at' => now(), 'updated_at' => now()]) === 0) {
                return;
            }
            $known = $event->providerRef && PlatformPayment::where('provider_ref', $event->providerRef)->exists();
            if ($event->type === 'paid' && ! $known && Subscription::where('business_id', $event->businessId)->exists()) {
                $billing->pay($event->businessId, $event->amount, 'card', ['provider_ref' => $event->providerRef]);
            }
        });

        return response()->noContent();
    }
}

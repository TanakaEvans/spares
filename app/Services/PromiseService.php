<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\CustomerReceipt;
use App\Models\PaymentPromise;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A customer said when they will pay. Kept or broken is worked out from the money that came in. */
class PromiseService
{
    public function record(Customer $customer, float $amount, string $date, User $by, ?string $note = null): PaymentPromise
    {
        return DB::transaction(function () use ($customer, $amount, $date, $by, $note) {
            PaymentPromise::where('customer_id', $customer->id)->where('status', 'open')->update(['status' => 'replaced']);
            CustomerNote::create(['customer_id' => $customer->id, 'user_id' => $by->id, 'channel' => 'call', 'subject' => 'Promise to pay',
                'body' => 'Promised '.app(CurrencyService::class)->say($amount)." on {$date}.".($note ? " {$note}" : '')]);

            return PaymentPromise::create(['customer_id' => $customer->id, 'branch_id' => app(BranchContext::class)->current()->id, 'amount' => round($amount, 2), 'promised_for' => $date,
                'after_receipt_id' => (int) CustomerReceipt::where('customer_id', $customer->id)->max('id'), 'taken_by' => $by->id, 'note' => $note]);
        });
    }

    /** @return Collection<int, PaymentPromise> the ones that were broken now */
    public function refresh(?int $customerId = null): Collection
    {
        return PaymentPromise::with('customer:id,name')->where('status', 'open')->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->get()
            ->filter(function (PaymentPromise $p) {
                $paid = round((float) CustomerReceipt::where('customer_id', $p->customer_id)->where('id', '>', $p->after_receipt_id)->sum('amount'), 2);
                $status = match (true) {
                    $paid >= (float) $p->amount - 0.004 => 'kept',
                    $p->promised_for->gte(today()) => 'open',
                    default => $paid > 0 ? 'part_kept' : 'broken',
                };
                if ($status !== 'open') {
                    $p->update(['status' => $status]);
                }

                return $status === 'broken';
            })->values();
    }
}

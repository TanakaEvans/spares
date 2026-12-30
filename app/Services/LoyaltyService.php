<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\LoyaltyEntry;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Points for what a customer buys. Points are a promise of the shop, not money: they are never in the books. */
class LoyaltyService
{
    public function __construct(private readonly SettingsService $settings, private readonly FeatureService $features) {}

    /** Called by the posting of a sale. Whole points only; money kept for an old unit earns none. */
    public function earn(SalesDocument $invoice): void
    {
        if (! $this->features->enabled('sales.loyalty') || $invoice->customer->is_walk_in) {
            return;
        }
        $points = (int) floor(round(((float) $invoice->total_incl - (float) $invoice->deposits_total) * (float) $this->settings->get('sales.loyalty_earn_rate'), 4));
        if ($points > 0) {
            LoyaltyEntry::create(['customer_id' => $invoice->customer_id, 'document_id' => $invoice->id, 'points' => $points, 'reason' => "Bought on {$invoice->document_number}"]);
        }
    }

    /** Goods come back: their share of the points goes, also when the switch is off by now. The last return takes what is left. */
    public function takeBack(SalesDocument $credit, SalesDocument $invoice): void
    {
        $earned = (int) LoyaltyEntry::where('document_id', $invoice->id)->sum('points');
        $bought = (float) $invoice->total_incl - (float) $invoice->deposits_total;
        if ($earned <= 0 || $bought <= 0) {
            return;
        }
        $returns = SalesDocument::where('parent_id', $invoice->id)->where('document_type', 'credit_note');
        $back = (float) $returns->sum(DB::raw('total_incl - deposits_total'));
        $taken = -(int) LoyaltyEntry::whereIn('document_id', $returns->select('id'))->sum('points');
        $points = min($earned, (int) round($earned * $back / $bought)) - $taken;
        if ($points > 0) {
            LoyaltyEntry::create(['customer_id' => $invoice->customer_id, 'document_id' => $credit->id, 'points' => -$points, 'reason' => "Returned on {$credit->document_number}"]);
        }
    }

    /** The customer uses points: never more than there are, also when two people press at once. */
    public function use(Customer $customer, int $points, string $for): void
    {
        DB::transaction(function () use ($customer, $points, $for) {
            Customer::whereKey($customer->id)->lockForUpdate()->first();
            $has = (int) LoyaltyEntry::where('customer_id', $customer->id)->sum('points');
            if ($points > $has) {
                throw ValidationException::withMessages(['points' => "{$customer->name} has {$has} points."]);
            }
            LoyaltyEntry::create(['customer_id' => $customer->id, 'points' => -$points, 'reason' => $for]);
        });
    }
}

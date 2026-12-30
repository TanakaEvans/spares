<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\SalesDocument;

/** What each shop under our name owes us for its sales (docs/modules/01-inventory-management/1.13-head-office.md). */
class FranchiseFees
{
    /** @return list<array{id:int,name:string,sales:float,percent:float,fee:float}> */
    public function for(string $from, string $to, int|array|null $branch = null): array
    {
        $sold = fn (string $type) => SalesDocument::where('document_type', $type)->where('status', 'posted')->fromDay('document_date', $from)->untilDay('document_date', $to)
            ->whereNotIn('customer_id', Customer::whereNotNull('sister_company_id')->select('id'))->groupBy('branch_id')->selectRaw('branch_id, SUM(subtotal_excl) as n')->pluck('n', 'branch_id');
        [$out, $back] = [$sold('invoice'), $sold('credit_note')];

        return Branch::where('royalty_pct', '>', 0)->when($branch !== null, fn ($q) => $q->whereIn('id', (array) $branch))->orderBy('name')->get()->map(function (Branch $b) use ($out, $back) {
            $sales = round((float) ($out[$b->id] ?? 0) - (float) ($back[$b->id] ?? 0), 2);

            return ['id' => $b->id, 'name' => $b->name, 'sales' => $sales, 'percent' => (float) $b->royalty_pct, 'fee' => round(max(0, $sales) * (float) $b->royalty_pct / 100, 2)];
        })->all();
    }
}

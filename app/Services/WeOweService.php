<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Whom we owe: suppliers' invoices for goods and unpaid bills together. */
class WeOweService
{
    /** @return Collection<int, array{kind:string,id:int,number:string,what:?string,supplier_id:int,due:string,owing:float}> */
    public function items(int|array|null $branch = null): Collection
    {
        $invoices = SupplierInvoice::where('status', 'posted')->withSum('allocations as paid', 'amount')
            ->when($branch, fn ($q) => $q->whereHas('grn', fn ($g) => $g->whereIn('branch_id', (array) $branch)))->get()
            ->map(fn (SupplierInvoice $i) => ['kind' => 'invoice', 'id' => $i->id, 'number' => $i->invoice_number, 'what' => $i->supplier_ref, 'supplier_id' => $i->supplier_id,
                'due' => ($i->due_date ?? $i->invoice_date)->toDateString(), 'owing' => round((float) $i->total - (float) $i->paid, 2)])->toBase();
        $bills = Expense::where('status', 'unpaid')->with('kind')->withSum('allocations as paid', 'amount')->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->get()
            ->map(fn (Expense $e) => ['kind' => 'bill', 'id' => $e->id, 'number' => $e->expense_number, 'what' => $e->kind->plain(), 'supplier_id' => $e->supplier_id,
                'due' => ($e->due_date ?? $e->expense_date)->toDateString(), 'owing' => round((float) $e->total - (float) $e->paid, 2)])->toBase();

        return $invoices->concat($bills)->filter(fn ($i) => $i['owing'] > 0.004)->sortBy('due')->values();
    }

    /** @return Collection<int, array<string,mixed>> the most urgent first */
    public function rows(int|array|null $branch = null): Collection
    {
        $items = $this->items($branch)->groupBy('supplier_id');
        $paidAhead = SupplierPayment::when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->selectRaw('supplier_id, SUM(amount - allocated) as v')->groupBy('supplier_id')->pluck('v', 'supplier_id');
        $returned = SupplierReturn::where('status', 'credited')->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->selectRaw('supplier_id, SUM(credit_total) as v')->groupBy('supplier_id')->pluck('v', 'supplier_id');
        $suppliers = Supplier::withTrashed()->whereIn('id', $items->keys())->get(['id', 'name', 'supplier_number', 'phone', 'payment_terms_days'])->keyBy('id');
        $week = today()->addDays(7)->toDateString();

        return $items->map(function (Collection $open, int $id) use ($suppliers, $paidAhead, $returned, $week) {
            $credit = round((float) ($paidAhead[$id] ?? 0) + (float) ($returned[$id] ?? 0), 2);
            $late = $open->where('due', '<', today()->toDateString());

            return ['supplier_id' => $id, 'name' => $suppliers[$id]->name, 'supplier_number' => $suppliers[$id]->supplier_number, 'terms' => $suppliers[$id]->payment_terms_days,
                'total' => round($open->sum('owing') - $credit, 2), 'credit' => $credit, 'soon' => round($open->where('due', '>=', today()->toDateString())->where('due', '<=', $week)->sum('owing'), 2),
                'late' => round($late->sum('owing'), 2), 'oldest_due' => $open->first()['due'], 'items' => $open->values()->all()];
        })->filter(fn ($r) => $r['total'] > 0.004)->sortBy('oldest_due')->values();
    }

    /** What must be paid each day of the next 30, late ones today. @return list<array{date:string,amount:float}> */
    public function calendar(Collection $items): array
    {
        $by = $items->groupBy(fn ($i) => max($i['due'], today()->toDateString()))->map(fn ($day) => round($day->sum('owing'), 2));

        return collect(range(0, 29))->map(fn (int $d) => today()->addDays($d)->toDateString())->map(fn (string $date) => ['date' => $date, 'day' => Carbon::parse($date)->format('D j M'), 'amount' => $by[$date] ?? 0.0])->all();
    }
}

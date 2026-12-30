<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PaymentPromise;
use App\Support\Days;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who owes us, one line per customer. A few queries for the whole book, however many customers. */
class OwedToUsService
{
    /** Invoices on account that are not paid up. @return Collection<int, object> id, branch_id, customer_id, document_number, date, due, days_late, owing */
    public function invoices(int|array|null $branch = null): Collection
    {
        $today = Days::number(today()->toDateString());

        return OpenInvoices::query($branch)->join('customers as c', 'c.id', '=', 'd.customer_id')->where('c.is_walk_in', false)
            ->get(['d.id', 'd.branch_id', 'd.customer_id', 'd.document_number', 'd.document_date', 'c.payment_terms_days', DB::raw('o.charge - o.paid as owing')])
            ->map(function ($r) use ($today) {
                $due = Days::number($r->document_date) + (int) $r->payment_terms_days;

                return (object) ['id' => $r->id, 'branch_id' => $r->branch_id, 'customer_id' => $r->customer_id, 'document_number' => $r->document_number,
                    'date' => substr($r->document_date, 0, 10), 'due' => Days::date($due), 'days_late' => max(0, $today - $due), 'owing' => round((float) $r->owing, 2)];
            });
    }

    /** Money on a customer's account that no invoice was marked paid with. @return Collection<int, float> by customer */
    public function credits(int|array|null $branch = null): Collection
    {
        $receipts = DB::table('customer_receipts')->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))
            ->selectRaw('customer_id, SUM(amount - allocated) as left_over')->groupBy('customer_id')->pluck('left_over', 'customer_id');
        $notes = DB::table('sales_documents')->where('document_type', 'credit_note')->where('status', 'posted')->where('credit_mode', 'account')
            ->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->selectRaw('customer_id, SUM(total_incl) as given')->groupBy('customer_id')->pluck('given', 'customer_id');

        return $receipts->keys()->merge($notes->keys())->unique()->mapWithKeys(fn ($id) => [$id => round((float) ($receipts[$id] ?? 0) + (float) ($notes[$id] ?? 0), 2)])->filter(fn ($v) => $v > 0.004);
    }

    /**
     * @return Collection<int, array<string,mixed>> most late first
     */
    public function rows(int|array|null $branch = null): Collection
    {
        $invoices = $this->invoices($branch)->groupBy('customer_id');
        $credits = $this->credits($branch);
        $ids = $invoices->keys();
        $customers = Customer::whereIn('id', $ids)->get(['id', 'name', 'customer_number', 'phone', 'email', 'credit_limit', 'on_hold'])->keyBy('id');
        $last = DB::table('customer_receipts')->whereIn('customer_id', $ids)->selectRaw('customer_id, MAX(receipt_date) as d')->groupBy('customer_id')->pluck('d', 'customer_id');
        $contact = DB::table('customer_notes')->whereIn('customer_id', $ids)->selectRaw('customer_id, MAX(created_at) as d')->groupBy('customer_id')->pluck('d', 'customer_id');
        $promises = PaymentPromise::whereIn('customer_id', $ids)->whereIn('status', ['open', 'broken', 'part_kept'])->orderBy('id')->get()->keyBy('customer_id');

        return $invoices->map(function (Collection $open, int $id) use ($customers, $credits, $last, $contact, $promises) {
            $customer = $customers[$id];
            $ages = ['current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'b90plus' => 0.0];
            $credit = (float) ($credits[$id] ?? 0); // pays the oldest first, as we would
            $oldest = null;
            foreach ($open as $inv) {
                $used = min($credit, $inv->owing);
                $credit -= $used;
                $left = round($inv->owing - $used, 2);
                if ($left <= 0.004) {
                    continue;
                }
                $oldest ??= $inv;
                $ages[match (true) {
                    $inv->days_late === 0 => 'current', $inv->days_late <= 30 => 'b30', $inv->days_late <= 60 => 'b60', $inv->days_late <= 90 => 'b90', default => 'b90plus'
                }] += $left;
            }
            $total = round(array_sum($ages), 2);
            $promise = $promises[$id] ?? null;

            return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $ages) + [
                'customer_id' => $id, 'name' => $customer->name, 'customer_number' => $customer->customer_number, 'phone' => $customer->phone, 'email' => $customer->email,
                'on_hold' => $customer->on_hold, 'total' => $total, 'late' => round($total - $ages['current'], 2), 'days_late' => $oldest?->days_late ?? 0,
                'oldest' => $oldest?->document_number, 'last_paid' => isset($last[$id]) ? Carbon::parse($last[$id])->toDateString() : null,
                'last_contact' => isset($contact[$id]) ? Carbon::parse($contact[$id])->toDateString() : null,
                'limit' => (float) $customer->credit_limit, 'over_limit' => $customer->credit_limit > 0 && $total > (float) $customer->credit_limit,
                'promise' => $promise ? ['amount' => (float) $promise->amount, 'for' => $promise->promised_for->toDateString(), 'status' => $promise->status] : null,
            ];
        })->filter(fn ($r) => $r['total'] > 0.004)->sortByDesc(fn ($r) => [$r['late'] > 0 ? 1 : 0, $r['days_late'], $r['total']])->values();
    }
}

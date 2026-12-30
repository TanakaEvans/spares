<?php

namespace App\Services;

use App\Models\PaymentPromise;
use App\Models\RepeatingBill;
use App\Support\Days;
use App\Support\Keep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Will there be enough money for the next 30 days? A careful estimate, and the screen says so:
 * customers pay as late as they usually do, very old debts are not counted, late bills are paid today.
 */
class CashForecastService
{
    private const DAYS = 30;

    /** Debts older than this are not counted on. */
    private const LOST_AFTER = 90;

    public function __construct(
        private readonly CashPlaces $cash,
        private readonly OwedToUsService $owed,
        private readonly WeOweService $owe,
    ) {}

    /** @return array{start:float,in:float,out:float,sales_per_day:float,lowest:array{amount:float,date:string},days:list<array{date:string,label:string,balance:float}>} */
    public function next30(int|array|null $branch = null): array
    {
        $start = round($this->cash->inTill($branch) + $this->cash->inPetty($branch) + collect($this->cash->inBanks($branch))->sum('balance') + collect($this->cash->inForeign($branch))->sum('worth'), 2);
        $in = $out = array_fill(0, self::DAYS + 1, 0.0);
        $put = function (array &$days, string $date, float $amount) {
            $d = max(0, (int) today()->diffInDays(Carbon::parse($date), false));
            if ($d <= self::DAYS) {
                $days[$d] += $amount;
            }
        };

        $habit = $this->daysLateUsually();
        $promises = PaymentPromise::where('status', 'open')->get()->keyBy('customer_id');
        $credits = $this->owed->credits($branch);
        foreach ($this->owed->invoices($branch)->groupBy('customer_id') as $customer => $open) {
            $covered = (float) ($credits[$customer] ?? 0);
            if ($promise = $promises[$customer] ?? null) {
                $owing = max(0, $open->sum('owing') - $covered);
                $amount = min((float) $promise->amount, $owing);
                $put($in, $promise->promised_for->toDateString(), $amount);
                $covered += $amount;
            }
            foreach ($open as $inv) {
                $used = min($covered, $inv->owing);
                $covered -= $used;
                if ($inv->owing - $used > 0.004 && $inv->days_late <= self::LOST_AFTER) {
                    $expected = Carbon::parse($inv->due)->addDays($habit[$customer] ?? 0);
                    // Already later than they usually are: give them two more weeks.
                    $put($in, ($expected->lt(today()) ? today()->addDays(14) : $expected)->toDateString(), $inv->owing - $used);
                }
            }
        }
        $perDay = $this->salesPerDay($branch);
        for ($d = 1; $d <= self::DAYS; $d++) {
            $in[$d] += $perDay;
        }

        foreach ($this->owe->items($branch) as $item) {
            $put($out, $item['due'], $item['owing']);
        }
        foreach (RepeatingBill::where('is_active', true)->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->get() as $bill) {
            for ($date = $bill->next_due->copy(); $date->lte(today()->addDays(self::DAYS)); $date = $bill->dateAfter($date)) {
                $put($out, $date->toDateString(), (float) $bill->usual_amount);
            }
        }

        $balance = $start;
        $days = [];
        for ($d = 0; $d <= self::DAYS; $d++) {
            $balance = round($balance + $in[$d] - $out[$d], 2);
            $date = today()->addDays($d);
            $days[] = ['date' => $date->toDateString(), 'label' => $date->format('j M'), 'balance' => $balance];
        }
        $lowest = collect($days)->sortBy('balance')->first();

        return ['start' => $start, 'in' => round(array_sum($in), 2), 'out' => round(array_sum($out), 2), 'sales_per_day' => $perDay,
            'lowest' => ['amount' => $lowest['balance'], 'date' => $lowest['date']], 'days' => $days];
    }

    /** How many days after the due date each customer usually pays. @return array<int, int> */
    private function daysLateUsually(): array
    {
        return Keep::ifSlow('customers.days_late', 3600, fn () => DB::table('receipt_allocations as a')->join('customer_receipts as r', 'r.id', '=', 'a.receipt_id')->join('sales_documents as d', 'd.id', '=', 'a.document_id')
            ->join('customers as c', 'c.id', '=', 'd.customer_id')->fromDay('r.receipt_date', today()->subYear())
            ->groupBy('c.id', 'c.payment_terms_days')->selectRaw('c.id, c.payment_terms_days as terms, AVG('.Days::sql('d.document_date', 'r.receipt_date').') as days')
            ->get()->mapWithKeys(fn ($r) => [$r->id => max(0, (int) round($r->days - $r->terms))])->all());
    }

    /** Everyday takings, on average over the last 8 weeks (less if the shop is younger), less cash given back. */
    private function salesPerDay(int|array|null $branch): float
    {
        $from = today()->subWeeks(8);
        $docs = fn () => DB::table('sales_documents as d')->where('d.status', 'posted')->fromDay('d.document_date', $from)->beforeDay('d.document_date', today())->when($branch, fn ($q) => $q->whereIn('d.branch_id', (array) $branch));
        $first = $docs()->min('d.document_date');
        if (! $first) {
            return 0.0;
        }
        $days = max(7, (int) Carbon::parse($first)->startOfDay()->diffInDays(today()));
        $taken = (float) $docs()->join('sales_payments as p', 'p.document_id', '=', 'd.id')->where('d.document_type', 'invoice')->whereNotIn('p.method', ['account', SpecialOrderService::PAID_BEFORE])->sum('p.amount')
            + SpecialOrderService::depositsTaken($from, today()->subDay(), $branch);
        $back = (float) $docs()->where('d.document_type', 'credit_note')->where('d.credit_mode', 'refund_cash')->sum('d.total_incl');

        return round(max(0, $taken - $back) / $days, 2);
    }
}

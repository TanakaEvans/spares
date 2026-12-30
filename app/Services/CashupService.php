<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\CustomerReceipt;
use App\Models\PayWay;
use App\Models\SalesPayment;
use App\Models\SpecialOrder;
use App\Models\TillShift;
use App\Models\User;

/**
 * Daily cash-up / X-Z read (Module 2.4). Summarises a day's takings for a
 * branch by payment method and by cashier, splitting banked money
 * (cash/card/eft) from credit extended (account). Read-only — it reports on
 * documents already posted through the sales/AR services.
 */
class CashupService
{
    private const METHODS = ['cash', 'card', 'eft', 'account'];

    /** @return array<string,mixed> */
    public function forDay(string $date, int|array|null $branchId = null): array
    {
        // Sale tenders on invoices posted that day.
        $sales = SalesPayment::query()
            ->join('sales_documents as d', 'd.id', '=', 'sales_payments.document_id')
            ->where('d.document_type', 'invoice')
            ->where('d.status', 'posted')
            ->where('sales_payments.method', '!=', SpecialOrderService::PAID_BEFORE) // counted on the day it was paid
            ->onDay('d.document_date', $date)
            ->when($branchId, fn ($q) => $q->whereIn('d.branch_id', (array) $branchId))
            ->get(['sales_payments.method', 'sales_payments.amount', 'sales_payments.change_given',
                'sales_payments.received_by', 'd.salesperson_id', 'd.id as document_id',
                'sales_payments.pay_way_id', 'sales_payments.currency', 'sales_payments.amount_fc', 'sales_payments.tendered', 'sales_payments.change_in_base']);

        // AR receipts banked that day.
        $receipts = CustomerReceipt::query()
            ->onDay('receipt_date', $date)
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->get(['method', 'amount', 'received_by', 'pay_way_id', 'currency', 'amount_fc'])
            ->concat(SpecialOrder::whereNotNull('deposit_method')->onDay('created_at', $date)->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
                ->get(['deposit_method as method', 'deposit as amount', 'received_by']))
            ->concat(JobDepositService::ofDay($date, $branchId))->concat(LaybyService::ofDay($date, $branchId));

        $names = $this->cashierNames($sales, $receipts);

        $byMethod = [];
        foreach (self::METHODS as $m) {
            $byMethod[$m] = ['method' => $m, 'sales' => 0.0, 'receipts' => 0.0, 'total' => 0.0, 'count' => 0];
        }

        // Per-cashier grid (uses the tender's received_by, else the salesperson).
        $cashiers = [];
        $add = function (int|string|null $uid, string $method, float $amount) use (&$cashiers, $names) {
            $key = $uid ?? 0;
            $cashiers[$key] ??= ['user_id' => $key ?: null, 'cashier' => $names[$key] ?? 'Unattributed', 'cash' => 0, 'card' => 0, 'eft' => 0, 'account' => 0, 'total' => 0];
            $cashiers[$key][$method] = round($cashiers[$key][$method] + $amount, 2);
            $cashiers[$key]['total'] = round($cashiers[$key]['total'] + $amount, 2);
        };
        foreach ($sales as $p) {
            $m = $this->bucket($p->method);
            $byMethod[$m]['sales'] = round($byMethod[$m]['sales'] + (float) $p->amount, 2);
            $byMethod[$m]['count']++;
            $add($p->received_by ?? $p->salesperson_id, $m, (float) $p->amount);
        }
        foreach ($receipts as $r) {
            $m = $this->bucket($r->method);
            $byMethod[$m]['receipts'] = round($byMethod[$m]['receipts'] + (float) $r->amount, 2);
            $byMethod[$m]['count']++;
            $add($r->received_by, $m, (float) $r->amount);
        }
        foreach ($byMethod as &$row) {
            $row['total'] = round($row['sales'] + $row['receipts'], 2);
        }
        unset($row);

        $banked = round($byMethod['cash']['total'] + $byMethod['card']['total'] + $byMethod['eft']['total'], 2);

        return [
            'date' => $date,
            'by_method' => array_values($byMethod),
            'by_cashier' => array_values($cashiers),
            'by_way' => $this->ways($sales->concat($receipts)),
            'shifts' => $this->shifts($date, $branchId),
            'totals' => [
                'cash' => $byMethod['cash']['total'],
                'card' => $byMethod['card']['total'],
                'eft' => $byMethod['eft']['total'],
                'account' => $byMethod['account']['total'],
                'banked' => $banked,
                'credit' => $byMethod['account']['total'],
                'change_given' => round((float) $sales->filter(fn ($p) => $p->currency === null || $p->change_in_base)->sum('change_given'), 2),
                'grand_total' => round($banked + $byMethod['account']['total'], 2),
                'invoice_count' => $sales->pluck('document_id')->unique()->count(),
                'receipt_count' => $receipts->count(),
            ],
        ];
    }

    /** EcoCash, ZiG and other ways to pay, each in its own money. It is part of the totals above. */
    private function ways($rows): array
    {
        $ways = PayWay::whereIn('id', $rows->pluck('pay_way_id')->filter()->unique())->get()->keyBy('id');
        $symbols = Currency::whereIn('code', $ways->pluck('currency'))->pluck('symbol', 'code');

        return $rows->filter(fn ($r) => $r->pay_way_id)->groupBy('pay_way_id')->map(fn ($of, $id) => ['id' => $id, 'name' => $ways[$id]->name, 'symbol' => $symbols[$ways[$id]->currency] ?? '', 'count' => $of->count(),
            'taken' => round((float) $of->sum(fn ($r) => $r->change_in_base ? $r->tendered : ($r->amount_fc ?? $r->amount)), 2), 'worth' => round((float) $of->sum('amount'), 2)])->values()->all();
    }

    /** Shifts that began on this day, our own money only. An open one says nothing yet: its cashier still has to count. */
    private function shifts(string $date, int|array|null $branchId): array
    {
        $till = app(CashPlaces::class)->till()->id;

        return TillShift::onDay('opened_at', $date)->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))->with('user:id,name', 'counts')->orderBy('opened_at')->get()
            ->map(function (TillShift $s) use ($till) {
                $c = $s->counts->firstWhere('gl_account_id', $till);

                return ['id' => $s->id, 'cashier' => $s->user?->name, 'opened' => $s->opened_at->format('H:i'), 'closed' => $s->closed_at?->format('H:i'), 'began' => (float) $c?->opened,
                    'expected' => $s->closed_at ? (float) $c?->expected : null, 'counted' => $s->closed_at ? (float) $c?->counted : null, 'over' => $s->closed_at ? (float) $c?->over : null];
            })->all();
    }

    /** Fold a raw tender method into one of the four cash-up buckets. */
    private function bucket(?string $method): string
    {
        $method = strtolower((string) $method);
        if ($method === 'bank_transfer') {
            return 'eft';
        }

        return in_array($method, self::METHODS, true) ? $method : 'eft';
    }

    /** Resolve cashier/salesperson display names in one query. */
    private function cashierNames($sales, $receipts): array
    {
        $ids = collect($sales)->flatMap(fn ($p) => [$p->received_by, $p->salesperson_id])
            ->merge(collect($receipts)->pluck('received_by'))
            ->filter()->unique()->values();

        return $ids->isEmpty() ? [] : User::whereIn('id', $ids)->pluck('name', 'id')->all();
    }
}

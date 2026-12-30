<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\PaymentAllocation;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Books;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Accounts Payable (Module 7.4): pay suppliers and run batch payments.
 * Posting: DR Trade Creditors control (2110), CR bank/till — through
 * GlPostingService, clearing the AP sub-ledger.
 */
class ApPaymentService
{
    public function __construct(
        private readonly GlPostingService $gl,
        private readonly NumberSequenceService $sequences,
    ) {}

    public function invoiceOutstanding(int $invoiceId): float
    {
        $total = (float) SupplierInvoice::whereKey($invoiceId)->value('total');
        $allocated = (float) PaymentAllocation::where('supplier_invoice_id', $invoiceId)->sum('amount');

        return round($total - $allocated, 2);
    }

    public function billOutstanding(int $expenseId): float
    {
        $bill = Expense::where('paid_from', 'later')->where('status', '!=', 'cancelled')->find($expenseId);

        return $bill ? round((float) $bill->total - $bill->paidAmount(), 2) : 0.0;
    }

    /**
     * What we still have to pay this supplier, oldest first: their invoices for
     * goods and bills (expenses not paid at once). `kind` says which.
     *
     * @param  list<int>|null  $branches  of one company; null: everything
     */
    public function openInvoices(Supplier $supplier, ?array $branches = null): array
    {
        $invoices = SupplierInvoice::where('supplier_id', $supplier->id)
            ->where('status', 'posted')
            ->when($branches, fn ($q) => $q->where(fn ($x) => $x->whereHas('grn', fn ($g) => $g->whereIn('branch_id', $branches))->when(in_array(Companies::NO_BRANCH, $branches, true), fn ($n) => $n->orWhereNull('grn_id'))))
            ->orderBy('invoice_date')->orderBy('id')
            ->get(['id', 'invoice_number', 'supplier_ref', 'invoice_date', 'due_date', 'total']);

        $rows = [];
        foreach ($invoices as $inv) {
            $outstanding = $this->invoiceOutstanding($inv->id);
            if ($outstanding <= 0.005) {
                continue;
            }
            $rows[] = [
                'key' => "invoice-{$inv->id}",
                'kind' => 'invoice',
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'supplier_ref' => $inv->supplier_ref,
                'invoice_date' => $inv->invoice_date->toDateString(),
                'due_date' => $inv->due_date?->toDateString(),
                'total' => (float) $inv->total,
                'outstanding' => $outstanding,
            ];
        }
        foreach (Expense::where('supplier_id', $supplier->id)->where('status', 'unpaid')->when($branches, fn ($q) => $q->whereIn('branch_id', $branches))->with('kind')->orderBy('expense_date')->orderBy('id')->get() as $bill) {
            $rows[] = [
                'key' => "bill-{$bill->id}",
                'kind' => 'bill',
                'id' => $bill->id,
                'invoice_number' => $bill->expense_number,
                'supplier_ref' => $bill->reference ?: $bill->kind?->plain(),
                'invoice_date' => $bill->expense_date->toDateString(),
                'due_date' => $bill->due_date?->toDateString(),
                'total' => (float) $bill->total,
                'outstanding' => $this->billOutstanding($bill->id),
            ];
        }

        return collect($rows)->sortBy(fn ($r) => [$r['invoice_date'], $r['id']])->values()->all();
    }

    /**
     * @param  array  $allocations  [['supplier_invoice_id'=>, 'amount'=>] or ['expense_id'=>, 'amount'=>], …]
     */
    public function postPayment(
        Supplier $supplier,
        int $branchId,
        string $method,
        float $amount,
        array $allocations = [],
        ?string $reference = null,
        ?string $date = null,
        ?int $userId = null,
        ?string $batchRef = null,
        array $paidWith = [],
    ): SupplierPayment {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be positive.');
        }
        if (! in_array($method, ['eft', 'cash', 'cheque', 'bank_transfer', 'card'], true)) {
            throw new InvalidArgumentException('Invalid payment method.');
        }
        [$paid] = app(PayWayService::class)->read([['method' => $method, 'amount' => $amount, 'reference' => $reference] + $paidWith], $branchId, true);
        $method = empty($paidWith['way']) ? $method : $paid['method'];

        $allocTotal = round(array_sum(array_map(fn ($a) => (float) $a['amount'], $allocations)), 2);
        if ($allocTotal > $amount + 0.009) {
            throw new InvalidArgumentException('Allocations exceed the payment amount.');
        }
        $branches = app(Companies::class)->around($branchId);
        foreach ($allocations as $a) {
            $bill = $a['expense_id'] ?? null;
            $at = $branches === null ? null : ($bill ? Expense::whereKey($bill)->value('branch_id') : SupplierInvoice::find($a['supplier_invoice_id'])?->grn?->branch_id ?? Companies::NO_BRANCH);
            if ($branches !== null && ! in_array((int) $at, $branches, true)) {
                throw new InvalidArgumentException('One of these invoices is of another company. Money of one company cannot pay it.');
            }
            $theirs = $bill ? Expense::whereKey($bill)->where('supplier_id', $supplier->id)->exists()
                : SupplierInvoice::whereKey($a['supplier_invoice_id'])->where('supplier_id', $supplier->id)->exists();
            if (! $theirs) {
                throw new InvalidArgumentException('One of these invoices belongs to another supplier.');
            }
            $outstanding = $bill ? $this->billOutstanding((int) $bill) : $this->invoiceOutstanding((int) $a['supplier_invoice_id']);
            if ((float) $a['amount'] > $outstanding + 0.009) {
                throw new InvalidArgumentException("Allocation exceeds invoice outstanding {$outstanding}.");
            }
        }

        return DB::transaction(function () use ($paid, $paidWith, $supplier, $branchId, $method, $amount, $allocations, $allocTotal, $reference, $date, $userId, $batchRef) {
            $payment = SupplierPayment::create([
                'payment_number' => $this->sequences->next('payment', $branchId),
                'supplier_id' => $supplier->id,
                'branch_id' => $branchId,
                'payment_date' => $date ?? now()->toDateString(),
                'method' => $method,
                'amount' => $amount,
                'allocated' => $allocTotal,
                'reference' => $reference,
                'batch_ref' => $batchRef,
                'paid_by' => $userId,
                'posted_at' => now(),
                'pay_way_id' => $paid['pay_way_id'], 'currency' => $paid['currency'], 'exchange_rate' => $paid['exchange_rate'], 'amount_fc' => $paid['amount_fc'],
            ]);

            foreach ($allocations as $a) {
                if ((float) $a['amount'] <= 0) {
                    continue;
                }
                $bill = $a['expense_id'] ?? null;
                $payment->allocations()->create([
                    'supplier_invoice_id' => $bill ? null : $a['supplier_invoice_id'],
                    'payable_type' => $bill ? Expense::class : SupplierInvoice::class,
                    'payable_id' => $bill ?? $a['supplier_invoice_id'],
                    'amount' => $a['amount'],
                ]);
                if ($bill && $this->billOutstanding((int) $bill) <= 0.005) {
                    Expense::whereKey($bill)->update(['status' => 'settled']);
                }
            }

            $bankAccount = $paidWith['into'] ?? $paid['account'] ?? ($method === 'cash' ? Books::TILL : Books::BANK);
            if ($paid['currency']) {
                app(CashPlaces::class)->assertEnough($bankAccount, $branchId, $paid['amount_fc']);
            }
            $journal = $this->gl->post(
                journalType: 'payment',
                date: $payment->payment_date,
                description: "Payment {$payment->payment_number} — {$supplier->name}",
                lines: [
                    ['account' => Books::CREDITORS, 'debit' => $amount, 'credit' => 0, 'description' => 'Creditors settlement'],
                    ['account' => $bankAccount, 'debit' => 0, 'credit' => $amount, 'fc' => $paid['amount_fc'], 'description' => ucfirst($method).' paid'],
                ],
                reference: $payment->payment_number,
                sourceType: SupplierPayment::class,
                sourceId: $payment->id,
                branch: $branchId,
                userId: $userId,
                fromSubLedger: true,
            );

            $payment->update(['gl_journal_id' => $journal->id]);

            return $payment->fresh('allocations');
        });
    }

    /**
     * Payment run: pay the full outstanding of each selected invoice, one
     * payment per supplier, under a shared batch reference.
     *
     * @param  int[]  $invoiceIds
     * @param  int[]  $billIds
     * @return array{batch_ref:string, payments:SupplierPayment[]}
     */
    public function runBatch(array $invoiceIds, int $branchId, string $method = 'eft', ?int $userId = null, array $billIds = []): array
    {
        if ($invoiceIds === [] && $billIds === []) {
            throw new InvalidArgumentException('Select at least one invoice to pay.');
        }

        $batchRef = 'RUN-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));

        $chosen = SupplierInvoice::whereIn('id', $invoiceIds)->where('status', 'posted')->get()
            ->map(fn ($i) => ['supplier' => $i->supplier_id, 'line' => ['supplier_invoice_id' => $i->id, 'amount' => $this->invoiceOutstanding($i->id)]])->toBase()
            ->concat(Expense::whereIn('id', $billIds)->where('status', 'unpaid')->get()
                ->map(fn ($b) => ['supplier' => $b->supplier_id, 'line' => ['expense_id' => $b->id, 'amount' => $this->billOutstanding($b->id)]])->toBase())
            ->filter(fn ($c) => $c['line']['amount'] > 0.005)->groupBy('supplier');

        $payments = [];
        foreach ($chosen as $supplierId => $group) {
            $supplier = Supplier::find($supplierId);
            $allocations = $group->pluck('line')->all();
            $total = (float) $group->sum('line.amount');
            if ($total <= 0.005) {
                continue;
            }
            $payments[] = $this->postPayment(
                $supplier, $branchId, $method, round($total, 2), $allocations,
                $batchRef, null, $userId, $batchRef
            );
        }

        return ['batch_ref' => $batchRef, 'payments' => $payments];
    }

    /** Aged creditors as at a date, per supplier. */
    public function ageing(string $asOf): array
    {
        $as = Carbon::parse($asOf);
        $suppliers = Supplier::orderBy('name')->get(['id', 'name', 'supplier_number']);
        $open = app(WeOweService::class)->items()->groupBy('supplier_id');

        $rows = [];
        $totals = ['current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'total' => 0.0];

        foreach ($suppliers as $supplier) {
            $buckets = ['current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0];
            foreach ($open[$supplier->id] ?? [] as $inv) {
                $daysOverdue = Carbon::parse($inv['due'])->diffInDays($as, false);
                $amt = $inv['owing'];
                if ($daysOverdue <= 0) {
                    $buckets['current'] += $amt;
                } elseif ($daysOverdue <= 30) {
                    $buckets['b30'] += $amt;
                } elseif ($daysOverdue <= 60) {
                    $buckets['b60'] += $amt;
                } else {
                    $buckets['b90'] += $amt;
                }
            }
            $total = round(array_sum($buckets), 2);
            if (abs($total) < 0.005) {
                continue;
            }
            foreach (['current', 'b30', 'b60', 'b90'] as $k) {
                $buckets[$k] = round($buckets[$k], 2);
                $totals[$k] += $buckets[$k];
            }
            $totals['total'] += $total;

            $rows[] = array_merge([
                'supplier_id' => $supplier->id,
                'supplier' => $supplier->name,
                'supplier_number' => $supplier->supplier_number,
                'total' => $total,
            ], $buckets);
        }

        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }

        return ['as_of' => $as->toDateString(), 'rows' => $rows, 'totals' => $totals];
    }
}

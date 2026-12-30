<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\ReceiptAllocation;
use App\Models\SalesDocument;
use App\Models\SalesPayment;
use App\Support\Books;
use App\Support\Days;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Accounts Receivable (Module 7.3): capture customer receipts, allocate them
 * across open invoices, and age the debtors book. Posting runs through
 * GlPostingService — DR bank/till, CR Trade Debtors control (1210).
 */
class ArReceiptService
{
    public function __construct(
        private readonly GlPostingService $gl,
        private readonly NumberSequenceService $sequences,
    ) {}

    /** The on-account charge for an invoice (its 'account' payment lines). */
    public function invoiceAccountAmount(int $invoiceId): float
    {
        return round((float) SalesPayment::where('document_id', $invoiceId)
            ->where('method', 'account')->sum('amount'), 2);
    }

    /**
     * Open (unsettled) account invoices for a customer, oldest first.
     *
     * @param  list<int>|null  $branches  of one company; null: everything
     */
    public function openInvoices(Customer $customer, ?array $branches = null): array
    {
        return OpenInvoices::query($branches, customer: $customer->id)->get(['d.*', 'o.charge', 'o.paid'])->map(fn ($r) => [
            'id' => $r->id,
            'document_number' => $r->document_number,
            'document_date' => Carbon::parse($r->document_date)->toDateString(),
            'due_date' => Carbon::parse($r->document_date)->addDays((int) $customer->payment_terms_days)->toDateString(),
            'charge' => round((float) $r->charge, 2),
            'allocated' => round((float) $r->paid, 2),
            'outstanding' => round((float) $r->charge - (float) $r->paid, 2),
        ])->all();
    }

    /** How many invoices on account are not paid up. */
    public function openCount(int|array|null $branchId = null): int
    {
        return OpenInvoices::query($branchId)->count();
    }

    /**
     * @param  array  $allocations  [['document_id'=>, 'amount'=>], …] (optional)
     * @param  array{way?:?int,into?:?int}  $paidWith  `into`: the bank account it came to, when somebody knows (BankService)
     */
    public function postReceipt(
        Customer $customer,
        int $branchId,
        string $method,
        float $amount,
        array $allocations = [],
        ?string $reference = null,
        ?string $date = null,
        ?int $userId = null,
        array $paidWith = [],
    ): CustomerReceipt {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Receipt amount must be positive.');
        }
        if (! in_array($method, ['cash', 'card', 'eft', 'bank_transfer'], true)) {
            throw new InvalidArgumentException('Invalid receipt method.');
        }

        $ways = app(PayWayService::class);
        [$paid] = $ways->read([['method' => $method === 'bank_transfer' ? 'eft' : $method, 'amount' => $amount, 'reference' => $reference] + $paidWith], $branchId, true);
        $method = empty($paidWith['way']) ? $method : $paid['method'];

        $allocTotal = round(array_sum(array_map(fn ($a) => (float) $a['amount'], $allocations)), 2);
        if ($allocTotal > $amount + 0.009) {
            throw new InvalidArgumentException('Allocations exceed the receipt amount.');
        }

        // Validate each allocation against the invoice's outstanding.
        $branches = app(Companies::class)->around($branchId);
        foreach ($allocations as $a) {
            if ($branches !== null && ! in_array((int) SalesDocument::whereKey($a['document_id'])->value('branch_id'), $branches, true)) {
                throw new InvalidArgumentException('One of these invoices is of another company. Money of one company cannot pay it.');
            }
            $charge = $this->invoiceAccountAmount((int) $a['document_id']);
            $already = round((float) ReceiptAllocation::where('document_id', $a['document_id'])->sum('amount'), 2);
            $outstanding = round($charge - $already, 2);
            if ((float) $a['amount'] > $outstanding + 0.009) {
                throw new InvalidArgumentException("Allocation of {$a['amount']} exceeds the invoice's outstanding {$outstanding}.");
            }
        }

        return DB::transaction(function () use ($paid, $paidWith, $customer, $branchId, $method, $amount, $allocations, $allocTotal, $reference, $date, $userId) {
            $receipt = CustomerReceipt::create([
                'receipt_number' => $this->sequences->next('receipt', $branchId),
                'customer_id' => $customer->id,
                'branch_id' => $branchId,
                'receipt_date' => $date ?? now()->toDateString(),
                'method' => $method,
                'amount' => $amount,
                'allocated' => $allocTotal,
                'reference' => $reference,
                'received_by' => $userId,
                'posted_at' => now(),
                'pay_way_id' => $paid['pay_way_id'], 'currency' => $paid['currency'], 'exchange_rate' => $paid['exchange_rate'], 'amount_fc' => $paid['amount_fc'],
            ]);

            foreach ($allocations as $a) {
                if ((float) $a['amount'] <= 0) {
                    continue;
                }
                $receipt->allocations()->create([
                    'document_id' => $a['document_id'],
                    'amount' => $a['amount'],
                ]);
            }

            OpenInvoices::mark(array_map(fn ($a) => (int) $a['document_id'], $allocations));

            $bankAccount = $paidWith['into'] ?? $paid['account'] ?? ($method === 'cash' ? Books::TILL : Books::BANK);
            $journal = $this->gl->post(
                journalType: 'receipt',
                date: $receipt->receipt_date,
                description: "Receipt {$receipt->receipt_number} — {$customer->name}",
                lines: [
                    ['account' => $bankAccount, 'debit' => $amount, 'credit' => 0, 'fc' => $paid['amount_fc'], 'description' => ucfirst($method).' received'],
                    ['account' => Books::DEBTORS, 'debit' => 0, 'credit' => $amount, 'description' => 'Debtors settlement'],
                ],
                reference: $receipt->receipt_number,
                sourceType: CustomerReceipt::class,
                sourceId: $receipt->id,
                branch: $branchId,
                userId: $userId,
                fromSubLedger: true,
            );

            $receipt->update(['gl_journal_id' => $journal->id]);

            app(PromiseService::class)->refresh($customer->id);

            return $receipt->fresh('allocations');
        });
    }

    /**
     * Aged debtors as at a date. Returns per-customer buckets plus totals.
     * Buckets: current, 30, 60, 90+ (days past due date).
     */
    public function ageing(string $asOf, int|array|null $branchId = null, ?int $customerId = null): array
    {
        $as = Carbon::parse($asOf);
        $today = Days::number($as->toDateString());
        $open = OpenInvoices::query($branchId, customer: $customerId)->get(['d.id', 'd.customer_id', 'd.document_number', 'd.document_date', 'o.charge', 'o.paid'])->groupBy('customer_id');
        $credits = $this->credits($customerId, $branchId);

        // Only customers with something open are read.
        $customers = Customer::where('is_walk_in', false)->whereIntegerInRaw('id', array_keys($open->all() + $credits))->orderBy('id')->toBase()->get(['id', 'name', 'customer_number', 'payment_terms_days']);

        $rows = [];
        $totals = ['current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'total' => 0.0];

        foreach ($customers as $customer) {
            $buckets = ['current' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0];

            foreach ($open[$customer->id] ?? [] as $inv) {
                $daysOverdue = $today - Days::number($inv->document_date) - (int) $customer->payment_terms_days;
                $amt = round((float) $inv->charge - (float) $inv->paid, 2);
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

            // Unapplied credits (unallocated receipts + account credit notes) net down current.
            $unapplied = $credits[$customer->id] ?? 0.0;
            $buckets['current'] = round($buckets['current'] - $unapplied, 2);

            $total = round(array_sum($buckets), 2);
            if (abs($total) < 0.005 && $unapplied < 0.005) {
                continue;
            }

            foreach (['current', 'b30', 'b60', 'b90'] as $k) {
                $buckets[$k] = round($buckets[$k], 2);
                $totals[$k] += $buckets[$k];
            }
            $totals['total'] += $total;

            $rows[] = array_merge([
                'customer_id' => $customer->id,
                'customer' => $customer->name,
                'customer_number' => $customer->customer_number,
                'total' => $total,
            ], $buckets);
        }

        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }

        return ['as_of' => $as->toDateString(), 'rows' => $rows, 'totals' => $totals];
    }

    /** Unallocated receipts + account-mode credit notes sitting on the account. */
    public function unappliedCredit(Customer $customer): float
    {
        return $this->credits($customer->id)[$customer->id] ?? 0.0;
    }

    /** @return array<int, float> by customer; who has none is not there */
    public function credits(?int $customerId, int|array|null $branch = null): array
    {
        $credits = [];
        foreach ([
            DB::table('customer_receipts')->selectRaw('customer_id, SUM(amount - allocated) as n'),
            DB::table('sales_documents')->where('document_type', 'credit_note')->where('status', 'posted')->where('credit_mode', 'account')->selectRaw('customer_id, SUM(total_incl) as n'),
        ] as $sum) {
            foreach ($sum->when($branch, fn ($q) => $q->whereIn('branch_id', (array) $branch))->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->groupBy('customer_id')->get() as $row) {
                $credits[$row->customer_id] = round(($credits[$row->customer_id] ?? 0) + (float) $row->n, 2);
            }
        }

        return array_filter($credits, fn ($n) => $n != 0.0);
    }
}

<?php

namespace App\Services;

use App\Exceptions\CreditLimitExceededException;
use App\Exceptions\CustomerOnHoldException;
use App\Exceptions\WorkshopException;
use App\Fiscal\FiscalDocuments;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Models\JobCardPart;
use App\Models\SalesDocument;
use App\Support\Books;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Workshop invoicing + job costing (Modules 4.8/4.6). Converts a completed job
 * into a tax invoice through the Sales/AR system. Warranty lines are excluded;
 * parts COGS was already booked at issue, so this recognises REVENUE only —
 * parts revenue to 4100, labour revenue to 4300.
 */
class WorkshopInvoiceService
{
    public function __construct(
        private readonly GlPostingService $gl,
        private readonly NumberSequenceService $sequences,
        private readonly PricingService $pricing,
        private readonly CarHistoryService $history,
        private readonly SettingsService $settings,
    ) {}

    /** What the customer will pay for this job today, VAT included. */
    public function total(JobCard $job): float
    {
        return $this->billable($job)['total'];
    }

    /** Labour and parts taken from stock; warranty work and returned parts are not charged. */
    private function billable(JobCard $job): array
    {
        return $job->no_charge_reason ? ['lines' => [], 'parts' => 0.0, 'labour' => 0.0, 'vat' => 0.0, 'total' => 0.0]
            : $this->sum($job, $job->parts->where('is_warranty', false)->where('status', 'issued'), $job->labours->where('is_warranty', false));
    }

    /**
     * The one way to work out money for work on a job: invoices and estimates alike.
     *
     * @param  Collection<int, JobCardPart>  $parts
     * @param  Collection<int, JobCardLabour>  $labours
     */
    public function sum(JobCard $job, Collection $parts, Collection $labours): array
    {
        $out = ['lines' => [], 'parts' => 0.0, 'labour' => 0.0, 'vat' => 0.0];
        foreach ($parts as $p) {
            $m = $this->pricing->lineMaths(['part_id' => $p->part_id, 'qty' => $p->qty, 'unit_price' => $p->unit_price] + ($p->amount_excl === null ? [] : ['fixed' => ['excl' => (float) $p->amount_excl, 'vat' => (float) $p->amount_vat]]));
            $out['lines'][] = ['type' => 'part', 'model' => $p, 'maths' => $m];
        }
        foreach ($labours as $l) {
            $m = $this->pricing->computeLine((float) $l->hours, (float) $l->rate, 0);
            $out['lines'][] = ['type' => 'labour', 'model' => $l, 'maths' => $m];
        }
        if (($small = $this->smallItems($job, $labours)) > 0) {
            $line = new JobCardLabour(['description' => 'Small items (rags, cleaner, cable ties)', 'hours' => 1, 'rate' => $small]);
            $out['lines'][] = ['type' => 'labour', 'model' => $line, 'maths' => $this->pricing->computeLine(1, $small, 0)];
        }
        foreach ($this->pricing->settle(array_column($out['lines'], 'maths')) as $i => $m) {
            $out['lines'][$i]['maths'] = $m;
            $out[$out['lines'][$i]['type'] === 'part' ? 'parts' : 'labour'] += $m['line_total_excl'];
            $out['vat'] += $m['vat_amount'];
        }

        return $out + ['total' => round($out['parts'] + $out['labour'] + $out['vat'], 2)];
    }

    /** Rags, cleaner and cable ties: a part of the labour instead of counting each one. A kit has its own price. */
    public function smallItems(JobCard $job, ?Collection $labours = null): float
    {
        $pct = (float) $this->settings->get('workshop.sundries_pct', $job->branch_id);
        if ($pct <= 0 || $job->no_charge_reason) {
            return 0.0;
        }
        $most = (float) $this->settings->get('workshop.sundries_max', $job->branch_id);
        $amount = round((float) ($labours ?? $job->labours->where('is_warranty', false))->whereNull('kit_id')->whereNull('outside_by')->sum('line_total') * $pct / 100, 2);

        return $most > 0 ? min($amount, $most) : $amount;
    }

    /**
     * @param  array  $payments  [['method'=>cash|card|eft|account, 'amount'=>, 'tendered'=>?, 'reference'=>?], …]
     *                           empty → fully on account (customer's terms).
     */
    public function invoiceJob(JobCard $job, array $payments = [], ?int $userId = null): SalesDocument
    {
        if ($job->status !== 'completed') {
            throw new InvalidArgumentException("Job {$job->job_number} must be completed before invoicing.");
        }
        if ($job->no_charge_reason) {
            throw new InvalidArgumentException('This job is free of charge. Close it without an invoice.');
        }
        if (! $job->customer_id) {
            throw new InvalidArgumentException('The job has no customer to invoice.');
        }

        $job->load('labours', 'parts', 'customer', 'billTo', 'vehicle');
        $customer = $job->billTo ?? $job->customer;
        if ($customer->needs_order_number && ! $job->order_number) {
            throw new WorkshopException("{$customer->name} wants an order number on the invoice. Fill it in under Who pays.", 'invoice');
        }

        ['lines' => $built, 'parts' => $partsExcl, 'labour' => $labourExcl, 'vat' => $vatTotal] = $this->billable($job);
        if ($built === []) {
            throw new InvalidArgumentException('There is nothing to charge for on this job yet.');
        }

        $subtotal = round($partsExcl + $labourExcl, 2);
        $total = round($subtotal + $vatTotal, 2);

        // The deposit comes off first; the rest is paid now or goes on account.
        $deposits = app(JobDepositService::class);
        $held = $deposits->held($job);
        if ($held > $total + 0.009) {
            throw new WorkshopException('The deposit is more than this invoice. Give the deposit back first, then take the right amount.', 'invoice');
        }
        if ($payments === [] && round($total - $held, 2) > 0) {
            $payments = [['method' => 'account', 'amount' => round($total - $held, 2)]];
        }
        $payments = [...$deposits->asPayment($job), ...$payments];
        $ways = app(PayWayService::class);
        $payments = $ways->read($payments, $job->branch_id);
        $paid = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $payments)), 2);
        if (abs($paid - $total) > 0.009) {
            throw new InvalidArgumentException(sprintf('Payments (%.2f) must equal the invoice total (%.2f).', $paid, $total));
        }

        $accountAmount = round(array_sum(array_map(fn ($p) => $p['method'] === 'account' ? (float) $p['amount'] : 0, $payments)), 2);
        if ($accountAmount > 0) {
            if ($customer->is_walk_in || $customer->type === 'cash') {
                throw new InvalidArgumentException('A cash customer cannot be invoiced on account.');
            }
            app(BusinessRules::class)->assertNotTooLate($customer);
            if ($customer->on_hold) {
                throw new CustomerOnHoldException($customer->name, $customer->hold_reason);
            }
            $balance = $customer->arBalance();
            if ($balance + $accountAmount > (float) $customer->credit_limit + 0.009) {
                throw new CreditLimitExceededException($customer->name, (float) $customer->credit_limit, $balance, $accountAmount);
            }
        }

        return DB::transaction(function () use ($deposits, $held, $ways, $job, $customer, $built, $payments, $subtotal, $partsExcl, $labourExcl, $vatTotal, $total, $accountAmount, $userId) {
            $invoice = SalesDocument::create($ways->documentCurrency($payments) + [
                'document_number' => $this->sequences->next('invoice', $job->branch_id),
                'document_type' => 'invoice',
                'status' => 'posted',
                'customer_id' => $customer->id,
                'vehicle_id' => $job->vehicle_id,
                'order_number' => $job->order_number,
                'branch_id' => $job->branch_id,
                'salesperson_id' => $userId,
                'document_date' => now()->toDateString(),
                'subtotal_excl' => $subtotal,
                'vat_amount' => $vatTotal,
                'total_incl' => $total,
                'notes' => "Workshop job {$job->job_number}".($job->vehicle ? ' — '.$job->vehicle->label() : ''),
                'posted_at' => now(),
            ]);

            foreach ($built as $b) {
                $m = $b['maths'];
                if ($b['type'] === 'part') {
                    $invoice->lines()->create([
                        'part_id' => $b['model']->part_id,
                        'line_type' => 'part',
                        'description' => $b['model']->description,
                        'qty' => $b['model']->qty,
                        'unit_price' => $b['model']->unit_price,
                        'vat_rate' => $m['vat_rate'], 'vat_type' => $m['vat_type'], 'vat_amount' => $m['vat_amount'],
                        'line_total_excl' => $m['line_total_excl'], 'line_total_incl' => $m['line_total_incl'],
                        'unit_cost' => $b['model']->unit_cost,
                    ] + $b['model']->only('kit_id', 'kit_ref', 'kit_name', 'kit_swapped'));
                } else {
                    $invoice->lines()->create([
                        'part_id' => null,
                        'line_type' => 'labour',
                        'labour_code' => $b['model']->labourCode?->code,
                        'description' => $b['model']->description,
                        'qty' => $b['model']->hours,
                        'unit_price' => $b['model']->rate,
                        'vat_rate' => $m['vat_rate'], 'vat_amount' => $m['vat_amount'],
                        'line_total_excl' => $m['line_total_excl'], 'line_total_incl' => $m['line_total_incl'],
                    ] + $b['model']->only('kit_id', 'kit_ref', 'kit_name'));
                }
            }
            // The old battery or starter stays here when we fit the new one: no deposit, but we hold the unit.
            $units = app(ExchangeDepositService::class);
            $units->hold($invoice, array_map(fn ($l) => $l + ['old_unit_in' => true], $units->onLines(
                collect($built)->where('type', 'part')->map(fn ($b) => ['part_id' => $b['model']->part_id, 'qty' => (float) $b['model']->qty])->values()->all())));

            foreach ($payments as $payment) {
                $invoice->payments()->create($ways->columns($payment) + ['received_by' => $userId]);
            }

            // Revenue-only GL (COGS was booked at part issue).
            $glLines = $ways->ledger($payments, 'Cash', 'Card/EFT');
            if ($accountAmount > 0) {
                $glLines[] = ['account' => Books::DEBTORS, 'debit' => $accountAmount, 'credit' => 0, 'description' => 'On account'];
            }
            if ($held > 0) {
                $glLines[] = ['account' => Books::ORDER_DEPOSITS, 'debit' => $held, 'credit' => 0, 'description' => 'Deposit paid before'];
                $deposits->used($job);
            }
            if ($partsExcl > 0.005) {
                $glLines[] = ['account' => Books::PARTS_SALES, 'debit' => 0, 'credit' => round($partsExcl, 2), 'description' => 'Parts revenue'];
            }
            if ($labourExcl > 0.005) {
                $glLines[] = ['account' => Books::LABOUR_SALES, 'debit' => 0, 'credit' => round($labourExcl, 2), 'description' => 'Labour revenue'];
            }
            if ($vatTotal > 0.005) {
                $glLines[] = ['account' => Books::VAT_OUTPUT, 'debit' => 0, 'credit' => $vatTotal, 'description' => 'VAT output'];
            }

            $journal = $this->gl->post(
                journalType: 'sales',
                date: now(),
                description: "Workshop invoice {$invoice->document_number} — {$job->job_number}",
                lines: $glLines,
                reference: $invoice->document_number,
                sourceType: SalesDocument::class,
                sourceId: $invoice->id,
                branch: $job->branch_id,
                userId: $userId,
                fromSubLedger: true,
            );

            $invoice->update(['gl_journal_id' => $journal->id]);

            $job->update([
                'status' => 'invoiced',
                'sales_document_id' => $invoice->id,
                'invoiced_at' => now(),
            ]);

            $this->history->finished($job);

            app(ExceptionAlerts::class)->sold($invoice);
            app(FiscalDocuments::class)->seal($invoice);

            return $invoice->fresh(['lines', 'payments']);
        });
    }
}

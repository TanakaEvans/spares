<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\SalesDocument;
use App\Models\SalesPayment;
use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Collection;

/** A customer's statement: everything on their account and what is left. Of the whole company, all its branches. */
class StatementService
{
    public function __construct(private readonly DocumentPdfService $pdf, private readonly ArReceiptService $ar, private readonly Companies $companies) {}

    public function pdf(Customer $customer): PDF
    {
        $lines = $this->rows($customer);

        return $this->pdf->render('print.customer-statement', [
            'customer' => $customer,
            'lines' => $lines,
            'closing' => round((float) ($lines->last()['balance'] ?? 0), 2),
            'ageing' => $this->ar->ageing(now()->toDateString(), $this->companies->branchesOnScreen(), $customer->id)['rows'][0]
                ?? ['current' => 0, 'b30' => 0, 'b60' => 0, 'b90' => 0, 'total' => round((float) ($lines->last()['balance'] ?? 0), 2)],
        ], $this->companies->many() ? app(BranchContext::class)->current() : null);
    }

    /** @return Collection<int,array<string,mixed>> */
    public function rows(Customer $customer): Collection
    {
        $branches = $this->companies->branchesOnScreen();
        $here = fn ($q) => $q->when($branches, fn ($x) => $x->whereIn('branch_id', $branches));

        // On-account charges (debits).
        $charges = SalesPayment::where('method', 'account')
            ->whereHas('document', fn ($q) => $here($q)->where('customer_id', $customer->id)
                ->where('document_type', 'invoice')->where('status', 'posted'))
            ->with('document:id,document_number,document_date')
            ->get()
            ->map(fn (SalesPayment $p) => [
                'date' => $p->document->document_date,
                'ref' => $p->document->document_number,
                'detail' => 'Invoice',
                'debit' => (float) $p->amount,
                'credit' => 0.0,
            ]);

        // Account-mode credit notes (credits). A statement is of the whole company.
        $credits = SalesDocument::where('customer_id', $customer->id)->tap($here)
            ->where('document_type', 'credit_note')->where('status', 'posted')
            ->where('credit_mode', 'account')->get()
            ->map(fn (SalesDocument $d) => [
                'date' => $d->document_date, 'ref' => $d->document_number,
                'detail' => 'Credit note', 'debit' => 0.0, 'credit' => (float) $d->total_incl,
            ]);

        // Receipts (credits).
        $receipts = CustomerReceipt::where('customer_id', $customer->id)->tap($here)->get()
            ->map(fn (CustomerReceipt $r) => [
                'date' => $r->receipt_date, 'ref' => $r->receipt_number,
                'detail' => 'Receipt ('.$r->method.')', 'debit' => 0.0, 'credit' => (float) $r->amount,
            ]);

        $rows = $charges->concat($credits)->concat($receipts)
            ->sortBy(fn ($r) => $r['date']->timestamp)->values();

        $balance = 0.0;

        return $rows->map(function ($r) use (&$balance) {
            $balance = round($balance + $r['debit'] - $r['credit'], 2);

            return array_merge($r, ['date' => $r['date']->format('d M Y'), 'balance' => $balance]);
        });
    }
}

<?php

namespace App\Services;

use App\Fiscal\FiscalDocuments;
use App\Fiscal\FiscalPaper;
use App\Models\Customer;
use App\Models\JobCardEstimate;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use Barryvdh\DomPDF\PDF;
use Illuminate\Database\Eloquent\Model;

/** The A4 paper of every document that goes to somebody: the same one from the print button, an email or a link. */
class DocumentPaper
{
    /** kind => name for people, and the permission somebody needs to send it */
    public const KINDS = [
        'invoice' => ['Invoice', 'sales.invoices.print'],
        'quote' => ['Quote', 'sales.quotes.print'],
        'credit' => ['Credit note', 'sales.credit-notes.print'],
        'statement' => ['Statement', 'customers.statement'],
        'order' => ['Order', 'purchasing.orders.print'],
        'estimate' => ['Estimate', 'workshop.estimates.send'],
    ];

    private const SALES = ['invoice' => 'invoice', 'quote' => 'quotation', 'credit' => 'credit_note'];

    public function __construct(private readonly DocumentPdfService $pdf, private readonly SettingsService $settings, private readonly FiscalDocuments $fiscal) {}

    public function find(string $kind, int $id): ?Model
    {
        return match ($kind) {
            'statement' => Customer::where('is_walk_in', false)->find($id),
            'order' => PurchaseOrder::where('status', '!=', 'draft')->find($id),
            'estimate' => JobCardEstimate::whereHas('jobCard')->find($id),
            default => SalesDocument::where('document_type', self::SALES[$kind])->find($id),
        };
    }

    public function number(string $kind, Model $of): string
    {
        return match ($kind) {
            'statement' => "statement-{$of->customer_number}", 'order' => $of->po_number, 'estimate' => $of->number, default => $of->document_number,
        };
    }

    public function pdf(string $kind, Model $of): PDF
    {
        return match ($kind) {
            'statement' => app(StatementService::class)->pdf($of),
            'order' => $this->pdf->render('print.purchase-order', ['order' => $of->load('supplier', 'lines.part', 'branch')], $of->branch_id),
            'estimate' => $this->estimate($of),
            'quote' => $this->pdf->render('print.sales-quote', ['quote' => $of->load('customer', 'branch', 'lines.part'), 'footerText' => $this->settings->get('documents.quote_terms_text', $of->branch_id)], $of->branch_id),
            'invoice' => $this->sale($of->load('customer', 'branch', 'lines.part', 'payments', 'salesperson'), 'print.sales-invoice', 'invoice'),
            'credit' => $this->sale($of->load('customer', 'branch', 'lines.part', 'parent', 'payments'), 'print.sales-credit-note', 'creditNote'),
        };
    }

    private function sale(SalesDocument $doc, string $view, string $as): PDF
    {
        return ($receipt = $this->fiscal->of($doc->id))
            ? $this->pdf->render('print.fiscal-invoice', ['f' => app(FiscalPaper::class)->receipt($receipt), 'doc' => $doc], $doc->branch_id)
            : $this->pdf->render($view, [$as => $doc], $doc->branch_id);
    }

    private function estimate(JobCardEstimate $estimate): PDF
    {
        $job = $estimate->jobCard->load('customer', 'vehicle.make', 'vehicle.model');

        return $this->pdf->render('print.job-estimate', ['estimate' => $estimate, 'job' => $job, 'sum' => app(EstimateService::class)->sum($estimate),
            'footerText' => $this->settings->get('workshop.estimate_terms_text', $job->branch_id)], $job->branch_id);
    }
}

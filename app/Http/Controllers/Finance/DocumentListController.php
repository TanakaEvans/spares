<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\SalesDocument;
use App\Services\WorkshopQueues;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Invoices and credit notes as the books see them: of the counter and the workshop together. They are made in Sell and Workshop. */
class DocumentListController extends Controller
{
    public function invoices(Request $request, WorkshopQueues $queues): Response|\Symfony\Component\HttpFoundation\Response
    {
        $show = in_array($request->query('show'), ['unpaid', 'workshop'], true) ? $request->query('show') : null;
        $unpaid = fn ($q) => $q->selectRaw('p.document_id')->from('sales_payments as p')->where('p.method', 'account')->where('p.settled', false);

        return ListPage::show($request, 'finance', [
            ListPage::col('date', 'Day', 'date', sort: 'document_date'), ListPage::col('invoice_number', 'Invoice', link: 'invoice', sort: 'document_number'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('job_number', 'Job', link: 'job'), ListPage::col('total', 'Total', 'money', sort: 'total_incl'), ListPage::col('owing', 'Still to pay', 'money'),
        ], SalesDocument::seen()->where('document_type', 'invoice')->where('status', 'posted')->with('customer:id,name')->when($show === 'unpaid', fn ($q) => $q->whereIn('id', $unpaid))->when($show === 'workshop', fn ($q) => $q->whereIn('id', JobCard::whereNotNull('sales_document_id')->select('sales_document_id'))), [
            'map' => function (SalesDocument $d) use ($queues) {
                $job = JobCard::where('sales_document_id', $d->id)->first(['id', 'job_number']);

                return ['id' => $d->id, 'date' => $d->document_date->toDateString(), 'invoice_number' => $d->document_number, 'invoice_number_id' => $d->id, 'customer' => $d->customer?->name, 'customer_id' => $d->customer_id,
                    'job_number' => $job?->job_number, 'job_number_id' => $job?->id, 'total' => (float) $d->total_incl, 'owing' => $queues->owing([$d->id])[$d->id] ?? 0.0];
            },
            'searchable' => ['document_number', 'customer.name'], 'search' => 'Invoice or customer…', 'date' => 'document_date', 'sort' => ['document_date' => 'desc', 'id' => 'desc'],
            'filters' => ['show' => $show], 'pick' => ['key' => 'show', 'label' => 'All invoices', 'options' => ['unpaid' => 'Not fully paid', 'workshop' => 'From the workshop']], 'empty' => 'No invoices here.',
        ]);
    }

    public function creditNotes(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'finance', [
            ListPage::col('date', 'Day', 'date', sort: 'document_date'), ListPage::col('note_number', 'Credit note', link: 'credit_note', sort: 'document_number'), ListPage::col('customer', 'Customer', link: 'customer'), ListPage::col('invoice_number', 'For invoice', link: 'invoice'), ListPage::col('how', 'Given back'), ListPage::col('reason', 'Why'), ListPage::col('total', 'Total', 'money', sort: 'total_incl'),
        ], SalesDocument::seen()->where('document_type', 'credit_note')->where('status', 'posted')->with('customer:id,name', 'parent:id,document_number'), [
            'map' => fn (SalesDocument $d) => ['id' => $d->id, 'date' => $d->document_date->toDateString(), 'note_number' => $d->document_number, 'note_number_id' => $d->id, 'customer' => $d->customer?->name, 'customer_id' => $d->customer_id, 'invoice_number' => $d->parent?->document_number, 'invoice_number_id' => $d->parent_id,
                'how' => $d->credit_mode === 'account' ? 'On the account' : ucfirst(str_replace('_', ' ', (string) $d->credit_mode)), 'reason' => $d->reason, 'total' => (float) $d->total_incl],
            'searchable' => ['document_number', 'customer.name'], 'search' => 'Number or customer…', 'date' => 'document_date', 'sort' => ['document_date' => 'desc', 'id' => 'desc'], 'empty' => 'No credit notes.',
        ]);
    }
}

<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Platform\Models\Business;
use App\Platform\Models\PlatformBankLine;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\PlatformPayment;
use App\Platform\Models\Subscription;
use App\Platform\Services\BillingService;
use App\Platform\Services\PlatformAudit;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Our invoices, payments and bank transfers. */
class MoneyController extends Controller
{
    public function __construct(private readonly BillingService $billing, private readonly PlatformAudit $audit) {}

    public static function row(PlatformInvoice $i): array
    {
        return ['id' => $i->id, 'number' => $i->number, 'kind' => $i->kind, 'status' => $i->status === 'open' && $i->due_on->lt(today()) ? 'overdue' : $i->status,
            'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on->toDateString(), 'total' => $i->total, 'owing' => $i->owing()];
    }

    public function index(Request $request): Response
    {
        $show = $request->string('show')->toString() ?: 'open';
        $names = Business::pluck('name', 'id');
        $invoices = PlatformInvoice::when($show === 'open', fn ($q) => $q->where('status', 'open')->where('kind', 'invoice')->orderBy('due_on'), fn ($q) => $q->latest('id'))->limit(300)->get()
            ->map(fn ($i) => self::row($i) + ['business_id' => $i->business_id, 'business' => $names[$i->business_id] ?? $i->buyer['name'] ?? '(deleted)']);
        $months = PlatformPayment::where('received_on', '>=', now()->subMonths(11)->startOfMonth())->get(['received_on', 'amount'])
            ->groupBy(fn ($p) => $p->received_on->format('Y-m'))->map(fn ($g) => round($g->sum('amount'), 2))->sortKeysDesc();

        return Inertia::render('Money', [
            'show' => $show, 'invoices' => $invoices, 'months' => $months,
            'lines' => PlatformBankLine::where('status', 'new')->orderBy('on_date')->get(),
            'payments' => PlatformPayment::latest('id')->limit(50)->get()->map(fn ($p) => $p->only('id', 'method', 'amount', 'reference', 'business_id') + ['on' => $p->received_on->toDateString(), 'business' => $names[$p->business_id] ?? '(deleted)']),
            'businesses' => Subscription::pluck('business_id')->map(fn ($id) => ['id' => $id, 'name' => ($names[$id] ?? $id).' · '.BillingService::reference($id)])->sortBy('name')->values(),
        ]);
    }

    public function pdf(PlatformInvoice $invoice): \Symfony\Component\HttpFoundation\Response
    {
        return $this->billing->pdf($invoice)->stream("{$invoice->number}.pdf");
    }

    public function credit(Request $request, PlatformInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $note = $this->billing->credit($invoice, $data['reason']);
        $this->audit->record('invoice.credited', $invoice->business_id, $data['reason'], ['invoice' => $invoice->number], ['credit_note' => $note->number]);

        return back()->with('success', "Credited with {$note->number}.");
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate(['business_id' => ['required', Rule::exists('central.subscriptions', 'business_id')], 'amount' => ['required', 'numeric', 'gt:0'],
            'received_on' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:150'], 'reason' => ['required', 'string', 'max:500']]);
        $this->billing->pay($data['business_id'], (float) $data['amount'], 'other', ['received_on' => $data['received_on'], 'reference' => $data['reference'] ?? null]);
        $this->audit->record('payment.entered', $data['business_id'], $data['reason'], null, ['amount' => $data['amount']]);

        return back()->with('success', 'Payment saved.');
    }

    /** A bank statement saved as CSV with columns date, description and amount (or credit). */
    public function statement(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt']]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $rows = [];
        $at = null;
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $clean = array_map(fn ($c) => strtolower(trim((string) $c, " \t\n\r\0\x0B\xEF\xBB\xBF")), $cells);
            if ($at === null) {
                $find = fn (array $names) => collect($clean)->search(fn ($c) => in_array($c, $names, true));
                $found = [$find(['date', 'transaction date', 'posting date']), $find(['description', 'details', 'reference', 'narrative']), $find(['amount', 'credit', 'credits', 'money in'])];
                $at = in_array(false, $found, true) ? null : $found;

                continue;
            }
            try {
                $date = preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($cells[$at[0]]), $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : trim($cells[$at[0]]);
                $date = \Carbon\CarbonImmutable::parse($date)->toDateString();
            } catch (\Throwable) {
                continue; // a total or an empty line
            }
            $rows[] = ['date' => $date, 'description' => trim($cells[$at[1]] ?? ''), 'amount' => round((float) preg_replace('/[^0-9.\-]/', '', $cells[$at[2]] ?? ''), 2)];
        }
        fclose($handle);
        if ($at === null) {
            return back()->with('error', 'The file needs the columns Date, Description and Amount in its first rows.');
        }
        $count = $this->billing->loadStatement($rows);

        return back()->with('success', "{$count['new']} new payments, {$count['known']} loaded before.");
    }

    public function match(Request $request, PlatformBankLine $line): RedirectResponse
    {
        $data = $request->validate(['business_id' => ['nullable', Rule::exists('central.subscriptions', 'business_id')]]);
        if (! $data['business_id']) {
            $line->update(['status' => 'ignored']);
            $this->audit->record('bank_line.ignored', null, $line->description);

            return back()->with('success', 'Left out.');
        }
        $this->billing->useBankLine($line, $data['business_id']);
        $this->audit->record('payment.matched', $data['business_id'], null, null, ['bank_line' => $line->id, 'amount' => $line->amount]);

        return back()->with('success', 'Payment booked.');
    }

    /** For our accountant. */
    public function export(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date']]);
        $rows = PlatformInvoice::whereBetween('issued_on', [$data['from'].' 00:00:00', $data['to'].' 23:59:59'])->orderBy('id')->get()
            ->map(fn ($i) => [$i->number, $i->kind, $i->issued_on->toDateString(), $i->buyer['name'] ?? '', ...array_map(fn ($n) => ($i->kind === 'credit' ? -1 : 1) * $n, [$i->subtotal, $i->vat, $i->total]), $i->status]);
        $out = fopen('php://temp', 'r+');
        foreach ([['Number', 'Kind', 'Date', 'Customer', 'Before VAT', 'VAT', 'Total', 'Status'], ...$rows] as $row) {
            fputcsv($out, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'{$c}" : $c, $row), ',', '"', '');
        }
        rewind($out);

        return response(stream_get_contents($out), 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"sparespro-invoices-{$data['from']}-{$data['to']}.csv\""]);
    }
}

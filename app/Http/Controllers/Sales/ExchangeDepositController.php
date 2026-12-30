<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\ExchangeDeposit;
use App\Services\ExchangeDepositService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExchangeDepositController extends Controller
{
    public function __construct(private readonly ExchangeDepositService $deposits) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $row = fn (ExchangeDeposit $d) => [
            'id' => $d->id, 'invoice_id' => $d->invoice_id, 'invoice' => $d->invoice?->document_number, 'date' => $d->created_at->toDateString(), 'customer_id' => $d->customer_id, 'customer' => $d->customer?->name,
            'on_account' => $d->customer && ! $d->customer->is_walk_in && $d->customer->type !== 'cash', 'part_id' => $d->part_id, 'part_number' => $d->part?->part_number, 'description' => $d->part?->description,
            'qty' => (float) $d->qty, 'amount' => (float) $d->amount, 'may_keep' => $d->status === 'held' && ! $this->deposits->tooEarly($d), 'unit_in_on' => $d->unit_in_on?->toDateString(), 'branch_id' => $d->branch_id, 'branch' => $d->branch?->name,
        ];
        $base = fn () => ExchangeDeposit::seen()->with('invoice:id,document_number', 'customer', 'part:id,part_number,description', 'branch:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($x) => $x->whereHas('invoice', fn ($i) => $i->where('document_number', 'like', "%{$search}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))->orWhereHas('part', fn ($p) => $p->where('part_number', 'like', "%{$search}%"))));

        return Inertia::render('Sales/ExchangeDeposits', [
            'held' => $base()->where('status', 'held')->oldest('id')->limit(300)->get()->map($row),
            'units' => $base()->whereNotNull('unit_in_on')->whereNull('unit_out_on')->oldest('unit_in_on')->limit(300)->get()->map($row),
            'total' => round((float) ExchangeDeposit::seen()->where('status', 'held')->sum('amount'), 2),
            'filters' => ['search' => $search],
        ]);
    }

    public function giveBack(Request $request, ExchangeDeposit $deposit): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:refund_cash,account']]);

        return $this->attempt(fn () => $this->deposits->giveBack($deposit, $data['mode'], $request->user()->id)->document_number,
            $data['mode'] === 'refund_cash' ? 'Give the customer the cash. The paper is :result.' : 'Taken off the customer’s account. The paper is :result.');
    }

    public function keep(Request $request, ExchangeDeposit $deposit): RedirectResponse
    {
        return $this->attempt(fn () => $this->deposits->keep($deposit, $request->user()->id), 'The deposit now counts as income.');
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'], 'to' => ['required', 'string', 'max:150'],
            'money' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'into' => ['nullable', 'in:cash,bank']], ['ids.required' => 'Tick the old units first.', 'to.required' => 'Type who takes them.']);

        return $this->attempt(fn () => $this->deposits->sendOff(ExchangeDeposit::seen()->whereIn('id', $data['ids'])->get(), $data['to'], (float) ($data['money'] ?? 0), $data['into'] ?? 'cash', $request->user()->id), 'The old units are off the list.');
    }

    private function attempt(\Closure $work, string $done): RedirectResponse
    {
        try {
            $result = $work();
        } catch (DomainException $e) {
            return back()->withErrors(['deposit' => $e->userMessage()]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['deposit' => $e->getMessage()]);
        }

        return back()->with('success', str_replace(':result', (string) $result, $done));
    }
}

<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\DeliveryRun;
use App\Models\Part;
use App\Models\StockLevel;
use App\Models\StockTransferLine;
use App\Services\BranchContext;
use App\Services\DocumentPdfService;
use App\Services\HeadOffice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Top up the branches from the store (docs/modules/01-inventory-management/1.13-head-office.md). */
class TopUpController extends Controller
{
    public function __construct(private readonly HeadOffice $office) {}

    public function index(Request $request, BranchContext $context): Response
    {
        $stores = $this->office->stores()->whereIn('id', $context->reachable() ?? $this->office->stores()->modelKeys())->values();
        $store = $stores->firstWhere('id', $request->integer('branch_id')) ?? $stores->firstWhere('id', $context->current()->id) ?? $stores->first();
        $share = $store ? $this->office->share($store) : collect();
        $parts = Part::whereIn('id', $share->pluck('part')->unique())->get(['id', 'part_number', 'description'])->keyBy('id');

        return Inertia::render('Inventory/TopUp/Index', [
            'stores' => $stores->map->only('id', 'name'), 'store' => $store?->only('id', 'name'),
            'needs' => $store ? $this->office->suppliedBy($store)->map(fn (Branch $b) => $b->only('id', 'name') + ['rows' => $share->where('branch', $b->id)->sortBy(fn ($r) => $parts[$r['part']]->part_number)->values()
                ->map(fn ($r) => $r + ['number' => $parts[$r['part']]->part_number, 'words' => $parts[$r['part']]->description])])->values() : [],
            'runs' => DeliveryRun::seen()->with('branch:id,name', 'moves.toBranch:id,name')->latest('id')->limit(15)->get()->map(fn (DeliveryRun $r) => ['id' => $r->id, 'status' => $r->status, 'from' => $r->branch->name, 'to' => $r->moves->where('status', '!=', 'cancelled')->pluck('toBranch.name')->join(', '),
                'driver' => $r->driver, 'on' => ($r->left_at ?? $r->created_at)->toIso8601String()]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', Rule::exists('branches', 'id')->where('status', 'active')], 'driver' => ['nullable', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:5000'], 'lines.*.branch_id' => ['required', 'integer'], 'lines.*.part_id' => ['required', 'integer', 'exists:parts,id'], 'lines.*.qty' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ], ['lines.required' => 'Tick at least one branch.']);
        $run = $this->office->makeRun(Branch::findOrFail($data['branch_id']), $data['lines'], $data['driver'] ?? null, $data['notes'] ?? null, $request->user()->id);

        return redirect()->route('inventory.top-up.show', $run)->with('success', 'The delivery is ready to pick. Print the pick list.');
    }

    public function show(DeliveryRun $run): Response
    {
        return Inertia::render('Inventory/TopUp/Show', [
            'run' => ['id' => $run->id, 'status' => $run->status, 'driver' => $run->driver, 'notes' => $run->notes, 'from' => $run->branch->only('id', 'name'), 'made_by' => $run->createdBy?->name, 'made_at' => $run->created_at->toIso8601String(), 'left_at' => $run->left_at?->toIso8601String()],
            'moves' => $run->moves()->where('status', '!=', 'cancelled')->with('toBranch:id,name', 'lines.part:id,part_number,description')->get()->map(fn ($t) => ['id' => $t->id, 'number' => $t->transfer_number, 'status' => $t->status, 'to' => $t->toBranch->only('id', 'name'),
                'lines' => $t->lines->sortBy('part.part_number')->values()->map(fn ($l) => ['id' => $l->id, 'part_id' => $l->part_id, 'number' => $l->part->part_number, 'words' => $l->part->description, 'qty' => (float) $l->qty])]),
        ]);
    }

    public function change(Request $request, DeliveryRun $run, StockTransferLine $line): RedirectResponse
    {
        $this->office->change($run, $line, (float) $request->validate(['qty' => ['required', 'numeric', 'min:0', 'max:9999999']])['qty']);

        return back()->with('success', 'Changed.');
    }

    public function leave(Request $request, DeliveryRun $run): RedirectResponse
    {
        $this->office->leave($run, $request->user()->id);

        return back()->with('success', 'It is on the way. Each branch presses Receive when it arrives.');
    }

    public function cancel(DeliveryRun $run): RedirectResponse
    {
        $this->office->cancel($run);

        return redirect()->route('inventory.top-up.index')->with('success', 'Cancelled. Nothing left the shelf.');
    }

    /** The pick list by shelf, and after it what each branch gets, to sign. */
    public function print(DeliveryRun $run, DocumentPdfService $pdf): HttpResponse
    {
        $moves = $run->moves()->where('status', '!=', 'cancelled')->with('toBranch:id,name', 'lines.part:id,part_number,description')->get();
        $lines = $moves->flatMap(fn ($t) => $t->lines->map(fn ($l) => ['to' => $t->toBranch->name, 'part' => $l->part, 'qty' => (float) $l->qty]));
        $levels = StockLevel::where('branch_id', $run->branch_id)->whereIn('part_id', $lines->pluck('part.id'))->with('binLocation:id,code')->get()->keyBy('part_id');
        $pick = $lines->groupBy('part.id')->map(fn (Collection $rows, int $part) => ['shelf' => $levels->get($part)?->binLocation?->code ?? '', 'part' => $rows[0]['part'], 'qty' => $rows->sum('qty'), 'for' => $rows->map(fn ($r) => "{$r['qty']} {$r['to']}")->join(', ')])
            ->sortBy([['shelf', 'asc'], ['part.part_number', 'asc']])->values();

        return $pdf->render('print.delivery-run', compact('run', 'moves', 'pick'), $run->branch)->stream("delivery-{$run->id}.pdf");
    }
}

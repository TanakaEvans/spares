<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
use App\Services\ApprovalList;
use App\Services\ApprovalService;
use App\Services\BranchContext;
use App\Services\BranchNeeds;
use App\Services\DocumentPdfService;
use App\Services\FeatureService;
use App\Services\RequisitionList;
use App\Services\RequisitionService;
use App\Support\ListPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff ask for parts to be bought (docs/product/18-purchase-requisitions.md). */
class PurchaseRequisitionController extends Controller
{
    private const VIEWS = ['order' => 'To order', 'waiting' => 'Waiting for approval', 'ordered' => 'Ordered, still to come', 'done' => 'Done', 'all' => 'All requisitions'];

    public function __construct(private readonly RequisitionService $requisitions, private readonly BranchContext $branches, private readonly FeatureService $features) {}

    public function index(Request $request, RequisitionList $list): Response|\Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $all = PurchaseRequisition::seesAll($user);
        $first = $all ? 'order' : 'all'; // who asked wants to see how far it is; the buyer what to do
        $show = array_key_exists((string) $request->query('show'), self::VIEWS) ? $request->query('show') : $first;
        $may = fn (string $route) => $user->hasRouteAccess($route) && $this->features->routeOpen($route, $this->branches->forFeatures());
        $rows = match ($show) {
            'order' => $list->toOrder($user),
            'ordered' => $list->onOrder($user),
            default => PurchaseRequisition::seen()->for($user)->with(['requestedBy:id,name', 'branch:id,name', 'lines' => fn ($q) => $q->progress()->with('part:id,part_number')])
                ->when($show === 'waiting', fn ($q) => $q->where('status', 'waiting'))->when($show === 'done', fn ($q) => $q->done()),
        };
        $papers = ! in_array($show, ['order', 'ordered'], true);

        return ListPage::show($request, 'purchasing', $papers ? [
            ListPage::col('number', 'Requisition', link: 'requisition', sort: 'number'), ListPage::col('date', 'Date', 'date', sort: 'created_at'), ListPage::col('by', 'Asked by'), ListPage::col('parts', 'Parts'), ListPage::col('purpose', 'What for'),
            ListPage::col('needed', 'Needed by', 'date', sort: 'needed_by'), ListPage::col('estimated_total', 'About', 'money'), ListPage::col('branch', 'Branch'), ListPage::col('status', 'Status', 'status'),
        ] : $list->columns($show === 'ordered'), $rows, array_filter([
            'map' => $papers ? fn (PurchaseRequisition $r) => ['id' => $r->id, 'number' => $r->number, 'number_id' => $r->id, 'date' => $r->created_at->toDateString(), 'by' => $r->requestedBy?->name.($r->urgent ? ' · urgent' : ''),
                'parts' => $r->lines->take(3)->map(fn ($l) => $l->part?->part_number)->join(', ').($r->lines->count() > 3 ? ' +'.($r->lines->count() - 3) : ''), 'purpose' => $r->purpose,
                'needed' => $r->needed_by?->toDateString(), 'estimated_total' => $r->estimated_total === null ? null : (float) $r->estimated_total, 'branch' => $r->branch?->name, 'status' => $r->state()] : null,
            'searchable' => $papers ? ['number', 'purpose', 'requestedBy.name', 'parts.part_number'] : null, 'search' => $papers ? 'Number, part, or who asked…' : null, 'date' => $papers ? 'created_at' : null, 'sort' => $papers ? ['created_at' => 'desc'] : null,
        ]) + [
            'filters' => ['show' => $show === $first ? null : $show], 'pick' => ['key' => 'show', 'label' => $all ? self::VIEWS['order'] : 'All of mine', 'options' => array_diff_key(self::VIEWS, [$first => 1])],
            'buttons' => array_values(array_filter([
                $show === 'order' && $all && $rows->isNotEmpty() && $may('inventory.reorder.index') ? ['label' => 'Order these', 'route' => 'inventory.reorder.index'] : null,
                $may('purchasing.requisitions.create') ? ['label' => 'New requisition', 'route' => 'purchasing.requisitions.create', 'main' => true] : null,
            ])),
            'empty' => ['order' => 'Nobody waits for a part that is not ordered.', 'waiting' => 'Nothing waits for a yes.', 'ordered' => 'Nothing that somebody asked for is on order.', 'done' => 'Nothing is finished yet.', 'all' => 'Nobody asked for a part yet. Press New requisition.'][$show],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saved($request, null);
    }

    public function edit(Request $request, PurchaseRequisition $requisition): Response|RedirectResponse
    {
        $this->mine($request, $requisition);

        return $requisition->isEditable() ? $this->form($requisition) : redirect()->route('purchasing.requisitions.show', $requisition);
    }

    public function update(Request $request, PurchaseRequisition $requisition): RedirectResponse
    {
        $this->mine($request, $requisition);

        return $this->saved($request, $requisition);
    }

    public function show(Request $request, PurchaseRequisition $requisition): Response
    {
        $user = $request->user();
        $this->maySee($request, $requisition);
        $requisition->load(['requestedBy:id,name', 'decidedBy:id,name', 'branch:id,name', 'lines' => fn ($q) => $q->progress()->with('part:id,part_number,description', 'orderLines.purchaseOrder:id,po_number,status,expected_date')]);
        $mine = $requisition->requested_by === $user->id;
        $question = $requisition->status === 'waiting' ? ApprovalRequest::whereMorphedTo('subject', $requisition)->where('status', 'waiting')->latest('id')->first() : null;
        $open = $requisition->status === 'approved' && $requisition->lines->contains(fn (PurchaseRequisitionLine $l) => $l->toOrder() > 0);

        return Inertia::render('Purchasing/Requisitions/Show', [
            'requisition' => [
                ...$requisition->only('id', 'number', 'urgent', 'purpose', 'answer', 'branch_id'), 'state' => $requisition->state(), 'branch' => $requisition->branch?->name, 'by' => $requisition->requestedBy?->name, 'by_id' => $requisition->requested_by,
                'needed_by' => $requisition->needed_by?->toDateString(), 'made_at' => $requisition->created_at->toDateString(), 'sent_at' => $requisition->sent_at?->toIso8601String(), 'decided_at' => $requisition->decided_at?->toIso8601String(), 'decided_by' => $requisition->decidedBy?->name,
                'estimated_total' => $requisition->estimated_total === null ? null : (float) $requisition->estimated_total, 'rest_not_wanted' => $requisition->status === 'closed',
                'lines' => $requisition->lines->map(fn (PurchaseRequisitionLine $l) => [
                    'id' => $l->id, 'part_id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->part?->description, 'qty' => (float) $l->qty, 'ordered' => $l->ordered_qty, 'received' => $l->received_qty,
                    'estimated_cost' => $l->estimated_cost === null ? null : (float) $l->estimated_cost,
                    'orders' => $l->orderLines->map(fn ($o) => ['id' => $o->po_id, 'number' => $o->purchaseOrder->po_number, 'status' => $o->purchaseOrder->status, 'expected' => $o->purchaseOrder->expected_date?->toDateString()])->unique('id')->values(),
                ]),
            ],
            'may' => [
                'change' => $mine && $requisition->isEditable(), 'take_back' => $mine && $requisition->status === 'waiting',
                'order' => $open && PurchaseRequisition::seesAll($user), 'cancel' => $this->mayCancel($request, $requisition) && ($open || in_array($requisition->status, ['draft', 'declined', 'waiting'], true)),
            ],
            'question' => $question && app(ApprovalService::class)->mayDecide($user, $question) ? app(ApprovalList::class)->row($question->load('requestedBy:id,name', 'branch:id,name', 'answers.user:id,name', 'answers.forUser:id,name'), $user) : null, 'waits_for' => $question?->currentStep()['who'] ?? null,
        ]);
    }

    public function send(Request $request, PurchaseRequisition $requisition): RedirectResponse
    {
        $this->mine($request, $requisition);

        return back()->with('success', $this->said($this->requisitions->send($requisition, $request->user())));
    }

    public function takeBack(Request $request, PurchaseRequisition $requisition): RedirectResponse
    {
        $this->mine($request, $requisition);
        $this->requisitions->takeBack($requisition, $request->user());

        return back()->with('success', "{$requisition->number} is yours again. Change it and send it when it is right.");
    }

    public function cancel(Request $request, PurchaseRequisition $requisition): RedirectResponse
    {
        abort_unless($this->mayCancel($request, $requisition), 403);
        $done = $this->requisitions->cancel($requisition, $request->user());

        return back()->with('success', $done->status === 'closed' ? "The rest of {$done->number} is not ordered any more. What is on order still comes." : "{$done->number} is cancelled.");
    }

    public function print(Request $request, PurchaseRequisition $requisition, DocumentPdfService $pdf): HttpResponse
    {
        $this->maySee($request, $requisition);
        $requisition->load(['requestedBy:id,name', 'decidedBy:id,name', 'branch:id,name', 'lines' => fn ($q) => $q->progress()->with('part:id,part_number,description')]);

        return $pdf->render('print.purchase-requisition', ['requisition' => $requisition], $requisition->branch_id)->stream("{$requisition->number}.pdf");
    }

    public function partLookup(Request $request): JsonResponse
    {
        $words = trim((string) $request->query('q', ''));
        $branch = $request->integer('branch_id') ?: $this->branches->current()->id;

        return response()->json(['parts' => mb_strlen($words) < 2 ? [] : $this->requisitions->find($words, $branch)]);
    }

    private function form(?PurchaseRequisition $requisition): Response
    {
        $lines = [];
        if ($requisition) {
            $coming = app(BranchNeeds::class)->coming($requisition->branch_id);
            $asked = $this->requisitions->asked($requisition->branch_id, ['approved', 'waiting'], $requisition->id);
            $lines = $requisition->lines()->with('part:id,part_number,description')->get()->map(fn ($l) => ['part_id' => $l->part_id, 'part_number' => $l->part->part_number, 'description' => $l->part->description, 'qty' => (float) $l->qty] + $this->requisitions->known($l->part_id, $requisition->branch_id, $coming, $asked));
        }

        return Inertia::render('Purchasing/Requisitions/Form', [
            'requisition' => $requisition ? [...$requisition->only('id', 'number', 'branch_id', 'urgent', 'purpose', 'status', 'answer'), 'needed_by' => $requisition->needed_by?->toDateString()] : null,
            'lines' => $lines, 'branches' => $this->branches->choices(), 'branch' => $requisition?->branch_id ?? $this->branches->current()->id,
        ]);
    }

    private function saved(Request $request, ?PurchaseRequisition $requisition): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'], 'needed_by' => ['nullable', 'date', 'after_or_equal:today'], 'urgent' => ['sometimes', 'boolean'], 'purpose' => ['nullable', 'string', 'max:300'], 'send' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*.part_id' => ['required', Rule::exists('parts', 'id')], 'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ], ['lines.required' => 'Add at least one part.', 'lines.*.qty.*' => 'Type how many you need, more than 0.', 'needed_by.after_or_equal' => 'This day is over. Choose today or later.']);
        $saved = $this->requisitions->save($data, $request->user(), $requisition);
        $words = $request->boolean('send') ? $this->said($this->requisitions->send($saved, $request->user())) : "{$saved->number} is saved, but not sent yet.";

        return redirect()->route('purchasing.requisitions.show', $saved)->with('success', $words);
    }

    private function said(PurchaseRequisition $requisition): string
    {
        return $requisition->fresh()->status === 'approved' ? "{$requisition->number} is approved. It is on What to order now." : "{$requisition->number} is sent and waits for approval. You get a message.";
    }

    private function mine(Request $request, PurchaseRequisition $requisition): void
    {
        abort_unless($requisition->requested_by === $request->user()->id, 403);
    }

    private function mayCancel(Request $request, PurchaseRequisition $requisition): bool
    {
        return $requisition->requested_by === $request->user()->id || ($requisition->status !== 'draft' && PurchaseRequisition::seesAll($request->user()));
    }

    private function maySee(Request $request, PurchaseRequisition $requisition): void
    {
        abort_unless($requisition->requested_by === $request->user()->id || ($requisition->status !== 'draft' && (PurchaseRequisition::seesAll($request->user()) || $request->user()->mayUse('approve.requisitions'))), 403);
    }
}

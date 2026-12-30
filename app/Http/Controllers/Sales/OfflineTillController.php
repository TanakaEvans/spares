<?php

namespace App\Http\Controllers\Sales;

use App\Exceptions\OfflineTillException;
use App\Http\Controllers\Controller;
use App\Models\OfflineSale;
use App\Models\Till;
use App\Services\AuditLogService;
use App\Services\BranchContext;
use App\Services\OfflineTillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Selling without internet: which PCs may, what they need, and what they send back. */
class OfflineTillController extends Controller
{
    public function __construct(private readonly OfflineTillService $service, private readonly BranchContext $branches) {}

    public function index(): Response
    {
        return Inertia::render('Sales/Offline', [
            'branch' => $this->branches->current()->only(['id', 'name']),
            'tills' => Till::reachable()->with('branch:id,name')->orderByDesc('is_active')->orderBy('id')->get()
                ->map(fn (Till $t) => $t->only(['id', 'name', 'code', 'is_active', 'waiting']) + ['branch' => $t->branch?->name, 'seen' => $t->last_seen_at?->toIso8601String()]),
            'check' => OfflineSale::seen()->toCheck()->with(['till:id,name', 'document:id,document_number', 'seller:id,name'])->latest('sold_at')->limit(100)->get()
                ->map(fn (OfflineSale $s) => $s->only(['id', 'number', 'status', 'remarks']) + ['total' => (float) $s->total, 'at' => $s->sold_at->toIso8601String(), 'till' => $s->till?->name, 'seller' => $s->seller?->name,
                    'document' => $s->document?->only(['id', 'document_number'])]),
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        try {
            $new = $this->service->register($this->branches->current(), trim($data['name']), $request->user());
        } catch (OfflineTillException $e) {
            return response()->json(['message' => $e->userMessage()], 422);
        }

        return response()->json(['id' => $new['till']->id, 'secret' => $new['secret'], 'name' => $new['till']->name, 'code' => $new['till']->code]);
    }

    /** A till that was retired, sold or stolen gets no more copies. What it still sends is taken in. */
    public function stop(Request $request, Till $till, AuditLogService $audit): RedirectResponse
    {
        $this->mine($till->branch_id);
        $till->update(['is_active' => false]);
        $audit->record('sales.till_stopped', $till, before: ['waiting' => $till->waiting], userId: $request->user()->id, branchId: $till->branch_id);

        return back()->with('success', "{$till->name} can no longer sell without internet.");
    }

    public function data(Request $request): JsonResponse
    {
        $till = $this->till($request);
        abort_unless($till->is_active, 410, 'This till was stopped.');
        $after = max(0, $request->integer('after'));

        return response()->json(($after === 0 ? ['shop' => $this->service->shop($till)] : []) + $this->service->parts($till, $after));
    }

    /** Also the sign of life: a till calls this with an empty list. */
    public function send(Request $request): JsonResponse
    {
        $till = $this->till($request);
        $data = $request->validate(['sales' => ['present', 'array', 'max:20'], 'sales.*' => ['array'], 'waiting' => ['required', 'integer', 'min:0', 'max:100000']]);
        $results = array_map(fn (array $sale) => $this->service->receive($till, $sale, $request->user()), $data['sales']);
        $done = count(array_filter($results, fn ($r) => $r['status'] !== 'unreadable'));
        $this->service->seen($till, $data['waiting'] - $done);

        return response()->json(['results' => $results, 'active' => $till->is_active, 'last_number' => $till->fresh()->last_number]);
    }

    public function retry(OfflineSale $sale): RedirectResponse
    {
        $this->mine($sale->branch_id);
        $this->service->save($sale);

        return $sale->status === 'saved' ? back()->with('success', "{$sale->document->document_number} is saved.") : back()->with('error', $sale->remarks[0] ?? 'It still cannot be saved.');
    }

    public function checked(Request $request, OfflineSale $sale): RedirectResponse
    {
        $this->mine($sale->branch_id);
        $sale->update(['checked_by' => $request->user()->id, 'checked_at' => now()]);
        app(AuditLogService::class)->record('sales.offline_sale_checked', $sale, after: ['number' => $sale->number, 'status' => $sale->status, 'remarks' => $sale->remarks], userId: $request->user()->id, branchId: $sale->branch_id);

        return back()->with('success', "{$sale->number}: looked at.");
    }

    private function till(Request $request): Till
    {
        $till = $this->service->find((int) $request->header('X-Till'), $request->header('X-Till-Secret'));
        abort_unless($till !== null, 404, 'This PC is not known.');
        $this->mine($till->branch_id);

        return $till;
    }

    private function mine(int $branch): void
    {
        $mine = $this->branches->reachable();
        abort_unless($mine === null || in_array($branch, $mine, true), 403, 'This till belongs to another branch.');
    }
}

<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\AlreadyCountedException;
use App\Http\Controllers\Controller;
use App\Models\BinLocation;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockTake;
use App\Models\StockTakeCount;
use App\Models\StockTakeLine;
use App\Services\FeatureService;
use App\Services\StockTakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Counting and receiving with a phone as the scanner (docs/modules/01-inventory-management/1.12). */
class PhoneController extends Controller
{
    public function __construct(private readonly StockTakeService $takes) {}

    public function index(Request $request, FeatureService $features): Response
    {
        $may = fn (string $route) => $request->user()->mayUse($route) && $features->routeOpen($route);

        return Inertia::render('Inventory/Phone/Index', [
            'takes' => $may('inventory.phone.count') ? StockTake::seen()->where('status', 'counting')->with('branch:id,name')->withCount(['lines', 'lines as counted' => fn ($q) => $q->whereNotNull('counted_qty')])->latest('id')->limit(20)->get()
                ->map(fn (StockTake $t) => $t->only('id', 'take_number', 'type', 'lines_count', 'counted') + ['branch' => $t->branch?->name, 'on' => $t->created_at->toDateString()]) : null,
            'orders' => $may('purchasing.grns.phone') ? PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])->with('supplier:id,name')->withCount('lines')->orderBy('expected_date')->limit(50)->get()
                ->map(fn (PurchaseOrder $o) => $o->only('id', 'po_number', 'lines_count') + ['supplier' => $o->supplier?->name, 'expected' => $o->expected_date?->toDateString(), 'partly' => $o->status === 'partial']) : null,
            'mayStart' => $may('inventory.stock-takes.create'),
        ]);
    }

    public function count(StockTake $stockTake): Response|RedirectResponse
    {
        if ($stockTake->status !== 'counting') {
            return redirect()->route('inventory.phone.index')->with('error', "Stock count {$stockTake->take_number} is closed.");
        }

        return Inertia::render('Inventory/Phone/Count', [
            'take' => $stockTake->only('id', 'take_number'),
            'shelves' => BinLocation::where('branch_id', $stockTake->branch_id)->where('is_active', true)->orderBy('code')->pluck('code'),
        ]);
    }

    /** What is still to be counted, on one shelf or everywhere. */
    public function left(Request $request, StockTake $stockTake): JsonResponse
    {
        $shelf = trim((string) $request->query('shelf'));
        $lines = $stockTake->lines()->whereNull('counted_qty')->when($shelf !== '', fn ($q) => $q->whereIn('part_id', StockLevel::where('branch_id', $stockTake->branch_id)
            ->whereIn('bin_location_id', BinLocation::where('branch_id', $stockTake->branch_id)->where('code', $shelf)->select('id'))->select('part_id')));

        return response()->json(['left' => (clone $lines)->count(), 'parts' => $lines->with('part:id,part_number,description')->limit(30)->get()->map(fn (StockTakeLine $l) => ['id' => $l->part_id, 'part_number' => $l->part?->part_number, 'description' => $l->part?->description])]);
    }

    /** A scanned code, or something typed. */
    public function find(Request $request, StockTake $stockTake): JsonResponse
    {
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:100']])['code']);
        $shelf = BinLocation::where('branch_id', $stockTake->branch_id)->where('is_active', true)->where('code', $code)->value('code');
        if ($shelf) {
            return response()->json(['shelf' => $shelf]);
        }
        $part = $this->byCode($code);
        if (! $part) {
            return response()->json(['part' => null, 'matches' => Part::active()->search($code)->orderBy('part_number')->limit(8)->get(['id', 'part_number', 'description'])]);
        }
        $line = $stockTake->lines()->where('part_id', $part->id)->first();
        $home = StockLevel::where('branch_id', $stockTake->branch_id)->where('part_id', $part->id)->with('binLocation:id,code')->first()?->binLocation?->code;

        return response()->json(['part' => $part->only('id', 'part_number', 'description') + ['shelf' => $home, 'counts' => $line ? $line->counts()->with('user:id,name')->orderBy('id')->get()->map->row() : []]]);
    }

    public function save(Request $request, StockTake $stockTake): JsonResponse
    {
        $data = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'], 'shelf' => ['nullable', 'string', 'max:40'], 'qty' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'how' => ['required', 'in:new,add,replace'], 'after' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:40'],
        ]);
        try {
            $line = $this->takes->count($stockTake, $data['part_id'], ($data['shelf'] ?? '') ?: null, (float) $data['qty'], $request->user(), $data['how'], $data['after'] ?? null, $data['key']);
        } catch (AlreadyCountedException $e) {
            return response()->json(['counted' => $e->counts->map->row()->values()], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['total' => (float) $line->counted_qty, 'count' => StockTakeCount::where('key', $data['key'])->value('id')]);
    }

    public function takeBack(Request $request, StockTake $stockTake, StockTakeCount $count): JsonResponse
    {
        abort_unless($count->line->take_id === $stockTake->id, 404);
        abort_unless($count->user_id === $request->user()->id, 403);
        try {
            $this->takes->takeBack($count);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    /** An unknown code belongs to this part from now on. */
    public function remember(Request $request): JsonResponse
    {
        $data = $request->validate(['part_id' => ['required', 'integer', 'exists:parts,id'], 'code' => ['required', 'string', 'max:50']]);
        $code = trim($data['code']);
        if ($this->byCode($code) || PartUnit::where('barcode', $code)->exists()) {
            return response()->json(['message' => 'Another part has this code already.'], 422);
        }
        $part = Part::findOrFail($data['part_id']);
        $field = preg_match('/^\d{8,14}$/', $code) && ! $part->barcode_ean ? 'barcode_ean' : ($part->barcode_code128 ? null : 'barcode_code128');
        if (! $field) {
            return response()->json(['message' => "{$part->part_number} has its codes already."], 422);
        }
        $part->update([$field => $code]);

        return response()->json(['ok' => true]);
    }

    public function receive(PurchaseOrder $order): Response|RedirectResponse
    {
        if (! $order->isReceivable()) {
            return redirect()->route('inventory.phone.index')->with('error', "Order {$order->po_number} has nothing to receive.");
        }
        $order->load('supplier:id,name', 'lines.part:id,part_number,barcode_ean,barcode_code128,oem_number');
        $shelves = StockLevel::where('branch_id', $order->branch_id)->whereIn('part_id', $order->lines->pluck('part_id'))->with('binLocation:id,code')->get()->keyBy('part_id');
        $boxes = PartUnit::whereIn('part_id', $order->lines->pluck('part_id'))->whereNotNull('barcode')->get()->groupBy('part_id');

        return Inertia::render('Inventory/Phone/Receive', [
            'order' => $order->only('id', 'po_number', 'branch_id') + ['supplier' => $order->supplier?->name],
            'lines' => $order->lines->filter(fn ($l) => (float) $l->qty_received < (float) $l->qty_ordered)->values()->map(fn ($l) => [
                'id' => $l->id, 'part_number' => $l->part?->part_number, 'description' => $l->description, 'due' => round((float) $l->qty_ordered - (float) $l->qty_received, 2), 'unit' => $l->buy_unit, 'factor' => (float) ($l->buy_factor ?: 1),
                'shelf_id' => $shelves->get($l->part_id)?->bin_location_id, 'shelf' => $shelves->get($l->part_id)?->binLocation?->code,
                'codes' => collect([$l->part?->part_number, $l->part?->barcode_ean, $l->part?->barcode_code128, $l->supplier_part_number ?? null])->filter()->merge($boxes->get($l->part_id)?->pluck('barcode') ?? [])->unique()->values(),
            ]),
        ]);
    }

    private function byCode(string $code): ?Part
    {
        return Part::active()->where(fn ($q) => $q->where('part_number', $code)->orWhere('barcode_ean', $code)->orWhere('barcode_code128', $code))->first()
            ?? PartUnit::where('barcode', $code)->first()?->part;
    }
}

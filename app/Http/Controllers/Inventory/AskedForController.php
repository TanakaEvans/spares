<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\LostSale;
use App\Models\Part;
use App\Models\StockLevel;
use App\Services\BranchContext;
use App\Services\LostSalesService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What customers asked for and we could not sell (Module 1.10). */
class AskedForController extends Controller
{
    public function __construct(private readonly LostSalesService $lost, private readonly BranchContext $branches) {}

    public function index(Request $request): Response
    {
        $days = in_array($request->integer('days'), [30, 90, 365], true) ? $request->integer('days') : 90;
        $since = now()->subDays($days);

        return Inertia::render('Inventory/AskedFor', ['parts' => $this->lost->parts($since), 'words' => $this->lost->words($since), 'days' => $days]);
    }

    /** "We could not help", or a search that found nothing. */
    public function store(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['not_found', ...array_keys(LostSale::REASONS)])], 'part_id' => ['nullable', 'exists:parts,id'],
            'search_text' => ['nullable', 'required_without:part_id', 'string', 'max:150'], 'qty' => ['nullable', 'numeric', 'gt:0', 'max:99999'], 'vehicle' => ['nullable', 'string', 'max:150'],
        ]);
        $branch = $this->branches->current()->id;
        if ($data['reason'] === 'not_found') {
            $this->lost->searched($data['search_text'] ?? '', $branch, $request->user()->id, $data['vehicle'] ?? null);
        } else {
            $price = empty($data['part_id']) ? null : $pricing->resolve((int) $data['part_id'], null, $branch)['price'];
            LostSale::create($data + ['branch_id' => $branch, 'user_id' => $request->user()->id, 'price_at_time' => $price]);
        }

        return response()->json(['ok' => true]);
    }

    /** From now on *What to order* watches this part. */
    public function stock(Request $request, Part $part): RedirectResponse
    {
        $lowest = $request->validate(['lowest' => ['required', 'numeric', 'gt:0', 'max:99999']])['lowest'];
        StockLevel::firstOrCreate(['part_id' => $part->id, 'branch_id' => $this->branches->current()->id], ['qty_on_hand' => 0, 'average_cost' => 0])->update(['reorder_point' => $lowest]);

        return back()->with('success', "{$part->part_number} is now on What to order when there are {$lowest} or fewer.");
    }
}

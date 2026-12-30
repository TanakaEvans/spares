<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PlannedPrice;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Services\PlannedPrices;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use App\Support\Keep;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PriceListController extends Controller
{
    use ListQuery;

    public function index(Request $request): Response
    {
        return Inertia::render('Sales/PriceLists/Index', [
            'priceLists' => $this->listApply(
                PriceList::withCount('items'),
                $request,
                [
                    'searchable' => ['name'],
                    'sortable' => ['name' => 'name', 'type' => 'type', 'is_active' => 'is_active'],
                    'defaultSort' => ['is_default' => 'desc', 'name' => 'asc'],
                ]
            )->pages(25)->withQueryString()
                ->through(fn (PriceList $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'type' => $p->type,
                    'is_default' => $p->is_default,
                    'is_active' => $p->is_active,
                    'items_count' => $p->items_count,
                ]),
            'unpricedCount' => Keep::ifSlow('prices.without', 600, fn () => $this->unpricedPartsQuery()->count()),
            'filters' => $this->listFilters($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:price_lists,name'],
            'type' => ['required', 'in:retail,trade,wholesale,custom'],
        ]);

        $list = PriceList::create($data + ['is_active' => true]);

        return redirect()->route('sales.price-lists.show', $list)
            ->with('success', "Price list “{$list->name}” created.");
    }

    public function show(Request $request, PriceList $priceList, SettingsService $settings): Response
    {
        $items = PriceListItem::where('price_list_id', $priceList->id)
            ->with('part:id,part_number,description')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->whereHas(
                'part', fn ($x) => $x->where('part_number', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")
            ))
            ->join('parts', 'parts.id', '=', 'price_list_items.part_id')
            ->orderBy('parts.part_number')
            ->select('price_list_items.*')
            ->pages(30)
            ->withQueryString()
            ->through(fn (PriceListItem $i) => [
                'id' => $i->id,
                'part_id' => $i->part_id,
                'part_number' => $i->part?->part_number,
                'description' => $i->part?->description,
                'price' => (float) $i->price,
            ]);

        return Inertia::render('Sales/PriceLists/Show', [
            'priceList' => $priceList->only(['id', 'name', 'type', 'is_default', 'is_active']),
            'items' => $items,
            'vatRate' => app(\App\Services\PricingService::class)->vatRate(),
            'filters' => $request->only('search'),
            'planned' => PlannedPrice::where('price_list_id', $priceList->id)->whereNull('applied_at')->groupBy('from_day')->orderBy('from_day')->selectRaw('from_day, COUNT(*) as n')->get()
                ->map(fn ($d) => ['day' => $d->from_day->toDateString(), 'count' => (int) $d->n, 'some' => PlannedPrice::with('part:id,part_number,description')->where('price_list_id', $priceList->id)->whereNull('applied_at')->onDay('from_day', $d->from_day->toDateString())->orderBy('id')->limit(20)->get()
                    ->map(fn (PlannedPrice $p) => ['id' => $p->id, 'part_id' => $p->part_id, 'part_number' => $p->part?->part_number, 'description' => $p->part?->description, 'price' => (float) $p->price])]),
            'unpricedParts' => $priceList->is_default
                ? $this->unpricedPartsQuery()->limit(50)->get(['id', 'part_number', 'description'])
                : [],
        ]);
    }

    /** New prices from a later day: one part, or the whole list by a percentage. */
    public function plan(Request $request, PriceList $priceList, PlannedPrices $planned): RedirectResponse
    {
        $data = $request->validate(['from_day' => ['required', 'date', 'after:today'], 'part_id' => ['nullable', 'exists:parts,id'], 'price' => ['required_with:part_id', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'percent' => ['required_without:part_id', 'nullable', 'numeric', 'min:-90', 'max:500', 'not_in:0']], ['from_day.after' => 'Choose a day after today. For today, change the price in the list.', 'percent.required_without' => 'Fill in the percentage.', 'percent.not_in' => 'Fill in the percentage.']);
        $day = $request->date('from_day')->toDateString();
        $count = ($data['part_id'] ?? null) ? ($planned->plan($priceList, (int) $data['part_id'], (float) $data['price'], $day, $request->user()->id) ? 1 : 0) : $planned->planAll($priceList, (float) $data['percent'], $day, $request->user()->id);

        return back()->with('success', $count === 1 ? "One price changes on {$day}." : "{$count} prices change on {$day}.");
    }

    public function unplan(Request $request, PriceList $priceList): RedirectResponse
    {
        $data = $request->validate(['from_day' => ['required', 'date'], 'id' => ['nullable', 'integer']]);
        PlannedPrice::where('price_list_id', $priceList->id)->whereNull('applied_at')->onDay('from_day', $request->date('from_day')->toDateString())->when($data['id'] ?? null, fn ($q, $id) => $q->whereKey($id))->delete();

        return back()->with('success', 'Taken back. The prices stay as they are.');
    }

    /** Upsert a single part price (VAT-exclusive). */
    public function storeItem(Request $request, PriceList $priceList): RedirectResponse
    {
        $data = $request->validate([
            'part_id' => ['required', 'exists:parts,id'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        PriceListItem::updateOrCreate(
            ['price_list_id' => $priceList->id, 'part_id' => $data['part_id']],
            ['price' => $data['price']]
        );

        $part = Part::find($data['part_id']);

        return back()->with('success', "Price for {$part->part_number} set to ".number_format($data['price'], 2).'.');
    }

    public function updateItem(Request $request, PriceList $priceList, PriceListItem $item): RedirectResponse
    {
        abort_unless($item->price_list_id === $priceList->id, 404);

        $data = $request->validate(['price' => ['required', 'numeric', 'min:0']]);
        $item->update($data);

        return back()->with('success', 'Price updated.');
    }

    public function destroyItem(PriceList $priceList, PriceListItem $item): RedirectResponse
    {
        abort_unless($item->price_list_id === $priceList->id, 404);
        $item->delete();

        return back()->with('success', 'Price removed.');
    }

    /** Active, non-discontinued parts that have no row on the default retail list. */
    private function unpricedPartsQuery()
    {
        $defaultId = PriceList::where('is_default', true)->value('id');

        return Part::query()
            ->where('is_active', true)
            ->where('is_discontinued', false)
            ->when($defaultId, fn ($q) => $q->whereNotExists(fn ($sub) => $sub
                ->selectRaw('1')
                ->from('price_list_items')
                ->whereColumn('price_list_items.part_id', 'parts.id')
                ->where('price_list_items.price_list_id', $defaultId)))
            ->orderBy('part_number');
    }
}

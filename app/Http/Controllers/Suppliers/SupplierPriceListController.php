<?php

namespace App\Http\Controllers\Suppliers;

use App\Exceptions\PriceFileException;
use App\Http\Controllers\Controller;
use App\Models\ApprovedSupplier;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\Supplier;
use App\Models\SupplierPriceList;
use App\Services\Background;
use App\Services\CsvImportService;
use App\Services\FeatureService;
use App\Services\PriceFileService;
use App\Services\SellingPriceUpdate;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Price-list import wizard (Module 6.2 / local-data-seeding):
 * upload CSV → preview + column map → import with part matching
 * (part_number → oem_number → cross-references) → activate
 * (one active list per supplier).
 */
class SupplierPriceListController extends Controller
{
    /** New selling prices for a longer list are worked out behind the screen. */
    private const AT_ONCE = 5_000;

    public function __construct(private readonly PriceFileService $files) {}

    public function import(Supplier $supplier): Response
    {
        $activeList = SupplierPriceList::where('supplier_id', $supplier->id)->where('status', 'active')->first();

        return Inertia::render('Suppliers/PriceListImport', [
            'supplier' => $supplier->only(['id', 'name', 'supplier_number']),
            'supplierPartCount' => ApprovedSupplier::where('supplier_id', $supplier->id)->count(),
            'activeList' => $activeList?->only(['id', 'name', 'effective_date']),
            'categories' => PartCategory::whereNull('parent_id')->orderBy('sort_order')->get(['id', 'name', 'code'])
                ->map(fn ($c) => ['id' => $c->id, 'label' => "{$c->name} ({$c->code})"]),
        ]);
    }

    /**
     * Step 0: a pre-filled template — the chosen part list with their codes,
     * descriptions and current cost; only the New Cost column is left blank.
     * scope=supplier_parts (default) | category | all.
     */
    public function template(Request $request, Supplier $supplier): StreamedResponse
    {
        $scope = $request->string('scope')->toString() ?: 'supplier_parts';
        $categoryId = (int) $request->input('category_id', 0);

        $current = SupplierPriceList::where('supplier_id', $supplier->id)->where('status', 'active')->first();
        $currentPrices = $current
            ? $current->items()->pluck('cost_price', 'part_id')->all()
            : [];

        $query = Part::with('category:id,name')->where('is_active', true)->orderBy('part_number');
        match ($scope) {
            'category' => $query->when($categoryId > 0, fn ($q) => $q->where('category_id', $categoryId)),
            'all' => null,
            default => $query->whereIn('id', ApprovedSupplier::where('supplier_id', $supplier->id)->select('part_id')),
        };
        // A category scope with no pick falls back to the supplier's own parts.
        if ($scope === 'category' && $categoryId <= 0) {
            $query->whereIn('id', ApprovedSupplier::where('supplier_id', $supplier->id)->select('part_id'));
        }

        $rows = $query->limit(20000)->get(['id', 'part_number', 'oem_number', 'description', 'category_id', 'unit_id']);
        $units = \App\Models\UnitOfMeasure::pluck('abbreviation', 'id');
        $theirCodes = ApprovedSupplier::where('supplier_id', $supplier->id)->pluck('supplier_part_number', 'part_id');

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Price list');
        $sheet->fromArray(['Part Number', 'Description', 'Category', 'UOM', 'Current Cost', 'New Cost'], null, 'A1');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        $sheet->getStyle('F')->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('E')->getNumberFormat()->setFormatCode('0.00');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:F1');
        foreach (['A' => 16, 'B' => 50, 'C' => 22, 'D' => 8, 'E' => 14, 'F' => 14] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $r = 2;
        foreach ($rows as $p) {
            $sheet->setCellValue("A{$r}", $theirCodes[$p->id] ?? $p->oem_number ?? $p->part_number);
            $sheet->setCellValue("B{$r}", $p->description);
            $sheet->setCellValue("C{$r}", $p->category?->name);
            $sheet->setCellValue("D{$r}", $units[$p->unit_id] ?? 'ea');
            if (isset($currentPrices[$p->id])) {
                $sheet->setCellValue("E{$r}", (float) $currentPrices[$p->id]);
            }
            $r++;
        }

        $name = 'price-list-template-'.strtolower(preg_replace('/[^a-z0-9]+/i', '-', $supplier->name)).'.xlsx';

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Step 1: parse the uploaded CSV/Excel and return a preview for column mapping. */
    public function preview(Request $request, Supplier $supplier, CsvImportService $csv): Response
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:5120'],
        ]);

        $path = $csv->storeFile($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        $file = storage_path('app/private/'.$path);
        [$header, $rows] = $csv->parse($file, 8);

        // Which cells already resolve to a catalogue part — the map step
        // lights the column that matches instead of guessing blind.
        $cells = $matches = [];
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $cell) {
                $cell = trim((string) $cell);
                if ($cell === '' || strlen($cell) > 60) {
                    continue;
                }
                $cells["{$r}.{$c}"] = $cell;
            }
        }

        $found = $this->files->match($supplier, array_values($cells));
        $parts = Part::whereIn('id', $found)->get(['id', 'part_number', 'description'])->keyBy('id');
        foreach ($cells as $at => $cell) {
            if (isset($found[$cell]) && $part = $parts->get($found[$cell])) {
                $matches[$at] = $part->only('part_number', 'description');
            }
        }

        return Inertia::render('Suppliers/PriceListImport', [
            'supplier' => $supplier->only(['id', 'name', 'supplier_number']),
            'look' => app(FeatureService::class)->enabled('buy.price_updates'),
            'preview' => [
                'path' => $path,
                'header' => $header,
                'rows' => $rows,
                'matches' => $matches,
                'guess' => [
                    'supplier_part_number' => $this->guessColumn($header, ['part', 'number', 'code', 'sku']),
                    'description' => $this->guessColumn($header, ['desc', 'name']),
                    'cost_price' => $this->guessColumn($header, ['new cost', 'price', 'cost']),
                    'minimum_qty' => $this->guessColumn($header, ['min', 'moq', 'qty']),
                ],
            ],
        ]);
    }

    /** Step 2: read every row. With the switch on the file is looked at before it is used. */
    public function store(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string'],
            'name' => ['required', 'string', 'max:100'],
            'effective_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'map' => ['required', 'array'],
            'map.supplier_part_number' => ['required', 'integer', 'min:0'],
            'map.cost_price' => ['required', 'integer', 'min:0', 'different:map.supplier_part_number'],
            'map.description' => ['nullable', 'integer', 'min:0'],
            'map.minimum_qty' => ['nullable', 'integer', 'min:0'],
            'with_vat' => ['sometimes', 'boolean'],
            'activate' => ['sometimes', 'boolean'],
        ]);
        // Only a file that was put there by storeFile(), never another one of the server.
        abort_unless(preg_match('#^imports/data/upload_[a-f0-9.]+\\.csv$#', $data['path']) === 1 && is_file($file = storage_path('app/private/'.$data['path'])), 404);

        $look = app(FeatureService::class)->enabled('buy.price_updates');
        try {
            $list = $this->files->load($supplier, $file, $data['map'], $data, $request->user());
            if (! $look && ($data['activate'] ?? false)) {
                $this->files->use($list);
            }
        } catch (PriceFileException $e) {
            return back()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
        @unlink($file);

        $left = $list->skipped_count + $list->double_count;
        $say = "{$list->matched_count} of our parts found, {$list->unmatched_count} not ours".($left ? ", {$left} rows left out" : '').'.';

        return ($look ? redirect()->route('suppliers.pricelists.changes', [$supplier, $list]) : redirect()->route('suppliers.show', $supplier))->with('success', "File read: {$say}");
    }

    /** Every price file, the newest first. */
    public function index(Request $request): Response
    {
        $lists = SupplierPriceList::with('supplier:id,name')->withCount('items')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhereHas('supplier', fn ($y) => $y->where('name', 'like', "%{$s}%"))))
            ->when(in_array($request->input('status'), ['pending', 'active', 'superseded'], true), fn ($q) => $q->where('status', $request->input('status')))
            ->latest('id')->pages(25)->withQueryString()
            ->through(fn ($l) => $l->only('id', 'name', 'status', 'items_count', 'matched_count', 'unmatched_count') + ['supplier_id' => $l->supplier_id, 'supplier' => $l->supplier?->name, 'date' => $l->effective_date?->toDateString()]);

        return Inertia::render('Suppliers/PriceFiles', ['lists' => $lists, 'filters' => $request->only('search', 'status'), 'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    /** What changed, and what that means for our own prices. */
    public function changes(Request $request, Supplier $supplier, SupplierPriceList $priceList, SettingsService $settings, SellingPriceUpdate $selling): Response
    {
        abort_unless($priceList->supplier_id === $supplier->id, 404);
        $rows = $this->files->compare($priceList);
        $jump = (float) $settings->get('buy.price_jump_pct');
        $tab = in_array($request->input('tab'), ['up', 'down', 'new', 'gone', 'same', 'unknown', 'prices'], true) ? $request->input('tab') : 'up';
        $mayPrice = $this->mayPrice($request);
        $data = ['prices' => null];
        if ($tab === 'prices' && $mayPrice) {
            $lists = PriceList::active()->orderByDesc('is_default')->orderBy('name')->get();
            $prices = $lists->firstWhere('id', $request->integer('list_id')) ?? $lists->first();
            if ($prices) {
                $way = in_array($request->input('way'), ['rules', 'same'], true) ? $request->input('way') : $selling->usualWay($prices);
                $which = in_array($request->input('which'), ['up', 'low', 'all'], true) ? $request->input('which') : 'up';
                $all = $selling->rows($priceList, $prices, $way);
                $show = match ($which) {
                    'up' => $all->where('up', true), 'low' => $all->where('low', true), default => $all
                };
                $data['prices'] = ['lists' => $lists->map->only('id', 'name'), 'list_id' => $prices->id, 'way' => $way, 'which' => $which, 'counts' => ['up' => $all->where('up', true)->count(), 'low' => $all->where('low', true)->count(), 'all' => $all->count()],
                    'rows' => $this->page($request, $show->sortByDesc('low')->values()), 'themselves' => $selling->byThemselves($priceList, $prices)];
            }
        }
        $sort = $tab === 'down' ? fn ($r) => $r['pct'] : fn ($r) => -($r['pct'] ?? 0);

        return Inertia::render('Suppliers/PriceChanges', $data + [
            'supplier' => $supplier->only('id', 'name'),
            'list' => $priceList->only('id', 'name', 'status', 'skipped_count', 'double_count') + ['date' => $priceList->effective_date?->toDateString()],
            'before' => $this->files->before($priceList)?->only('id', 'name'),
            'counts' => $rows->countBy('kind'), 'jumps' => $rows->filter(fn ($r) => $r['kind'] === 'up' && $r['pct'] > $jump)->count(), 'jump' => $jump,
            'tab' => $tab, 'rows' => $tab === 'prices' ? null : $this->page($request, $rows->where('kind', $tab)->sortBy($sort)->values()), 'mayPrice' => $mayPrice,
        ]);
    }

    /** Put our own prices right after the new costs. */
    public function selling(Request $request, Supplier $supplier, SupplierPriceList $priceList, SellingPriceUpdate $selling): RedirectResponse
    {
        abort_unless($priceList->supplier_id === $supplier->id, 404);
        abort_unless($this->mayPrice($request), 403);
        $data = $request->validate(['list_id' => ['required', 'integer', 'exists:price_lists,id'], 'way' => ['required', 'in:rules,same'], 'all' => ['sometimes', 'boolean'], 'parts' => ['required_without:all', 'array', 'max:20000'], 'parts.*' => ['integer']], ['parts.required_without' => 'Tick the parts first.']);
        if ($priceList->status !== 'active') {
            return back()->with('error', 'Use the new costs first. Then change your own prices.');
        }
        if ($priceList->items()->count() > self::AT_ONCE && ($later = app(Background::class)->later($request, 'New selling prices'))) {
            return $later;
        }
        $n = $selling->save($priceList, PriceList::findOrFail($data['list_id']), $data['way'], ($data['all'] ?? false) ? null : array_map(intval(...), $data['parts']));

        return back()->with('success', $n === 1 ? '1 price is changed.' : "{$n} prices are changed.");
    }

    public function activate(Request $request, Supplier $supplier, SupplierPriceList $priceList, SettingsService $settings): RedirectResponse
    {
        abort_unless($priceList->supplier_id === $supplier->id, 404);
        $data = $request->validate(['everything' => ['sometimes', 'boolean'], 'looked' => ['sometimes', 'boolean']]);
        try {
            if (app(FeatureService::class)->enabled('buy.price_updates') && ! ($data['looked'] ?? false)) {
                $jump = (float) $settings->get('buy.price_jump_pct');
                if (($n = $this->files->compare($priceList)->filter(fn ($r) => $r['kind'] === 'up' && $r['pct'] > $jump)->count()) > 0) {
                    throw new PriceFileException("{$n} costs went up more than {$jump}%. Look at them and tick that you did.", 'looked');
                }
            }
            $this->files->use($priceList, $data['everything'] ?? ! app(FeatureService::class)->enabled('buy.price_updates'));
        } catch (PriceFileException $e) {
            return back()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return back()->with('success', "The prices of {$priceList->name} are used from now on.");
    }

    public function destroy(Supplier $supplier, SupplierPriceList $priceList): RedirectResponse
    {
        abort_unless($priceList->supplier_id === $supplier->id, 404);
        try {
            $this->files->throwAway($priceList);
        } catch (PriceFileException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('suppliers.show', $supplier)->with('success', 'The file is thrown away. Nothing changed.');
    }

    private function mayPrice(Request $request): bool
    {
        return $request->user()->mayUse('sales.price-lists.items.update') && $request->user()->mayUse('see.cost');
    }

    /** One page of rows that are already worked out, with the names of the parts. */
    private function page(Request $request, Collection $rows): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page'));
        $some = $rows->forPage($page, 50)->values();
        $parts = Part::withTrashed()->whereIn('id', $some->pluck('part_id')->filter())->get(['id', 'part_number', 'description'])->keyBy('id');

        return (new LengthAwarePaginator($some->map(fn ($r) => $r + ['part_number' => $parts->get($r['part_id'])?->part_number, 'description' => $parts->get($r['part_id'])?->description ?? $r['text'] ?? null]), $rows->count(), 50, $page, ['path' => $request->url()]))->withQueryString();
    }

    private function guessColumn(array $header, array $keywords): ?int
    {
        foreach ($header as $i => $name) {
            foreach ($keywords as $kw) {
                if (str_contains(mb_strtolower((string) $name), $kw)) {
                    return $i;
                }
            }
        }

        return null;
    }
}

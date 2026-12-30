<?php

namespace App\Http\Controllers;

use App\Exceptions\CatalogueSetupMissingException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DataImport;
use App\Models\Part;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Services\Background;
use App\Services\BranchContext;
use App\Services\CsvImportService;
use App\Services\DataLoads;
use App\Services\GlPostingService;
use App\Services\OpeningBalanceService;
use App\Services\SupplierCatalogueImportService;
use App\Support\Books;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Data Upload: one place for staff to load the business's real data from
 * Excel/CSV — Parts & Stock (creates parts, prices them, posts opening stock
 * through the stock ledger, places bins, links the preferred supplier),
 * Suppliers and Customers. Upload → map columns → commit → results.
 * Rows match on their natural key, so re-uploading corrects, never duplicates.
 */
class DataImportController extends Controller
{
    /** A larger file, in bytes, is read behind the screen. */
    private const AT_ONCE = 200_000;

    private const ENTITIES = ['stock', 'parts', 'catalogue', 'suppliers', 'customers'];

    // ── Hub ──────────────────────────────────────────────────────────────

    public function index(OpeningBalanceService $opening, GlPostingService $gl): Response
    {
        $branch = $this->branch();
        $counts = [
            'parts' => Part::count(),
            'stocked' => StockLevel::where('qty_on_hand', '>', 0)->count(),
            'suppliers' => Supplier::count(),
            'customers' => Customer::where('is_walk_in', false)->count(),
        ];
        $stockValue = round($opening->stockValue() + $opening->onTheWayValue(), 2);
        $glInventory = round($gl->accountBalance(Books::STOCK), 2);

        return Inertia::render('Imports/Index', [
            'steps' => collect(app(DataLoads::class)->entities())->map(fn ($e, $k) => [
                'entity' => $k, 'label' => $e['label'], 'icon' => $e['icon'], 'blurb' => $e['blurb'],
                'count' => match ($k) {
                    'stock' => $counts['stocked'], 'parts', 'catalogue' => $counts['parts'],
                    'suppliers' => $counts['suppliers'], 'customers' => $counts['customers'],
                },
                'countLabel' => match ($k) {
                    'stock' => 'parts with stock', 'parts', 'catalogue' => 'parts in catalogue',
                    'suppliers' => 'suppliers', 'customers' => 'customers',
                },
                'listRoute' => $e['listRoute'],
            ])->values(),
            'counts' => $counts,
            'opening' => [
                'stock_value' => $stockValue,
                'gl_inventory' => $glInventory,
                'gap' => abs($stockValue - $glInventory) <= $opening->rounding() ? 0 : round($stockValue - $glInventory, 2),
            ],
            'branch' => $branch->only(['id', 'name']),
            'recent' => DataImport::with('user:id,name')->latest()->limit(10)->get()->map(fn (DataImport $i) => [
                'id' => $i->id, 'entity' => app(DataLoads::class)->entities()[$i->entity]['label'] ?? $i->entity,
                'file_name' => $i->file_name, 'user' => $i->user?->name,
                'created' => $i->created_count, 'updated' => $i->updated_count, 'skipped' => $i->skipped_count,
                'errors' => count($i->errors ?? []), 'at' => $i->created_at->diffForHumans(),
            ]),
        ]);
    }

    /** A ready-to-fill template: the exact headers the wizard maps automatically, plus one example row. */
    public function template(string $entity): HttpResponse
    {
        $config = $this->config($entity);
        $headers = array_column($config['fields'], 'label');

        return CsvExport::download("{$entity}-upload-template", $headers, [$config['example']]);
    }

    public function result(DataImport $import): Response
    {
        $config = app(DataLoads::class)->entities()[$import->entity] ?? null;

        return Inertia::render('Imports/Result', [
            'import' => [
                'id' => $import->id, 'entity' => $import->entity, 'label' => $config['label'] ?? $import->entity,
                'file_name' => $import->file_name, 'created' => $import->created_count,
                'updated' => $import->updated_count, 'skipped' => $import->skipped_count,
                'errors' => $import->errors ?? [], 'at' => $import->created_at->format('d M Y H:i'),
                'listRoute' => $config['listRoute'] ?? 'imports.index',
            ],
            'needsOpeningPost' => $import->entity === 'stock' && abs(app(OpeningBalanceService::class)->inventoryGlGap()) > 0.009,
        ]);
    }

    // ── Wizard ───────────────────────────────────────────────────────────

    public function show(string $entity): Response
    {
        return Inertia::render('Imports/Wizard', $this->meta($entity));
    }

    /** Step 1: store the upload (Excel converted to CSV), preview + guess the column map. */
    public function preview(Request $request, string $entity, CsvImportService $csv): Response|RedirectResponse
    {
        $config = $this->config($entity);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480']]);

        try {
            $path = $csv->storeUpload($request->file('file'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        [$header, $rows] = $csv->parse(storage_path('app/private/'.$path));

        if ($header === [] || $rows === []) {
            return back()->withErrors(['file' => 'That file has no data rows. Fill in the template and upload it again.']);
        }

        $guess = $csv->guessAll($header, $config['fields']);

        return Inertia::render('Imports/Wizard', array_merge($this->meta($entity), [
            'preview' => [
                'path' => $path, 'original_name' => $request->file('file')->getClientOriginalName(),
                'header' => $header, 'rows' => $rows, 'guess' => $guess,
            ],
        ]));
    }

    /** Step 2: commit the mapped rows, log the import, show the results. */
    public function store(Request $request, string $entity, CsvImportService $csv): RedirectResponse
    {
        $config = $this->config($entity);
        $data = $request->validate([
            'path' => ['required', 'string'],
            'original_name' => ['nullable', 'string', 'max:255'],
            'map' => ['required', 'array'],
            'supplier_name' => [($config['needsSupplier'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'discontinue_missing' => ['nullable', 'boolean'],
        ]);

        foreach ($config['fields'] as $key => $def) {
            if (($def['required'] ?? false) && ! is_numeric($data['map'][$key] ?? null)) {
                return back()->withErrors(['map' => "Please match the required column: {$def['label']}."]);
            }
        }

        $file = storage_path('app/private/'.$data['path']);
        abort_unless(is_file($file) && str_contains($data['path'], 'imports/data'), 404);

        if (filesize($file) > self::AT_ONCE && ($later = app(Background::class)->later($request, "{$config['label']}: ".($data['original_name'] ?? 'upload')))) {
            return $later;
        }

        $catalogue = null;
        if ($entity === 'catalogue') {
            try {
                $catalogue = app(SupplierCatalogueImportService::class)->begin($data['supplier_name']);
            } catch (CatalogueSetupMissingException $e) {
                return back()->withErrors(['map' => $e->userMessage()]);
            }
            @set_time_limit(0); // a full wholesaler listing is ~11k rows
        }

        $import = DataImport::create([
            'entity' => $entity, 'file_name' => $data['original_name'] ?? basename($data['path']),
            'user_id' => $request->user()?->id,
        ]);
        $persist = $catalogue ? fn (array $v) => $catalogue->persist($v) : app(DataLoads::class)->persister($entity, $this->branch(), $import->id, $request->user());

        $discontinued = null;
        $run = function () use ($csv, $file, $data, $persist, $catalogue, &$discontinued) {
            $result = $csv->import($file, $data['map'], $persist);
            if ($catalogue && ($data['discontinue_missing'] ?? false)) {
                $discontinued = $catalogue->syncDiscontinued();
            }

            return $result;
        };
        // One commit for an 11k-row listing (fast, and all-or-nothing if the request dies).
        $result = $catalogue ? DB::transaction($run) : $run();
        @unlink($file);

        $import->update([
            'created_count' => $result['created'], 'updated_count' => $result['updated'],
            'skipped_count' => $result['skipped'], 'errors' => $result['errors'],
        ]);

        $message = sprintf('%s upload: %d created, %d updated, %d skipped.',
            $config['label'], $result['created'], $result['updated'], $result['skipped']);
        if ($catalogue) {
            $message .= " Linked to supplier {$catalogue->supplier()->name}.";
            if ($catalogue->unclassified !== []) {
                $message .= ' '.array_sum($catalogue->unclassified).' parts in unmapped categories went to Unclassified ('.implode(', ', array_keys($catalogue->unclassified)).').';
            }
            if ($discontinued) {
                $message .= " {$discontinued[0]} no longer listed → discontinued; {$discontinued[1]} re-listed.";
            }
        }

        return redirect()->route('imports.result', $import)->with('success', $message);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function branch(): Branch
    {
        return app(BranchContext::class)->current();
    }

    private function config(string $entity): array
    {
        if (! in_array($entity, self::ENTITIES, true)) {
            abort(404);
        }

        return app(DataLoads::class)->entities()[$entity];
    }

    private function meta(string $entity): array
    {
        $config = $this->config($entity);

        return [
            'entity' => $entity,
            'label' => $config['label'],
            'blurb' => $config['blurb'],
            'listRoute' => $config['listRoute'],
            'fields' => collect($config['fields'])->map(fn ($d, $k) => [
                'key' => $k, 'label' => $d['label'], 'required' => $d['required'] ?? false,
            ])->values(),
            'supplierOptions' => ($config['needsSupplier'] ?? false)
                ? ['default' => SupplierCatalogueImportService::DEFAULT_SUPPLIER, 'names' => Supplier::orderBy('name')->limit(500)->pluck('name')]
                : null,
        ];
    }
}

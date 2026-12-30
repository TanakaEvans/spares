<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Part;
use App\Services\BranchContext;
use App\Services\StockReconciliation;
use App\Support\ListPage;
use App\Support\StockFilters;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** What came in and went out of every part, and whether stock agrees with the documents. */
class StockReconciliationController extends Controller
{
    public function index(Request $request, BranchContext $branches, StockReconciliation $reconciliation): Response|HttpResponse
    {
        $problems = $reconciliation->problems($branches->seen());

        return $request->query('show') === 'problems' ? $this->problems($request, $problems) : $this->history($request, $branches, $reconciliation, $problems);
    }

    private function history(Request $request, BranchContext $branches, StockReconciliation $reconciliation, $problems): Response|HttpResponse
    {
        [$from, $to] = ListPage::days($request);
        $wrong = $problems->map(fn ($p) => $p['part_id'].'-'.$p['branch_id'])->flip();
        $names = Branch::pluck('name', 'id');

        $parts = StockFilters::parts(Part::withTrashed()->joinSub($reconciliation->rollForward($from, $to, $branches->seen()), 'm', 'm.part_id', '=', 'parts.id'), $request)
            ->select('parts.id', 'parts.part_number', 'parts.description', 'm.*')
            ->when($request->query('moved') === '1', fn ($q) => $q->whereRaw('(m.received <> 0 OR m.sold <> 0 OR m.used <> 0 OR m.came_back <> 0 OR m.sent_back <> 0 OR m.corrected <> 0 OR m.transferred <> 0 OR m.kits <> 0)'));

        $n = fn (string $key, string $label) => ListPage::col($key, $label, 'number', sort: "m.{$key}");

        return ListPage::show($request, 'inventory', [
            ListPage::col('part_number', 'Part', link: 'part', sort: 'parts.part_number'), ListPage::col('description', 'Description'), ListPage::col('branch', 'Branch'),
            $n('opening', 'At the start'), $n('received', 'Received'), $n('sold', 'Sold'), $n('used', 'Used on jobs'), $n('came_back', 'Brought back'), $n('sent_back', 'Sent back'),
            $n('corrected', 'Corrected'), $n('transferred', 'Moved'), $n('kits', 'Kits'), $n('closing', 'At the end'), ListPage::col('agrees', 'Check'),
        ], $parts, [
            'map' => function ($r) use ($wrong, $names) {
                $row = ['id' => $r->part_id.'-'.$r->branch_id, 'part_number' => $r->part_number, 'part_number_id' => $r->part_id, 'description' => $r->description, 'branch' => $names[$r->branch_id] ?? '',
                    'agrees' => isset($wrong[$r->part_id.'-'.$r->branch_id]) ? 'Does not agree' : 'Agrees'];
                foreach (['opening', 'received', 'sold', 'used', 'came_back', 'sent_back', 'corrected', 'transferred', 'kits', 'closing'] as $key) {
                    $row[$key] = round((float) $r->{$key}, 2);
                }

                return $row;
            },
            'searchable' => ['parts.part_number', 'parts.description'], 'search' => 'Part number or name…', 'dates' => true, 'sort' => ['parts.part_number' => 'asc'],
            'filters' => ['date_from' => $from, 'date_to' => $to] + array_filter($request->only('category_id', 'brand_id', 'branch_id', 'moved')),
            'picks' => [...$this->branchPick($branches),
                ['key' => 'category_id', 'label' => 'All part types', 'options' => StockFilters::categories()],
                ['key' => 'brand_id', 'label' => 'All brands', 'options' => StockFilters::brands()],
                ['key' => 'moved', 'label' => 'Moved or not', 'options' => [['1', 'Only parts that moved']]],
            ],
            'tiles' => [['label' => 'Things that do not agree', 'value' => $problems->count(), 'type' => 'number', 'tone' => $problems->isEmpty() ? null : 'red']],
            'buttons' => $problems->isEmpty() ? [] : [['label' => 'See what does not agree', 'href' => route('inventory.reconciliation.index', ['show' => 'problems'])]],
            'note' => 'Sold, used, sent back and the rest are counted from the stock history. The check compares that history with the invoices, job cards, goods received, corrections and stock moves themselves.',
        ]);
    }

    private function problems(Request $request, $problems): Response|HttpResponse
    {
        $parts = Part::withTrashed()->whereIn('id', $problems->pluck('part_id'))->get(['id', 'part_number', 'description'])->keyBy('id');
        $names = Branch::pluck('name', 'id');

        return ListPage::show($request, 'inventory', [
            ListPage::col('check', 'What is wrong'), ListPage::col('part_number', 'Part', link: 'part'), ListPage::col('description', 'Description'), ListPage::col('branch', 'Branch'),
            ListPage::col('paper', 'Document', link: '*'), ListPage::col('expected', 'Should be', 'number'), ListPage::col('found', 'Is', 'number'),
        ], $problems->values()->map(fn ($p, $i) => ['id' => $i, 'check' => $p['check'], 'part_number' => $parts[$p['part_id']]->part_number ?? '', 'part_number_id' => $p['part_id'], 'description' => $parts[$p['part_id']]->description ?? '',
            'branch' => $names[$p['branch_id']] ?? '', 'paper' => $p['document'] ? 'Open' : null, 'paper_id' => $p['document_id'], 'paper_type' => $p['document'], 'expected' => $p['expected'], 'found' => $p['found']]), [
                'filters' => ['show' => 'problems'], 'empty' => 'Stock agrees with every document.',
                'buttons' => [['label' => 'Back to the history', 'href' => route('inventory.reconciliation.index')]],
                'note' => 'Nothing here is changed for you. Open the document, then count the part and correct it if the shelf says otherwise.',
            ]);
    }

    private function branchPick(BranchContext $branches): array
    {
        $choices = $branches->choices();

        return $choices->count() < 2 ? [] : [['key' => 'branch_id', 'label' => 'My branch', 'options' => $choices->map(fn ($b) => [$b['id'], $b['name']])->values()->all()]];
    }
}

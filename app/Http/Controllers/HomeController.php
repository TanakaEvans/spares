<?php

namespace App\Http\Controllers;

use App\Models\CustomerReceipt;
use App\Models\GoodsReceivedNote;
use App\Models\JobCardEvent;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\StockAdjustment;
use App\Services\ApprovalList;
use App\Services\BranchContext;
use App\Services\CurrencyService;
use App\Services\FeatureService;
use App\Services\HomeService;
use App\Services\WorkshopQueues;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Home: for everybody who can sign in, so each part shows only what this person may open. */
class HomeController extends Controller
{
    private const FEED = 40; // of each kind

    public function dashboard(Request $request, HomeService $home, ApprovalList $approvals): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'tasks' => $home->tasks($user), 'waiting' => $home->waiting($user), 'money' => $home->money($user), 'approvals' => $approvals->waitingFor($user),
            'workshop' => $this->may($request, 'workshop.dashboard') ? app(WorkshopQueues::class)->short() : null,
        ]);
    }

    /** What happened lately, put together from the documents themselves. */
    public function activity(Request $request, CurrencyService $money): Response|\Symfony\Component\HttpFoundation\Response
    {
        $rows = collect();
        $add = function (string $route, callable $get) use ($request, &$rows) {
            if ($this->may($request, $route)) {
                $rows = $rows->concat($get());
            }
        };
        $row = fn (string $type, int $id, $at, string $number, string $text, ?string $who) => ['id' => "{$type}{$id}", 'at' => $at?->toIso8601String(), 'number' => $number, 'number_id' => $id, 'number_type' => $type, 'text' => $text, 'by' => $who];

        $add('sales.invoices.show', fn () => SalesDocument::seen()->whereIn('document_type', ['invoice', 'credit_note'])->where('status', 'posted')->with('customer:id,name', 'salesperson:id,name')->latest('id')->limit(self::FEED)->get()
            ->map(fn (SalesDocument $d) => $row($d->document_type, $d->id, $d->posted_at ?? $d->created_at, $d->document_number, ($d->document_type === 'invoice' ? 'Sold to ' : 'Given back to ').($d->customer?->name ?? 'a customer').', '.$money->say((float) $d->total_incl), $d->salesperson?->name)));
        $add('finance.receipts.show', fn () => CustomerReceipt::seen()->with('customer:id,name', 'receivedBy:id,name')->latest('id')->limit(self::FEED)->get()
            ->map(fn (CustomerReceipt $r) => $row('receipt', $r->id, $r->created_at, $r->receipt_number, "{$r->customer?->name} paid ".$money->say((float) $r->amount), $r->receivedBy?->name)));
        $add('purchasing.orders.show', fn () => PurchaseOrder::seen()->where('status', '!=', 'draft')->with('supplier:id,name')->latest('id')->limit(self::FEED)->get()
            ->map(fn (PurchaseOrder $p) => $row('purchase_order', $p->id, $p->created_at, $p->po_number, "Ordered from {$p->supplier?->name}", null)));
        $add('purchasing.grns.show', fn () => GoodsReceivedNote::seen()->where('status', 'posted')->with('supplier:id,name', 'receivedBy:id,name')->latest('id')->limit(self::FEED)->get()
            ->map(fn (GoodsReceivedNote $g) => $row('grn', $g->id, $g->posted_at ?? $g->created_at, $g->grn_number, "Goods came in from {$g->supplier?->name}", $g->receivedBy?->name)));
        $add('inventory.adjustments.show', fn () => StockAdjustment::seen()->where('status', 'posted')->with('createdBy:id,name')->latest('id')->limit(self::FEED)->get()
            ->map(fn (StockAdjustment $a) => $row('adjustment', $a->id, $a->posted_at ?? $a->created_at, $a->adjustment_number, 'Stock corrected', $a->createdBy?->name)));
        $add('workshop.jobs.show', fn () => JobCardEvent::whereHas('jobCard', fn ($q) => $q->seen())->with('jobCard:id,job_number', 'user:id,name')->latest('id')->limit(self::FEED)->get()
            ->map(fn (JobCardEvent $e) => ['id' => "event{$e->id}"] + $row('job', $e->job_card_id, $e->created_at, $e->jobCard->job_number, $e->text, $e->user?->name)));

        return ListPage::show($request, 'home', [
            ListPage::col('at', 'When', 'time'), ListPage::col('number', 'What', link: '*'), ListPage::col('text', 'What happened'), ListPage::col('by', 'Who'),
        ], $rows->sortByDesc('at')->take(150)->values(), ['empty' => 'Nothing happened yet that you may see.']);
    }

    public function notifications(Request $request): Response|\Symfony\Component\HttpFoundation\Response
    {
        return ListPage::show($request, 'home', [
            ListPage::col('at', 'When', 'time'), ListPage::col('title', 'Message'), ListPage::col('message', 'More'), ListPage::col('state', 'Read'),
        ], $request->user()->notifications()->latest()->limit(200)->get(), [
            'map' => fn ($n) => ['id' => $n->id, 'at' => $n->created_at->toIso8601String(), 'title' => $n->data['title'] ?? 'Message', 'message' => $n->data['message'] ?? null, 'state' => $n->read_at ? 'Yes' : 'New',
                'actions' => array_values(array_filter([($n->data['url'] ?? null) ? ['label' => 'Open', 'href' => $n->data['url']] : null, $n->read_at ? null : ['label' => 'Mark as read', 'url' => route('notifications.read', $n->id)]]))],
            'buttons' => $request->user()->unreadNotifications()->exists() ? [['label' => 'Mark all as read', 'route' => 'notifications.read-all', 'post' => true]] : [], 'empty' => 'No messages.',
        ]);
    }

    public function actions(Request $request, HomeService $home, ApprovalList $approvals): Response
    {
        $yes = count($approvals->waitingFor($request->user()));

        return Inertia::render('Actions', ['waiting' => [...($yes ? [['label' => 'questions that wait for your yes', 'done' => '', 'route' => 'my-business.approvals.index', 'count' => $yes]] : []), ...$home->waiting($request->user())]]);
    }

    private function may(Request $request, string $route): bool
    {
        return $request->user()->hasRouteAccess($route) && app(FeatureService::class)->routeOpen($route, app(BranchContext::class)->forFeatures());
    }
}

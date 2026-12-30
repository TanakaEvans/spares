<?php

namespace App\Services;

use App\Models\GoodsReceivedNote;
use App\Models\JobCard;
use App\Models\OfflineSale;
use App\Models\PayWay;
use App\Models\PurchaseOrder;
use App\Services\Portal\PortalOrders;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\SupplierInvoice;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Where a person starts and what they see on Home: the landing screen for
 * their role, their everyday tasks, and the work waiting for them. Everything
 * is filtered by the same route permissions the server enforces.
 */
class HomeService
{
    public function __construct(private readonly SettingsService $settings, private readonly FeatureService $features, private readonly BranchContext $branches, private readonly MoneyTodayService $money, private readonly PayWayService $ways) {}

    /** The route a user lands on after signing in. */
    public function landingRoute(User $user): string
    {
        if ($this->settings->get('general.start_on_own_work')) {
            foreach (config('navigation.landing') as $role => $route) {
                if ($user->hasRole($role) && $this->mayOpen($user, $route)) {
                    return $route;
                }
            }
        }

        return 'dashboard';
    }

    /** The first screen of a module this user may open; Home when there is none. */
    public function moduleRoute(User $user, string $module): string
    {
        $screens = config("navigation.modules.{$module}") ?? [config("navigation.moved.{$module}")];

        return collect($screens)->first(fn (?string $r) => $r !== null && $this->mayOpen($user, $r)) ?? 'dashboard';
    }

    /** @return list<array{label:string,route:string,icon:string}> */
    public function tasks(User $user): array
    {
        $role = collect(array_keys(config('navigation.home')))->first(fn (string $r) => $user->hasRole($r)) ?? 'default';
        if (in_array($role, ['default', 'Manager', 'Branch manager'], true) && $this->features->enabled('workshop', $this->branches->forFeatures()) && ! $this->features->enabled('sales.counter', $this->branches->forFeatures())) {
            $list = config('navigation.home_workshop');
        }

        return collect($list ?? config("navigation.home.{$role}"))
            ->filter(fn (array $t) => $this->mayOpen($user, $t['route']))->values()->all();
    }

    /** @return list<array{label:string,done:string,route:string,count:int,params?:array}> */
    public function waiting(User $user): array
    {
        $items = [
            [
                'ability' => 'purchasing.grns.create', 'route' => 'purchasing.grns.index',
                'label' => 'orders still to be received', 'done' => 'No orders to receive',
                'count' => fn () => PurchaseOrder::seen()->whereIn('status', ['submitted', 'confirmed', 'partial'])->count(),
            ],
            [
                'ability' => 'inventory.reorder.index', 'route' => 'inventory.reorder.index',
                'label' => 'parts running low', 'done' => 'No parts running low',
                'count' => fn () => StockLevel::seen()->where('reorder_point', '>', 0)
                    ->whereRaw('(qty_on_hand - qty_reserved) <= reorder_point')->count(),
            ],
            [
                'ability' => 'purchasing.invoices.create', 'route' => 'purchasing.invoices.index',
                'label' => 'deliveries without a supplier invoice', 'done' => 'Every delivery has its supplier invoice',
                'count' => fn () => GoodsReceivedNote::seen()->where('status', 'posted')
                    ->whereNotIn('id', SupplierInvoice::whereIn('status', ['matched', 'posted'])->select('grn_id'))->count(),
            ],
            [
                'ability' => 'workshop.parts.hand-over', 'route' => 'workshop.parts.index',
                'label' => 'parts for jobs to hand over', 'done' => 'No job waits for a part',
                'count' => fn () => app(JobPartsService::class)->queue($this->branches->seen())->where('status', '!=', 'wanted')->count(),
            ],
            [
                'ability' => 'sales.online-orders.accept', 'route' => 'sales.online-orders.index',
                'label' => 'online orders to answer', 'done' => 'No online order waits',
                'count' => fn () => SalesDocument::seen()->where('from_portal', true)->where('status', PortalOrders::WAITING)->count(),
            ],
            [
                'ability' => 'workshop.jobs.invoice', 'route' => 'workshop.jobs.index', 'params' => ['status' => 'completed'],
                'label' => 'finished jobs to invoice', 'done' => 'No finished jobs to invoice',
                'count' => fn () => JobCard::seen()->where('status', 'completed')->count(),
            ],
            [
                'ability' => 'workshop.follow-ups.contact', 'route' => 'workshop.follow-ups.index',
                'label' => 'customers to call about their car', 'done' => 'Nobody to call about their car',
                'count' => fn () => array_sum(app(FollowUpService::class)->counts()),
            ],
            [
                'ability' => 'finance.owed-to-us.promise', 'route' => 'finance.owed-to-us.index', 'params' => ['show' => 'promised'],
                'label' => 'customers promised to pay by today', 'done' => 'No promises to pay for today',
                'count' => fn () => $this->money->promisedToday($this->branches->seen()),
            ],
            [
                'ability' => 'finance.expenses.create', 'route' => 'finance.repeating-bills.index',
                'label' => 'repeating bills to pay soon', 'done' => 'No repeating bills due soon',
                'count' => fn () => $this->money->repeatingDue($this->branches->seen())->count(),
            ],
            [
                'ability' => 'sales.offline.checked', 'route' => 'sales.offline.index',
                'label' => 'sales made without internet to look at', 'done' => 'No offline sales to look at',
                'count' => fn () => OfflineSale::seen()->toCheck()->count(),
            ],
            [
                'ability' => 'finance.takings.store', 'route' => 'finance.takings.index',
                'label' => 'tills with too much money in them', 'done' => 'No till is too full',
                'count' => fn () => count($this->money->fullTills($this->branches->seen())),
            ],
            [
                'ability' => 'admin.currencies.rates.store', 'route' => 'admin.currencies.index',
                'label' => 'exchange rates to enter for today', 'done' => 'Today\'s exchange rates are in',
                'count' => fn () => count($this->ways->withoutTodaysRate()), 'only' => fn () => PayWay::where('is_active', true)->exists(),
            ],
        ];

        return collect($items)
            ->filter(fn (array $i) => $this->mayOpen($user, $i['ability']) && $this->mayOpen($user, $i['route']) && (! isset($i['only']) || $i['only']()))
            ->map(fn (array $i) => [...collect($i)->except('ability', 'only')->all(), 'count' => $i['count']()])
            ->values()->all();
    }

    /** One line for whoever may see the money: what we have, who owes us, whom we owe. @return array{have:float,owed:float,late:float,owe:float}|null */
    public function money(User $user): ?array
    {
        return $this->mayOpen($user, 'finance.today') ? $this->money->short($user, $this->branches->seen()) : null;
    }

    private function mayOpen(User $user, string $route): bool
    {
        return Route::has($route) && $user->hasRouteAccess($route) && $this->features->routeOpen($route, $this->branches->forFeatures());
    }
}

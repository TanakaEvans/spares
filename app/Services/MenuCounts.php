<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\JobCardEstimate;
use App\Models\JobCardPart;
use App\Models\PurchaseRequisition;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Portal\PortalOrders;

/**
 * The small numbers on menu entries that are queues: how many wait for a person
 * (docs/design/module-map/PLAN.md §4). Only the entries listed here get a number;
 * each count must stay one cheap query, because they travel with every page.
 */
class MenuCounts
{
    public function __construct(private readonly FeatureService $features, private readonly BranchContext $branches) {}

    /** @return array<string, int> route name => how many wait (zeros left out) */
    public function for(User $user): array
    {
        if ($this->branches->currentOrNull() === null) {
            return [];
        }
        $hidden = $this->features->hiddenRoutes($this->branches->forFeatures());
        $counts = [];
        foreach ($this->queues() as $route => $count) {
            if ($user->mayUse($route) && ! in_array($route, $hidden, true) && ($n = $count($user)) > 0) {
                $counts[$route] = $n;
            }
        }

        return $counts;
    }

    /** @return array<string, \Closure(User): int> */
    private function queues(): array
    {
        return [
            // Needs a yes from somebody with authority.
            'my-business.approvals.index' => fn (User $u) => count(app(ApprovalList::class)->waitingFor($u)),
            // Unusual things nobody has looked at.
            'my-business.alerts.index' => fn (User $u) => Alert::query()->seen()->whereNull('seen_at')
                ->when(! $u->mayUse('see.cost'), fn ($q) => $q->whereNotIn('kind', ExceptionAlerts::ABOUT_COST))->count(),
            // Customers who ordered online and wait for a yes or no.
            'sales.online-orders.index' => fn () => SalesDocument::seen()->where('from_portal', true)->where('status', PortalOrders::WAITING)->count(),
            // Approved requisitions with something still to order, for whoever orders.
            'purchasing.requisitions.index' => fn (User $u) => PurchaseRequisition::seesAll($u) ? PurchaseRequisition::seen()->toOrder()->count() : 0,
            // Quotations sent, no answer written down yet.
            'workshop.estimates.waiting' => fn () => JobCardEstimate::where('status', 'sent')->whereHas('jobCard', fn ($q) => $q->seen())->count(),
            // Parts that jobs wait for (the same lines JobPartsService::queue() shows).
            'workshop.parts.index' => fn () => JobCardPart::whereIn('status', JobCardPart::WAITING)->whereHas('jobCard', fn ($q) => $q->seen())
                ->where(fn ($q) => $q->whereRaw('coalesce(qty_kept, 0) < qty')->orWhereHas('jobCard', fn ($j) => $j->where('status', '!=', 'booked')))->count(),
            // Cars at the end of the line (WorkshopQueues is the one place that defines them).
            'workshop.quality' => fn () => app(WorkshopQueues::class)->quality()->count(),
            'workshop.ready' => fn () => app(WorkshopQueues::class)->ready()->count(),
        ];
    }
}

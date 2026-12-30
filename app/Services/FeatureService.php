<?php

namespace App\Services;

use App\Fiscal\Models\FiscalDevice;
use App\Models\Branch;
use App\Models\DeliveryNote;
use App\Models\ImportShipment;
use App\Models\JobCard;
use App\Models\Layby;
use App\Models\StockTransfer;
use App\Models\TillShift;
use App\Models\WarrantyClaim;
use Illuminate\Support\Facades\Route;

/**
 * Which parts of SparesPro this business uses. Order of the checks:
 * the plan allows it → the switches it depends on are on → the switch itself
 * (branch, then whole business) → the default for this type of business.
 *
 * Without a branch the answer is for the business as a whole: on when it is
 * on anywhere, so one branch with a workshop keeps the Workshop menu.
 */
class FeatureService
{
    public const TYPES = ['spares', 'both', 'workshop'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly EntitlementService $plan,
    ) {}

    public function enabled(string $key, Branch|int|null $branch = null): bool
    {
        $feature = config('features')[$key] ?? null;
        if (! $feature || ! $this->plan->allows($key)) {
            return false;
        }
        if (! $this->offered($feature)) {
            return false;
        }
        foreach ($feature['requires'] ?? [] as $parent) {
            if (! $this->enabled($parent, $branch)) {
                return false;
            }
        }
        if ($branch === null && ($feature['per_branch'] ?? false)) {
            return $this->chosen($key) || collect($this->settings->branchValues("feature.{$key}"))->contains(true);
        }

        return $this->chosen($key, $branch);
    }

    /** Some switches exist only in a country that has the duty. */
    public function offered(array $feature): bool
    {
        return ! isset($feature['country']) || app(CountryService::class)->fact($feature['country']) !== null;
    }

    /** What the owner chose, before the plan and parent switches are looked at. */
    public function chosen(string $key, Branch|int|null $branch = null): bool
    {
        return $this->settings->get("feature.{$key}", $branch) ?? $this->default($key);
    }

    public function default(string $key, ?string $type = null): bool
    {
        $default = config('features')[$key]['default'];

        return $default === 'branches'
            ? Branch::where('status', 'active')->count() > 1
            : $default[$type ?? $this->type()];
    }

    public function type(): string
    {
        return $this->settings->get('business.type');
    }

    /** @return list<string> */
    public function on(Branch|int|null $branch = null): array
    {
        return array_values(array_filter(array_keys(config('features')), fn (string $k) => $this->enabled($k, $branch)));
    }

    /** The switch that owns a route; null when the route is always there. */
    public function forRoute(string $route): ?string
    {
        $owner = null;
        $longest = 0;
        foreach (config('features') as $key => $feature) {
            foreach ($feature['routes'] as $pattern) {
                if (strlen($pattern) > $longest && fnmatch($pattern, $route)) {
                    [$owner, $longest] = [$key, strlen($pattern)];
                }
            }
        }

        return $owner;
    }

    public function routeOpen(string $route, Branch|int|null $branch = null): bool
    {
        $key = $this->forRoute($route);

        return $key === null || self::staysOpen($route) || $this->enabled($key, $branch);
    }

    /** Documents already made can always be read and printed. */
    public static function staysOpen(string $route): bool
    {
        return (bool) preg_match('/\.(show|print)$/', $route);
    }

    /** @return list<string> every route switched off now, for the menus and buttons */
    public function hiddenRoutes(Branch|int|null $branch = null): array
    {
        $on = array_flip($this->on($branch));

        // The owner's rule: orders only from what somebody asked for or what runs low (18.7).
        $ruled = app(BusinessRules::class)->isOn('orders_from_request', $branch) ? ['purchasing.orders.create', 'purchasing.orders.store'] : [];

        return collect(array_keys(Route::getRoutes()->getRoutesByName()))
            ->filter(fn (string $r) => ! self::staysOpen($r) && ($key = $this->forRoute($r)) !== null && ! isset($on[$key]))
            ->concat($ruled)->unique()->values()->all();
    }

    /**
     * Unfinished work that switching this off would leave stranded.
     *
     * @return list<array{label:string,url:string}>
     */
    public function unfinished(string $key, ?int $branchId = null): array
    {
        if ($key === 'money.fiscal') {
            return FiscalDevice::whereNotNull('starts_on')->with('branch')->get()->map(fn ($d) => ['label' => "{$d->branch->name} gives fiscal receipts", 'url' => route('my-business.fiscal', ['branch' => $d->branch_id])])->all();
        }
        if ($key === 'business.companies') {
            return app(Companies::class)->many() ? app(Companies::class)->all()->map(fn ($c) => ['label' => $c->name, 'url' => route('admin.companies.show', $c)])->all() : [];
        }
        [$query, $name, $route] = match ($key) {
            'workshop' => [JobCard::whereNotIn('status', JobCard::OVER), 'job_number', 'workshop.jobs.show'],
            'workshop.bookings' => [JobCard::where('status', 'booked'), 'job_number', 'workshop.jobs.show'],
            'workshop.clocking' => [JobCard::whereHas('timeLogs', fn ($q) => $q->whereNull('clock_off')), 'job_number', 'workshop.jobs.show'],
            'workshop.estimates' => [JobCard::whereHas('estimates', fn ($q) => $q->whereIn('status', ['draft', 'sent'])), 'job_number', 'workshop.jobs.show'],
            'workshop.warranty' => [WarrantyClaim::whereNotIn('status', ['credited', 'rejected', 'closed']), 'claim_number', 'workshop.warranty.show'],
            'money.shifts' => [TillShift::whereNull('closed_at')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->with('user:id,name'), 'words', 'finance.shifts.show'],
            'sales.laybys' => [Layby::where('status', 'active'), 'layby_number', 'sales.laybys.show'],
            'sales.deliveries' => [DeliveryNote::where('status', 'dispatched'), 'delivery_number', 'sales.delivery-notes.show'],
            'stock.multi_branch' => [StockTransfer::where('status', 'dispatched'), 'transfer_number', 'inventory.transfers.show'],
            'buy.imports' => [ImportShipment::where('status', '!=', 'received'), 'shipment_ref', 'purchasing.imports.show'],
            default => [null, null, null],
        };
        if ($query && $branchId && in_array($key, ['workshop', 'workshop.bookings', 'workshop.clocking', 'workshop.estimates'], true)) {
            $query->where('branch_id', $branchId);
        }

        return $query ? $query->latest('id')->limit(5)->get()
            ->map(fn ($m) => ['label' => (string) $m->{$name}, 'url' => route($route, $m)])->all() : [];
    }
}

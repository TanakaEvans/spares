<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Platform\Http\ConsoleProps;
use App\Platform\Http\ShopProps;
use App\Services\BranchContext;
use App\Services\CountryService;
use App\Services\CurrencyService;
use App\Services\DocumentIdentityService;
use App\Services\FeatureService;
use App\Services\LicenceService;
use App\Services\MenuCounts;
use App\Services\PageGuideService;
use App\Services\PayWayService;
use App\Services\PricingService;
use App\Support\BrandFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    /** Our own console is a separate page with its own code; shops never load it. */
    public function rootView(Request $request): string
    {
        return match (true) {
            $this->isConsole($request) => 'console',
            $this->isPortal($request) => 'portal',
            default => $this->rootView,
        };
    }

    private function isConsole(Request $request): bool
    {
        return str_starts_with((string) $request->route()?->getName(), 'platform.');
    }

    /** The trade portal: pages for customers, with nothing of the shop's own screens in them. */
    private function isPortal(Request $request): bool
    {
        return str_starts_with((string) $request->route()?->getName(), 'portal.');
    }

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($this->isConsole($request)) {
            return [...parent::share($request), ...app(ConsoleProps::class)->share($request)];
        }

        if ($this->isPortal($request)) {
            return [
                ...parent::share($request),
                'currency' => fn () => $this->baseCurrency(),
                'shop' => function () {
                    $who = app(DocumentIdentityService::class)->for(Auth::guard('portal')->user()?->branch_id);

                    return ['name' => ($who['trading_name'] ?? null) ?: ($who['name'] ?? ''), 'phone' => $who['phone'] ?? null, 'logo' => BrandFiles::url(Company::query()->value('logo')), 'vat' => app(PricingService::class)->vatRate() > 0];
                },
                'me' => fn () => ($p = Auth::guard('portal')->user()) ? ['id' => $p->id, 'name' => $p->name, 'customer' => $p->customer->name] : null,
                'flash' => ['success' => fn () => $request->session()->get('success'), 'error' => fn () => $request->session()->get('error')],
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? $request->user()->load('roles') : null,
                // Route names this user may open ('*' = everything). Screens hide
                // what the user may not do; EnforceRoutePermission still enforces.
                'routes' => fn () => $request->user()
                    ? ($request->user()->hasRole('Superuser') ? ['*'] : $request->user()->getAccessibleRoutes())
                    : [],
            ],
            // The base currency, captured once (10.12) and used by MoneyDisplay everywhere.
            'currency' => fn () => $this->baseCurrency(),
            // Ways to pay beside cash, card and EFT, with today's rates; null when there are none.
            'payWays' => fn () => $request->user() && ($at = app(BranchContext::class)->currentOrNull()) ? app(PayWayService::class)->forScreen($at->id) : null,
            // The business identity, captured once under System Admin › Company and
            // reused everywhere (login branding, headers, titles).
            'company' => fn () => ($c = Company::query()->first(['name', 'trading_name', 'logo', 'city']))
                ? $c->toArray() + ['logo_url' => BrandFiles::url($c->logo)] : null,
            // Many businesses on one server: screens about the server are left out.
            // On its own server: screens about our hosting are left out.
            'hosted' => ['on' => tenant() !== null, 'hidden' => tenant() ? config('tenancy.server_screens') : ['my-business.plan', 'my-business.support', 'help.ask', ...(app(LicenceService::class)->used() ? [] : ['my-business.licence'])]],
            'platform' => fn () => tenant() && $request->user() ? app(ShopProps::class)->for($request->user()) : null,
            'licence' => fn () => tenant() || ! $request->user() ? null : app(LicenceService::class)->state(),
            // The branch switcher; null with one branch.
            'branchBar' => fn () => $request->user() ? app(BranchContext::class)->forScreen() : null,
            // The small "how many wait" numbers on menu entries that are queues (MenuCounts).
            'navCounts' => fn () => $request->user() ? app(MenuCounts::class)->for($request->user()) : null,
            // What this business uses (Settings › What we do). `hidden`: routes to leave out of menus and buttons.
            'features' => fn () => $request->user() ? $this->features($request) : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            // Every page's collapsible guide (docs/design/page-guide.md) —
            // resolved automatically from the current route name.
            'pageGuide' => fn () => app(PageGuideService::class)
                ->contentFor($request->route()?->getName()),
            // The bell (10.13): unread count + latest few, on every page.
            'notifications' => fn () => $request->user() ? [
                'unread' => $request->user()->unreadNotifications()->count(),
                'latest' => $request->user()->notifications()->latest()->limit(7)->get()
                    ->map(fn ($n) => [
                        'id' => $n->id,
                        'title' => $n->data['title'] ?? 'Notification',
                        'message' => $n->data['message'] ?? null,
                        'url' => $n->data['url'] ?? null,
                        'severity' => $n->data['severity'] ?? 'info',
                        'read' => $n->read_at !== null,
                        'when' => $n->created_at->diffForHumans(short: true),
                    ]),
            ] : null,
        ];
    }

    private function features(Request $request): array
    {
        $features = app(FeatureService::class);
        $branch = app(BranchContext::class)->forFeatures();
        $key = $features->forRoute((string) $request->route()?->getName());

        return [
            'on' => $features->on($branch),
            'hidden' => $features->hiddenRoutes($branch),
            // An old document of something switched off: may be read, not changed.
            'read_only' => $key !== null && ! $features->enabled($key, $branch),
        ];
    }

    /** @return array{code:string,symbol:string,decimals:int} */
    private function baseCurrency(): array
    {
        try {
            $base = app(CurrencyService::class)->base();

            return ['code' => $base->code, 'symbol' => $base->symbol, 'decimals' => (int) $base->decimal_places];
        } catch (\Throwable) {
            // Before the first set-up: what the books of this country will be kept in.
            $countries = app(CountryService::class);
            $code = $countries->find((string) config('setup.company.country')) ?? 'ZW';

            return ['code' => $countries->fact('currency', null, $code), 'symbol' => $countries->fact('currency_symbol', null, $code), 'decimals' => 2];
        }
    }
}

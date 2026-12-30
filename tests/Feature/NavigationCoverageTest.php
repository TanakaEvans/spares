<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The sidebar contract (docs/design/navigation-and-layout.md §2):
 * every route a menu points at exists, and every screen is reachable from a
 * menu — no orphan pages that users can only find by typing a URL.
 */
class NavigationCoverageTest extends TestCase
{
    /** Screens deliberately NOT in a sidebar, each with its reason. */
    private const NOT_IN_A_MENU = [
        'my-business.connections.try' => 'a button on Connections',
        'my-business.fiscal.sample' => 'a printed sample, from step 5 of Fiscal receipts',
        'brand.logo' => 'an image, not a screen',
        'dashboard' => 'Home, first on the module bar',
        'offline.app' => 'opens by itself when the internet is down',
        'sales.pos.offline.data' => 'data for the till, not a screen',
        'welcome' => 'public landing',
        'guide.index' => 'top-bar Guide icon',
        'settings.index' => 'legacy redirect to admin.settings.index',
        'system.settings' => 'legacy redirect to admin.settings.index',
        'documents.send.prepare' => 'the Send window on a document',
        'papers.show' => 'what a customer opens from the link we sent',
        'verify.document' => 'public QR verification page',
        'vehicle-ref.fitment.vehicles' => 'JSON lookup for the fitment vehicle picker, not a screen',
        'purchasing.returns.create' => 'button on Send goods back',
        'purchasing.requisitions.create' => 'button on Purchase Requisitions',
        'sales.quotes.create' => 'button on Quotes',
        'sales.orders.create' => 'button on Customer orders',
        'sales.laybys.create' => 'button on Lay-bys',
        'sales.kits.create' => 'button on Service kits',
        'suppliers.pricelists.changes' => 'opened from Supplier prices',
        'sales.price-rules.try' => 'JSON for the Try it box on Price rules, not a screen',
        'inventory.phone.count' => 'opened from With a phone',
        'inventory.phone.left' => 'data for the counting phone',
        'inventory.phone.find' => 'data for the counting phone',
        'purchasing.grns.phone' => 'opened from With a phone',
        'inventory.stock-takes.create' => 'button on Count stock',
        'customers.create' => 'button on Customers',
        'suppliers.create' => 'button on Suppliers',
        'finance.payments.create' => 'button on Pay suppliers',
        'finance.expenses.create' => 'top button of the Money menu',
        'finance.journals.create' => 'button on Journals',
        'workshop.jobs.print' => 'paper, not a screen',
        'workshop.notes.photo' => 'a photo, not a screen',
        'workshop.my-jobs.parts' => 'JSON lookup for My jobs, not a screen',
        'workshop.bookings.create' => 'button on Bookings',
        'workshop.vehicles.create' => 'button on Cars',
        'workshop.vehicles.models' => 'JSON lookup for the car form, not a screen',
        'workshop.warranty.fitted' => 'JSON lookup for the claim form, not a screen',
        'auth.users.create' => 'primary button on People',
        'admin.branches.create' => 'primary button on Branches',
        'admin.companies.create' => 'primary button on Companies',
        'admin.departments.create' => 'primary button on Departments',
        'admin.employees.create' => 'primary button on Employees',
        'admin.sections.create' => 'primary button on Sections',
    ];

    /** @return array<string, list<string>> nav file => route names */
    private function navRoutes(): array
    {
        $out = [];
        foreach (glob(resource_path('js/nav/*.js')) as $file) {
            if (basename($file) === 'index.js') {
                continue;
            }
            preg_match_all("/route:\s*'([^']+)'/", file_get_contents($file), $m);
            $out[basename($file)] = array_values(array_unique($m[1]));
        }

        return $out;
    }

    public function test_every_sidebar_item_points_at_a_real_route(): void
    {
        $missing = [];
        foreach ($this->navRoutes() as $file => $routes) {
            foreach ($routes as $name) {
                if (! Route::has($name)) {
                    $missing[] = "{$file}: {$name}";
                }
            }
        }

        $this->assertSame([], $missing, 'Sidebar items point at routes that do not exist.');
    }

    public function test_every_screen_is_reachable_from_a_sidebar(): void
    {
        $inMenus = array_merge(...array_values($this->navRoutes()));
        $skip = '/(export|print|pdf|lookup|download|template|search|feed|palette|^help\.|^api\.|login|logout|password\.|verification|sanctum|ignition|debugbar|storage)/';

        $orphans = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $r) => in_array('GET', $r->methods(), true))
            ->filter(fn (LaravelRoute $r) => $r->getName() && ! str_contains($r->uri(), '{'))
            ->map(fn (LaravelRoute $r) => $r->getName())
            ->reject(fn (string $n) => preg_match($skip, $n) === 1)
            ->reject(fn (string $n) => in_array($n, $inMenus, true) || array_key_exists($n, self::NOT_IN_A_MENU) || str_starts_with($n, 'platform.') || str_starts_with($n, 'portal.') || str_starts_with($n, 'work.'))
            ->values()
            ->all();

        $this->assertSame([], $orphans, 'Screens no sidebar links to — add them to a resources/js/nav config (or justify in NOT_IN_A_MENU).');
    }

    /** @return array{key: string, items: list<string>} the menu's module key and its items, without the top button */
    private function menu(string $file): array
    {
        $js = file_get_contents($file);
        preg_match("/moduleKey: '([^']+)'/", $js, $key);
        preg_match_all("/route: '([^']+)', icon:/", $js, $m);

        return ['key' => $key[1], 'items' => $m[1]];
    }

    private function menus(): array
    {
        return collect(glob(resource_path('js/nav/*.js')))
            ->reject(fn (string $f) => in_array(basename($f), ['index.js', 'home.js'], true)) // Home is not one of the seven
            ->map(fn (string $f) => $this->menu($f))->pluck('items', 'key')->all();
    }

    public function test_there_are_seven_menus_and_the_server_knows_every_screen_in_them(): void
    {
        $menus = $this->menus();
        $server = config('navigation.modules');

        $this->assertCount(7, $menus);
        $this->assertEqualsCanonicalizing(array_keys($menus), array_keys($server));
        foreach ($menus as $key => $items) {
            $this->assertEqualsCanonicalizing($items, $server[$key], "config/navigation.php is out of step with the {$key} menu.");
        }
    }

    public function test_every_menu_screen_can_be_found_in_the_search(): void
    {
        $missing = array_diff([...array_merge(...array_values($this->menus())), ...$this->menu(resource_path('js/nav/home.js'))['items']], array_column(config('search_pages'), 'route'));

        $this->assertSame([], array_values($missing), 'Add these screens to config/search_pages.php.');
    }

    public function test_only_the_agreed_screens_sit_in_two_menus(): void
    {
        $twice = collect($this->menus())->flatten()->duplicates()->sort()->values()->all();

        $this->assertSame(['finance.receipts.index', 'finance.reports.income-statement', 'finance.shifts.index', 'imports.index', 'inventory.reorder.index', 'vehicle-ref.fitment', 'workshop.parts.index'], $twice);
    }

    public function test_landing_and_home_buttons_point_at_real_routes(): void
    {
        $routes = [
            ...array_values(config('navigation.landing')),
            ...array_values(config('navigation.moved')),
            ...collect(config('navigation.home'))->flatten(1)->pluck('route')->all(),
        ];

        foreach ($routes as $name) {
            $this->assertTrue(Route::has($name), "{$name} does not exist.");
        }
    }

    /** A page's own data wins over shared data of the same name, and the frame around every page then breaks. */
    public function test_no_page_uses_a_name_of_the_shared_data(): void
    {
        preg_match_all("/^            '([A-Za-z]+)' => /m", file_get_contents(app_path('Http/Middleware/HandleInertiaRequests.php')), $shared);
        $this->assertContains('branchBar', $shared[1]);
        $clashes = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http/Controllers'))) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all("/^            '([A-Za-z]+)' => /m", file_get_contents($file->getPathname()), $own);
            foreach (array_intersect($own[1], ['auth', 'branchBar', 'features', 'flash', 'hosted', 'notifications', 'pageGuide', 'platform']) as $name) {
                $clashes[] = $file->getFilename().': '.$name;
            }
        }
        $this->assertSame([], $clashes);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemRouteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Each role starts on its own work, Home shows only what the person may do,
 * and links to the retired module pages open a real screen.
 */
class RoleHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        foreach (['Superuser', 'Admin', 'Manager', 'Cashier', 'Buyer', 'Accountant', 'Workshop', 'Inventory Clerk'] as $name) {
            Role::create(['name' => $name, 'description' => $name]);
        }
        (new SystemRouteSeeder)->run();
        (new RolePermissionSeeder)->run();
    }

    private function user(?string $role): User
    {
        $user = User::factory()->create(['password' => bcrypt('Secret#123'), 'password_changed_at' => now(), 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('name', $role)->value('id'));
        }

        return $user;
    }

    private function signIn(User $user)
    {
        return $this->post('/login', ['login' => $user->username ?? $user->email, 'username' => $user->username, 'email' => $user->email, 'password' => 'Secret#123']);
    }

    public function test_each_role_lands_on_its_own_work(): void
    {
        $expected = [
            'Cashier' => 'sales.pos', 'Buyer' => 'inventory.reorder.index', 'Workshop' => 'workshop.dashboard',
            'Manager' => 'my-business.overview', 'Accountant' => 'dashboard', 'Inventory Clerk' => 'dashboard', 'Superuser' => 'my-business.overview',
        ];
        foreach ($expected as $role => $route) {
            $this->signIn($this->user($role))->assertRedirect(route($route));
            $this->post('/logout');
        }
    }

    public function test_the_landing_can_be_switched_off(): void
    {
        app(SettingsService::class)->set('general.start_on_own_work', false);

        $this->signIn($this->user('Cashier'))->assertRedirect(route('dashboard'));
    }

    public function test_every_home_button_is_allowed_for_the_role_it_is_offered_to(): void
    {
        foreach (array_diff(array_keys(config('navigation.home')), ['default']) as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('dashboard'))->assertOk()
                ->assertInertia(fn ($page) => $page->component('Dashboard')
                    ->has('tasks', count(config("navigation.home.{$role}"))));
        }
    }

    public function test_waiting_list_counts_open_orders_for_the_store_but_not_for_a_cashier(): void
    {
        $branch = Branch::factory()->create();
        $supplier = Supplier::create(['supplier_number' => 'SUPP-1', 'name' => 'Sparepro', 'payment_terms_days' => 30]);
        foreach (['submitted', 'draft'] as $i => $status) {
            PurchaseOrder::create(['po_number' => "PO-{$i}", 'branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'order_date' => now(), 'status' => $status]);
        }

        $this->actingAs($this->user('Inventory Clerk'))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('waiting.0.route', 'purchasing.grns.index')->where('waiting.0.count', 1));
        $this->actingAs($this->user('Cashier'))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('waiting', fn ($w) => collect($w)->pluck('route')->all() === ['sales.online-orders.index']));
    }

    public function test_old_module_links_open_a_screen_the_user_may_see(): void
    {
        $super = $this->user('Superuser');
        foreach (['sales' => 'sales.pos', 'customers' => 'customers.index', 'suppliers' => 'suppliers.index', 'vehicle-reference' => 'vehicle-ref.fitment', 'inventory' => 'inventory.parts.index'] as $key => $route) {
            $this->actingAs($super)->get("/modules/{$key}")->assertRedirect(route($route));
        }
        $this->actingAs($super)->get('/modules/nonsense')->assertNotFound();

        // A cashier has no VAT, bank or journals: Finance opens on what they do have.
        $this->actingAs($this->user('Cashier'))->get('/modules/finance')->assertRedirect(route('finance.receipts.index'));
        $this->actingAs($this->user('Workshop'))->get('/modules/system-admin')->assertRedirect(route('dashboard'));
    }

    public function test_every_menu_screen_opens(): void
    {
        $this->seed();
        $this->setSetting('feature.workshop.clocking', true); // off by themselves
        $this->setSetting('feature.workshop.estimates', true);
        $this->setSetting('feature.money.shifts', true);
        $super = $this->user('Superuser');

        $broken = [];
        foreach (collect(config('navigation.modules'))->flatten()->unique()
            ->diff(['my-business.fiscal']) // only in a country with that duty: FiscalConnectTest
            ->diff(tenant() ? config('tenancy.server_screens') : ['my-business.plan', 'my-business.support', 'my-business.licence']) as $route) {
            $status = $this->actingAs($super)->get(route($route))->getStatusCode();
            if ($status !== 200) {
                $broken[] = "{$route}: {$status}";
            }
        }

        $this->assertSame([], $broken);
    }
}

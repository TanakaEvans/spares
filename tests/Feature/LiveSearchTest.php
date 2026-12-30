<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SuperuserSeeder;
use Database\Seeders\SystemRouteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Long lists are searched while typing: in drop-downs, in lists, and for customers beyond the first page of names. */
class LiveSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_drop_down_is_the_shared_one(): void
    {
        $plain = [];
        foreach (Finder::create()->files()->in(resource_path('js'))->name('*.jsx')->notPath('Components/Select.jsx')->notName('offline.jsx') as $file) {
            if (preg_match('/<select\b/', $file->getContents())) {
                $plain[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $plain, 'Use <Select> from Components/Select.jsx: a long list can then be searched.');
    }

    public function test_the_last_of_many_customers_can_be_found_by_who_writes_the_note(): void
    {
        $this->seed([SystemRouteSeeder::class, SuperuserSeeder::class, RolePermissionSeeder::class]);
        $at = now();
        Customer::insert(collect(range(1, 230))->map(fn (int $i) => ['customer_number' => "C-{$i}", 'name' => sprintf('Customer %03d', $i), 'is_active' => true, 'is_walk_in' => false, 'created_at' => $at, 'updated_at' => $at])->all());
        $last = Customer::create(['customer_number' => 'C-999', 'name' => 'Zvishavane Haulage', 'phone' => '0772 555 111', 'is_active' => true]);
        Customer::create(['customer_number' => 'C-998', 'name' => 'Zvishavane walk-in', 'is_walk_in' => true, 'is_active' => true]);

        foreach (['sales.delivery-notes.customer-lookup' => 'Manager', 'customers.comms.customer-lookup' => 'Cashier'] as $route => $role) {
            $user = User::factory()->create(['password_changed_at' => now()]);
            $user->roles()->attach(Role::where('name', $role)->firstOrFail());
            $this->actingAs($user)->getJson(route($route, ['q' => 'zvisha']))->assertOk()->assertJsonCount(1, 'customers')->assertJsonPath('customers.0.id', $last->id);
            $this->getJson(route($route, ['q' => '555 111']))->assertJsonPath('customers.0.id', $last->id);
            $this->getJson(route($route, ['q' => 'z']))->assertJsonCount(0, 'customers');
        }
    }
}

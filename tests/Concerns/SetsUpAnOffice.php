<?php

namespace Tests\Concerns;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\SalesPostingService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/** A seeded business with two branches, a stocked part and an owner. */
trait SetsUpAnOffice
{
    private Branch $north;

    private Branch $south;

    private Part $part;

    private Customer $customer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(DatabaseSeeder::class);
        $this->north = Branch::where('is_main_branch', true)->firstOrFail();
        $this->south = Branch::create([...$this->north->only('company_id'), 'name' => 'South shop', 'code' => 'SOU-01', 'status' => 'active', 'is_main_branch' => false]);
        $this->part = Part::factory()->create(['part_number' => 'OFFICE-1']);
        PriceListItem::create(['price_list_id' => PriceList::where('is_default', true)->value('id'), 'part_id' => $this->part->id, 'price' => 100]);
        $this->customer = Customer::create(['customer_number' => 'C-9', 'type' => 'business', 'name' => 'Account Customer', 'phone' => '0821112222', 'address' => 'Secret Street 5', 'payment_terms_days' => 30, 'credit_limit' => 100000]);
        foreach ([$this->north, $this->south] as $branch) {
            app(StockLedgerService::class)->post($this->part->id, $branch, 'OPENING_BALANCE', 50, 40, 'Test', 1);
        }
        $this->owner = $this->person('Superuser');
    }

    private function person(string $role, ?Branch $at = null, string $password = 'password'): User
    {
        $user = User::factory()->create(['password_changed_at' => now(), 'password' => Hash::make($password)]);
        $user->roles()->attach(Role::where('name', $role)->value('id'));
        $user->branches()->attach(($at ?? $this->north)->id, ['is_home' => true]);

        return $user;
    }

    private function sale(Branch $at, float $qty, string $method = 'cash', ?User $by = null): SalesDocument
    {
        return app(SalesPostingService::class)->postInvoice($this->customer, $at->id, [['part_id' => $this->part->id, 'qty' => $qty, 'unit_price' => 100, 'discount_pct' => 0]], [['method' => $method, 'amount' => $qty * 115]], ($by ?? $this->owner)->id);
    }
}

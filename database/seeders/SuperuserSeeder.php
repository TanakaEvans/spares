<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\CountryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperuserSeeder extends Seeder
{
    public function run(): void
    {
        // Create Superuser role
        $superuserRole = Role::firstOrCreate(
            ['name' => 'Superuser'],
            ['description' => 'The owner: may do everything, and the only one who sees the plan and the invoices from SparesPro']
        );

        // Create Admin role
        Role::firstOrCreate(
            ['name' => 'Admin'],
            ['description' => 'Administrative access to system settings and user management']
        );

        // Operational roles for a motor-spares business.
        $defaultRoles = [
            ['name' => 'Manager', 'description' => 'Runs the whole business day to day, in every branch'],
            ['name' => 'Branch manager', 'description' => 'Runs the branches where they work, and sees only those'],
            ['name' => 'Mechanic', 'description' => 'Works on job cards: hours, parts and progress'],
            ['name' => 'Workshop tablet', 'description' => 'One tablet in the workshop for all mechanics: opens only My jobs'],
            ['name' => 'Cashier', 'description' => 'Point of sale, receipts and daily cash-up'],
            ['name' => 'Buyer', 'description' => 'Purchasing — purchase orders, receiving and supplier management'],
            ['name' => 'Accountant', 'description' => 'Finance — ledger, receipts/payments, VAT and financial reports'],
            ['name' => 'Outside accountant', 'description' => 'An accountant outside the business: sees the books and downloads them, changes nothing'],
            ['name' => 'Workshop', 'description' => 'Workshop — job cards, labour, parts issue and invoicing'],
            ['name' => 'Inventory Clerk', 'description' => 'Stock — levels, adjustments, transfers and stock takes'],
        ];

        foreach ($defaultRoles as $role) {
            Role::updateOrCreate(['name' => $role['name']], ['description' => $role['description']]);
        }
        // Retire residue from the template this project started from.
        Role::whereIn('name', ['Kitchen Staff', 'Teacher', 'Student', 'Parent', 'Staff'])->whereDoesntHave('users')->delete();

        // Create Superuser account. Credentials come from SUPERUSER_* env vars so a
        // production .env can set a real password; they only apply at first seed —
        // an existing user is matched on username and left untouched.
        if (config('setup.admin.create')) {
            $this->admin($superuserRole);
        }

        // The business itself. A new one starts blank (config/setup.php); one that
        // exists is never overwritten.
        $company = Company::first() ?? Company::create(array_filter(config('setup.company')) + [
            'trading_name' => config('setup.company.name'), 'currency' => app(CountryService::class)->fact('currency', 'USD', app(CountryService::class)->find((string) config('setup.company.country'))), 'status' => 'active',
        ]);
        if (! Branch::where('is_main_branch', true)->exists()) {
            Branch::create(array_filter([
                'company_id' => $company->id,
                'code' => config('setup.branch.code'),
                'name' => config('setup.branch.name'),
                'address' => config('setup.company.address'),
                'city' => config('setup.company.city'),
                'phone' => config('setup.company.phone'),
                'email' => config('setup.company.email'),
            ]) + ['is_main_branch' => true, 'status' => 'active']);
        }
    }

    /** The first login of an installation in a shop. Hosted shops get a one-time link instead. */
    private function admin(Role $superuserRole): void
    {
        $admin = config('setup.admin');
        $superuser = User::firstOrCreate(
            ['username' => $admin['username']],
            ['email' => $admin['email'], 'name' => 'System Administrator', 'password' => Hash::make($admin['password']), 'status' => 'active']
        );
        if (! $superuser->hasRole('Superuser')) {
            $superuser->roles()->attach($superuserRole->id, ['assigned_by' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->command?->info('Superuser ready — username: '.$admin['username']);
        if ($superuser->wasRecentlyCreated && $admin['password'] === 'password123') {
            $this->command?->warn('No SUPERUSER_PASSWORD in .env — seeded with the default. Change it on first sign-in.');
        }
    }
}

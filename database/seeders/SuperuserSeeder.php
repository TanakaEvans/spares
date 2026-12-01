<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Role;
use App\Models\Company;
use Illuminate\Support\Facades\Hash;

class SuperuserSeeder extends Seeder
{
    public function run(): void
    {
        // Create Superuser role
        $superuserRole = Role::firstOrCreate(
            ['name' => 'Superuser'],
            ['description' => 'Has access to all system functions and routes']
        );

        // Create Admin role
        Role::firstOrCreate(
            ['name' => 'Admin'],
            ['description' => 'Administrative access to system settings and user management']
        );

        // Operational roles for a retail hardware business.
        $defaultRoles = [
            ['name' => 'Manager', 'description' => 'Branch manager — full operational access, approvals and overrides'],
            ['name' => 'Cashier', 'description' => 'Point of sale, receipts and daily cash-up'],
            ['name' => 'Buyer', 'description' => 'Purchasing — purchase orders, receiving and supplier management'],
            ['name' => 'Accountant', 'description' => 'Finance — ledger, receipts/payments, VAT and financial reports'],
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
        $superuser = User::firstOrCreate(
            ['username' => env('SUPERUSER_USERNAME', 'admin')],
            [
                'email' => env('SUPERUSER_EMAIL', 'admin@sparespro.local'),
                'name' => 'System Administrator',
                'password' => Hash::make(env('SUPERUSER_PASSWORD', 'password123')),
                'status' => 'active',
            ]
        );

        // Assign Superuser role
        if (!$superuser->hasRole('Superuser')) {
            $superuser->roles()->attach($superuserRole->id, [
                'assigned_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Company identity — PGM Hardware and Stationery, Maridzi (from the shop's
        // own price list catalogue). Registration/VAT numbers and banking are added
        // under System Admin › Company. Updates the single company record in place.
        $details = [
            'name' => 'PGM Hardware and Stationery',
            'trading_name' => 'PGM Hardware and Stationery (Maridzi)',
            'email' => null,
            'phone' => '0777 080 450 / 0772 943 303 / 0787 501 709 (shop) / 0771 268 261',
            'address' => 'Chimhangwa Street, near Chinoza Bar',
            'city' => 'Maridzi',
            'state' => null,
            'country' => 'Zimbabwe',
            'postal_code' => null,
            'currency' => 'USD',
            'logo' => file_exists(public_path('uploads/company/company_logo.jpg')) ? 'uploads/company/company_logo.jpg' : null,
            'status' => 'active',
        ];
        $company = Company::first();
        if ($company) {
            if ($company->logo || $details['logo'] === null) {
                unset($details['logo']); // never clobber a logo uploaded through the UI
            }
            $company->update($details);
        } else {
            $company = Company::create($details);
        }

        $branchDetails = [
            'company_id' => $company->id,
            'code' => 'MAR-01',
            'name' => 'Maridzi Shop',
            'address' => 'Chimhangwa Street, near Chinoza Bar',
            'city' => 'Maridzi',
            'phone' => '0787 501 709',
            'email' => null,
            'is_main_branch' => true,
            'status' => 'active',
        ];
        $main = \App\Models\Branch::where('is_main_branch', true)->first();
        $main ? $main->update($branchDetails) : \App\Models\Branch::create($branchDetails);

        // Brand voice on documents and email — only where still at the shipped default.
        $settings = app(\App\Services\SettingsService::class);
        $registry = config('settings_registry'); // flat keys contain dots — index directly, not via config() dot-paths
        foreach ([
            'documents.invoice_footer_text' => 'Quality Products, Quality Services',
            'comms.email_from_name' => 'PGM Hardware and Stationery',
        ] as $key => $value) {
            if ($settings->get($key) == ($registry[$key]['default'] ?? null)) {
                $settings->set($key, $value);
            }
        }

        $this->command->info('Superuser ready — username: ' . env('SUPERUSER_USERNAME', 'admin'));
        if (env('SUPERUSER_PASSWORD') === null) {
            $this->command->warn('No SUPERUSER_PASSWORD in .env — seeded with the default. Change it on first sign-in.');
        }
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Clean initial setup for PGM Hardware and Stationery (Maridzi):
 * `php artisan migrate:fresh --seed`.
 *
 * Seeds genuine structure plus the shop's own price list catalogue — company &
 * branch, roles, the admin login, every route as a permission key, the USD
 * finance backbone (currencies, document sequences, chart of accounts, open
 * periods), price-list structure, the Cash Customer, a shelf bin grid, and the
 * PGM catalogue (14 sections, 171 items with retail prices).
 *
 * Nothing else is fabricated: no stock, suppliers, customers, staff or
 * transactions. The motor-spares reference packs (vehicles, part brands,
 * workshop labour) are not loaded; the opt-in demo layer still brings them in:
 * `php artisan db:seed --class=DemoSeeder`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            // Identity & access
            SuperuserSeeder::class,        // company, main branch, roles, admin login
            SystemRouteSeeder::class,      // every route registered as a permission key
            RolePermissionSeeder::class,   // default grants per role (additive, idempotent)

            // Finance backbone (USD)
            CurrencySeeder::class,
            NumberSequenceSeeder::class,
            ChartOfAccountsSeeder::class,
            FinancialPeriodSeeder::class,

            // Operating structure
            SalesSeeder::class,            // Retail + Trade price lists, Trade group, Cash Customer
            StockBinSeeder::class,         // shelf bin grid for the main branch

            // PGM Hardware and Stationery price list catalogue
            PgmCatalogueSeeder::class,
        ]);
    }
}

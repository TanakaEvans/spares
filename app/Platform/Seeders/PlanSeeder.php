<?php

namespace App\Platform\Seeders;

use App\Platform\Models\Addon;
use App\Platform\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Starting plans from docs/product/02-commercial-model.md. The prices are
 * guesses to be tested with real shops (decision D7): not shown to anybody
 * until sign-up is opened in the console. Never overwrites a plan we changed.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['starter', 'Starter', 'One small shop', 800, 1, 3, 0, 0, ['branches' => 1, 'users' => 3],
                ['workshop' => 'addon', 'workshop.warranty' => 'addon', 'stock.multi_branch' => 'no', 'buy.imports' => 'no', 'sales.price_rules' => 'addon', 'stock.health' => 'addon', 'buy.price_updates' => 'addon', 'stock.phone' => 'no', 'sales.portal' => 'no', 'business.companies' => 'no', 'stock.depot' => 'no', 'business.franchise' => 'no', 'business.approvals' => 'no', 'money.departments' => 'no', 'money.budgets' => 'no', 'business.connections' => 'no', 'business.work_account' => 'no']],
            ['business', 'Business', 'A shop with a workshop, or a few branches', 2400, 1, 15, 1500, 0, ['branches' => 5, 'users' => 75], ['business.companies' => 'no', 'business.franchise' => 'no', 'business.approvals' => 'no', 'business.connections' => 'no', 'business.work_account' => 'no']],
            ['enterprise', 'Enterprise', 'Groups and wholesalers', 7500, 3, 100, 2500, 0, [], []],
        ];
        foreach ($plans as $i => [$key, $name, $text, $price, $branches, $users, $branch, $user, $limits, $special]) {
            $plan = Plan::firstOrCreate(['key' => $key], ['name' => $name, 'description' => $text, 'position' => $i, 'public' => $key !== 'enterprise']);
            if ($plan->versions()->doesntExist()) {
                $plan->versions()->create([
                    'version' => 1, 'price_month' => $price, 'price_year' => $price * config('platform.year_months'), 'included_branches' => $branches,
                    'included_users' => $users, 'price_branch' => $branch, 'price_user' => $user,
                    'features' => $special + array_fill_keys(array_keys(config('features')), 'on'),
                    'limits' => $limits + ['branches' => null, 'users' => null, 'storage_mb' => null, 'documents_month' => null],
                ]);
            }
        }
        Addon::firstOrCreate(['key' => 'workshop'], ['name' => 'Workshop', 'description' => 'Job cards, mechanics, labour prices and warranty claims.', 'price_month' => 400, 'features' => ['workshop', 'workshop.warranty']]);
        // Phase 17: one sales sheet each in docs/marketing/add-ons/.
        Addon::firstOrCreate(['key' => 'price-rules'], ['name' => 'Price rules', 'description' => 'Your own mark-up for each part type, brand or cost, with rounding and a lowest price.', 'price_month' => 150, 'features' => ['sales.price_rules']]);
        Addon::firstOrCreate(['key' => 'stock-health'], ['name' => 'Stock health', 'description' => 'What sells, what stands still, what to order more of and what to clear out.', 'price_month' => 200, 'features' => ['stock.health']]);
        Addon::firstOrCreate(['key' => 'price-updates'], ['name' => 'Supplier price updates', 'description' => 'See what went up in a new price file and put your own prices right in one go.', 'price_month' => 150, 'features' => ['buy.price_updates']]);
        // Sending documents (sales.send_documents), alerts (business.alerts), cashier shifts (money.shifts), the bank statement (money.bank_import) and the files for the accountant (money.accountant_export) are in every plan: we never hold money features back from Starter.
        Addon::firstOrCreate(['key' => 'people-3'], ['name' => '3 more people', 'description' => 'Three more people can sign in.', 'price_month' => 150, 'features' => [], 'limits' => ['users' => 3]]);
    }
}

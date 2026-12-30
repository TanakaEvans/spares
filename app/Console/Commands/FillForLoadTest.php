<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\GlYear;
use App\Services\BookTotals;
use App\Services\PartWords;
use App\Services\SettingsService;
use App\Services\StockHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A very big shop to measure against (docs/operations/speed-and-size.md): at size 1 it has 500 000 parts,
 * 5 million stock movements, 200 000 customers and 2 million documents over three years.
 *
 * It writes straight into the tables, because posting two million sales one by one takes days. The figures
 * still agree with each other: System check must be green when it is done. For that reason it only works in
 * an empty database whose name ends in "_load", never in a shop.
 */
class FillForLoadTest extends Command
{
    protected $signature = 'load:fill {--size=1 : 1 is the full size, 0.01 a hundredth of it}';

    protected $description = 'Fill an empty database (name ends in _load) with a very big shop, to measure speed';

    private const BRANCHES = 5;

    private const DAYS = 1095;

    /** Rows in one statement. */
    private const STEP = 100_000;

    private string $now;

    public function handle(): int
    {
        if (app()->isProduction() || ! str_ends_with((string) DB::getDatabaseName(), '_load') || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('This only works in a MySQL or MariaDB database whose name ends in "_load".');

            return self::FAILURE;
        }
        if (DB::table('parts')->exists() || DB::table('sales_documents')->exists()) {
            $this->error('This database is not empty. Start with: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }

        $size = max(0.001, (float) $this->option('size'));
        $many = fn (int $n) => max(10 * self::BRANCHES, (int) round($n * $size / self::BRANCHES) * self::BRANCHES);
        $parts = $many(500_000);
        $popular = $many(20_000);
        $customers = $many(200_000);
        $invoices = $many(1_500_000);
        $quotes = $many(300_000);
        $this->now = now()->toDateTimeString();
        DB::disableQueryLog();
        DB::statement('SET SESSION foreign_key_checks = 0, unique_checks = 0');
        DB::statement('CREATE TEMPORARY TABLE load_n (n INT UNSIGNED PRIMARY KEY)');
        DB::table('load_n')->insert(['n' => 1]);
        for ($have = 1; $have < self::STEP; $have *= 2) {
            DB::statement("INSERT INTO load_n SELECT n + {$have} FROM load_n WHERE n + {$have} <= ".self::STEP);
        }

        $branches = $this->branches();
        $this->years();
        $this->parts($parts, $popular, $branches);
        $this->customers($customers);
        $this->documents($invoices, $quotes, $parts, $popular, $customers, $branches);
        $this->books($branches);
        DB::statement('SET SESSION foreign_key_checks = 1, unique_checks = 1');
        $this->step('Let the database look at its tables', fn () => DB::select('ANALYZE TABLE parts, part_fitments, part_cross_references, price_list_items, stock_levels, stock_ledger, customers, sales_documents, sales_document_lines, sales_payments, customer_receipts, receipt_allocations, gl_journals, gl_journal_lines'));
        foreach (['sales.portal', 'sales.orders', 'stock.health'] as $switch) { // pages that are measured too
            app(SettingsService::class)->set("feature.{$switch}", true);
        }
        $this->step('days added up, parts made findable, stock health', fn () => [app(BookTotals::class)->build(), PartWords::catchUp(), app(StockHealthService::class)->workOut()]);
        $this->info('Done. Now: php artisan health:run');

        return self::SUCCESS;
    }

    private function step(string $what, \Closure $do): void
    {
        $from = microtime(true);
        $do();
        $this->line(sprintf('%6.1f s  %s', microtime(true) - $from, $what));
    }

    /** Runs one INSERT … SELECT for n = 1 … $total, a part at a time. In the SQL, {n} is the number. */
    private function rows(string $what, int $total, string $insert, string $select, string $from = '', string $where = '1=1'): void
    {
        $this->step(number_format($total).' × '.$what, function () use ($total, $insert, $select, $from, $where) {
            for ($at = 0; $at < $total; $at += self::STEP) {
                $sql = "INSERT INTO {$insert} SELECT {$select} FROM load_n {$from} WHERE load_n.n <= ".min(self::STEP, $total - $at)." AND {$where} ORDER BY load_n.n";
                DB::statement(str_replace('{n}', "(load_n.n + {$at})", $sql));
            }
        });
    }

    /** @return array<int, int> 0 … 4 => id */
    private function branches(): array
    {
        $main = Branch::orderBy('id')->firstOrFail();
        for ($i = Branch::count(); $i < self::BRANCHES; $i++) {
            Branch::create(['company_id' => $main->company_id, 'name' => "Branch {$i}", 'code' => "LOAD-{$i}", 'status' => 'active']);
        }

        return Branch::orderBy('id')->limit(self::BRANCHES)->pluck('id')->all();
    }

    private function years(): void
    {
        for ($first = GlYear::orderBy('start_date')->firstOrFail(); $first->start_date->gt(now()->subDays(self::DAYS)); $first = $year) {
            $start = Carbon::parse($first->start_date)->subYear();
            $year = GlYear::create(['name' => 'FY'.$start->copy()->addYear()->subDay()->format('Y'), 'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addYear()->subDay()->toDateString(), 'status' => 'open']);
            foreach (range(1, 12) as $number) {
                $month = $start->copy()->addMonthsNoOverflow($number - 1);
                $year->periods()->create(['period_number' => $number, 'name' => $month->format('M Y'), 'start_date' => $month->toDateString(), 'end_date' => $month->copy()->endOfMonth()->toDateString(), 'status' => 'open']);
            }
        }
    }

    private function parts(int $parts, int $popular, array $branches): void
    {
        $pick = fn (string $table, string $column, string $name) => DB::statement("CREATE TEMPORARY TABLE {$name} AS SELECT ROW_NUMBER() OVER (ORDER BY id) - 1 AS i, id, {$column} AS name FROM {$table}");
        $pick('part_categories', 'name', 'load_c');
        $pick('part_brands', 'name', 'load_b');
        DB::statement('CREATE TEMPORARY TABLE load_m AS SELECT ROW_NUMBER() OVER (ORDER BY m.id) - 1 AS i, m.id, m.make_id, m.name, k.name AS make FROM vehicle_models m JOIN vehicle_makes k ON k.id = m.make_id');
        foreach (['load_c' => 'c', 'load_b' => 'b', 'load_m' => 'm'] as $table => $to) {
            DB::statement("ALTER TABLE {$table} ADD PRIMARY KEY (i)");
            $$to = DB::table($table)->count();
        }
        $unit = (int) DB::table('units_of_measure')->min('id');
        $list = (int) DB::table('price_lists')->where('is_default', true)->value('id');
        $words = "ELT(1 + {n} % 25, 'Brake pads front','Brake pads rear','Brake disc','Oil filter','Air filter','Fuel filter','Cabin filter','Spark plug','Shock absorber front','Shock absorber rear','Control arm','Tie rod end','Ball joint','Wheel bearing','Clutch kit','Water pump','Timing belt kit','Fan belt','Radiator','Alternator','Starter motor','Head lamp','Tail lamp','Door mirror','CV joint')";
        $from = "JOIN load_c ON load_c.i = {n} % {$c} JOIN load_b ON load_b.i = {n} % {$b} JOIN load_m ON load_m.i = ({n} * 31) % {$m}";
        $year = '(1995 + ({n} * 7) % 25)';

        $this->rows('parts', $parts, 'parts (id, part_number, oem_number, description, category_id, brand_id, unit_id, barcode_code128, is_active, created_at, updated_at)',
            "{n}, CONCAT(UPPER(LEFT(load_b.name, 2)), LPAD(CONV({n} * 7919, 10, 36), 7, '0'), '-', {n} % 97), CONCAT(LPAD(({n} * 104729) % 100000, 5, '0'), '-', LPAD({n}, 6, '0')),
             CONCAT({$words}, ' - ', load_m.make, ' ', load_m.name, ' ', {$year}, '-', {$year} + 6, ELT(1 + {n} % 3, ' LH', ' RH', '')), load_c.id, load_b.id, {$unit}, CONCAT('60', LPAD({n}, 10, '0')), 1, '{$this->now}', '{$this->now}'", $from);
        $this->rows('cars a part fits', $parts * 2, 'part_fitments (part_id, make_id, model_id, year_from, year_to, source, confirmed, created_at, updated_at)',
            "1 + {n} % {$parts}, load_m.make_id, load_m.id, {$year}, {$year} + 6, 'manual', 1, '{$this->now}', '{$this->now}'", "JOIN load_m ON load_m.i = ({n} * 31) % {$m}");
        $this->rows('numbers of other makers', intdiv($parts, 2), 'part_cross_references (part_id, reference_number, type, created_at, updated_at)',
            "{n} * 2, CONCAT('X', LPAD(CONV({n} * 6151, 10, 36), 6, '0')), 'aftermarket', '{$this->now}', '{$this->now}'");
        $this->rows('prices', $parts, 'price_list_items (price_list_id, part_id, price, created_at, updated_at)', "{$list}, {n}, ".self::price('{n}').", '{$this->now}', '{$this->now}'");

        // Every part lies at one branch, the popular ones at all of them.
        DB::statement('CREATE TEMPORARY TABLE load_at (i INT PRIMARY KEY, id BIGINT UNSIGNED)');
        DB::table('load_at')->insert(array_map(fn ($i, $id) => ['i' => $i, 'id' => $id], array_keys($branches), $branches));
        $opened = now()->subDays(self::DAYS + 1)->toDateTimeString();
        $this->rows('parts put on the shelf', $parts, 'stock_ledger (part_id, branch_id, transaction_type, qty, unit_cost, running_balance, reference_type, user_id, created_at, updated_at)',
            "{n}, load_at.id, 'OPENING_BALANCE', IF({n} <= {$popular}, 2000, 60), ".self::cost('{n}').", IF({n} <= {$popular}, 2000, 60), 'LoadTest', 1, '{$opened}', '{$opened}'",
            'JOIN load_at ON 1=1', "({n} <= {$popular} OR load_at.i = ({n} - 1) % ".self::BRANCHES.')');
    }

    private function customers(int $customers): void
    {
        $first = 'ELT(1 + {n} % 20, "Thabo","Naledi","Sipho","Lerato","Pieter","Tendai","Rudo","Johan","Zanele","Bongani","Farai","Maria","Kagiso","Tatenda","Anna","Mpho","Chipo","David","Precious","Willem")';
        $last = 'ELT(1 + FLOOR({n} / 20) % 20, "Mokoena","Dube","Moyo","Van Wyk","Ndlovu","Sithole","Botha","Nkosi","Chirwa","Maluleke","Ncube","Naidoo","Khumalo","Pretorius","Mahlangu","Sibanda","Baloyi","Radebe","Zulu","Smith")';
        $this->rows('customers', $customers, 'customers (customer_number, type, name, phone, email, payment_terms_days, credit_limit, is_walk_in, is_active, created_at, updated_at)',
            "CONCAT('L', LPAD({n}, 7, '0')), IF({n} % 4 = 0, 'business', 'individual'), CONCAT({$first}, ' ', {$last}, IF({n} % 4 = 0, ' Motors ', ' '), {n}), CONCAT('08', LPAD(({n} * 7919) % 100000000, 8, '0')), CONCAT('c', {n}, '@load.test'), 30, 500000, 0, 1, '{$this->now}', '{$this->now}'");
    }

    private function documents(int $invoices, int $quotes, int $parts, int $popular, int $customers, array $branches): void
    {
        $walkIn = (int) DB::table('customers')->where('is_walk_in', true)->min('id');
        $c0 = (int) DB::table('customers')->where('customer_number', 'L0000001')->value('id');
        $count = self::BRANCHES;
        $own = intdiv($parts, $count);
        // Three parts on every document; the third is any part that lies at this branch.
        $one = [
            "(1 + ({n} * 7919) % {$popular})",
            "(1 + ({n} * 7919 + 3) % {$popular})",
            "((({n} * 15485863) % {$own}) * {$count} + {n} % {$count} + 1)",
        ];
        $day = fn (int $total) => 'DATE_SUB(CURDATE(), INTERVAL '.self::DAYS." - FLOOR(({n} - 1) * ".self::DAYS." / {$total}) DAY)";
        $excl = '('.implode(' + ', array_map(self::price(...), $one)).')';
        $onAccount = '{n} % 10 >= 7';

        foreach (['quote' => $quotes, 'invoice' => $invoices] as $type => $total) {
            $status = $type === 'quote' ? "IF({n} % 3 = 0, 'converted', 'open')" : "'posted'";
            $customer = $type === 'quote' ? "{$c0} + ({n} * 7919) % {$customers}" : "IF({$onAccount}, {$c0} + ({n} * 7919) % {$customers}, {$walkIn})";
            $start = (int) DB::table('sales_documents')->max('id');
            $this->rows($type.'s', $total, 'sales_documents (id, document_number, document_type, status, customer_id, branch_id, salesperson_id, document_date, subtotal_excl, vat_amount, total_incl, posted_at, created_at, updated_at)',
                "{$start} + {n}, CONCAT('L-".strtoupper(substr($type, 0, 3))."-', LPAD({n}, 8, '0')), '{$type}', {$status}, {$customer}, load_at.id, 1, {$day($total)}, {$excl}, {$excl} * 0.15, {$excl} * 1.15, {$day($total)}, {$day($total)}, {$day($total)}",
                "JOIN load_at ON load_at.i = {n} % {$count}");
            foreach ($one as $i => $part) {
                $this->rows('lines of '.$type.'s', $total, 'sales_document_lines (document_id, part_id, line_type, description, qty, unit_price, vat_rate, vat_amount, line_total_excl, line_total_incl, unit_cost, created_at, updated_at)',
                    "{$start} + {n}, {$part}, 'part', CONCAT('Part ', {$part}), 1, ".self::price($part).', 15, '.self::price($part).' * 0.15, '.self::price($part).', '.self::price($part).' * 1.15, '.self::cost($part).", {$day($total)}, {$day($total)}");
            }
        }

        $start = (int) DB::table('sales_documents')->where('document_type', 'invoice')->min('id') - 1;
        $this->rows('payments', $invoices, 'sales_payments (document_id, method, amount, received_by, created_at, updated_at)',
            "{$start} + {n}, IF({$onAccount}, 'account', IF({n} % 10 < 5, 'cash', 'card')), {$excl} * 1.15, 1, {$day($invoices)}, {$day($invoices)}");
        foreach ($one as $part) {
            $this->rows('parts taken from the shelf', $invoices, 'stock_ledger (part_id, branch_id, transaction_type, qty, unit_cost, running_balance, reference_type, reference_id, user_id, created_at, updated_at)',
                "{$part}, load_at.id, 'SALE', -1, ".self::cost($part).", 0, 'App\\\\Models\\\\SalesDocument', {$start} + {n}, 1, {$day($invoices)}, {$day($invoices)}", "JOIN load_at ON load_at.i = {n} % {$count}");
        }
        $this->step('what is on the shelf now', function () {
            DB::statement('UPDATE stock_ledger l JOIN (SELECT id, SUM(qty) OVER (PARTITION BY part_id, branch_id ORDER BY id) AS now_there FROM stock_ledger) s ON s.id = l.id SET l.running_balance = s.now_there');
            DB::statement("INSERT INTO stock_levels (part_id, branch_id, qty_on_hand, average_cost, reorder_point, reorder_qty, last_movement_at, created_at, updated_at)
                SELECT part_id, branch_id, SUM(qty), MAX(unit_cost), 10, 20, MAX(created_at), '{$this->now}', '{$this->now}' FROM stock_ledger GROUP BY part_id, branch_id");
        });
        // What was bought on account is paid, but for a third of the last three months.
        $paid = "d.document_type = 'invoice' AND (d.id - {$start}) % 10 >= 7 AND (d.document_date < DATE_SUB(CURDATE(), INTERVAL 90 DAY) OR (d.id - {$start}) % 10 < 9)";
        $this->step('money received on account', function () use ($paid) {
            DB::statement("INSERT INTO customer_receipts (receipt_number, customer_id, branch_id, receipt_date, method, amount, allocated, received_by, posted_at, created_at, updated_at)
                SELECT CONCAT('L-RCP-', d.id), d.customer_id, d.branch_id, LEAST(CURDATE(), DATE_ADD(d.document_date, INTERVAL 20 DAY)), 'eft', d.total_incl, d.total_incl, 1, d.posted_at, d.created_at, d.created_at FROM sales_documents d WHERE {$paid} ORDER BY d.id");
            DB::statement("INSERT INTO receipt_allocations (receipt_id, document_id, amount, created_at, updated_at) SELECT r.id, CAST(SUBSTRING(r.receipt_number, 7) AS UNSIGNED), r.amount, r.created_at, r.created_at FROM customer_receipts r");
        });
    }

    private function books(array $branches): void
    {
        $a = DB::table('gl_accounts')->pluck('id', 'account_code');
        $columns = '(journal_number, journal_type, period_id, branch_id, journal_date, description, source_type, source_id, status, posted_by, posted_at, created_at, updated_at)';
        $sale = 'App\\\\Models\\\\SalesDocument';
        $receipt = 'App\\\\Models\\\\CustomerReceipt';
        $lines = 'gl_journal_lines (journal_id, account_id, debit, credit, created_at, updated_at)';

        $this->step('journals', function () use ($columns, $sale, $receipt) {
            DB::statement("INSERT INTO gl_journals {$columns} SELECT CONCAT('L-OPEN-', l.branch_id), 'opening', p.id, l.branch_id, DATE(MIN(l.created_at)), 'Opening stock', NULL, NULL, 'posted', 1, MIN(l.created_at), MIN(l.created_at), MIN(l.created_at)
                FROM stock_ledger l JOIN gl_periods p ON DATE(l.created_at) BETWEEN p.start_date AND p.end_date WHERE l.transaction_type = 'OPENING_BALANCE' GROUP BY l.branch_id, p.id");
            foreach (DB::table('gl_periods')->orderBy('start_date')->get() as $p) { // a month at a time
                DB::statement("INSERT INTO gl_journals {$columns} SELECT CONCAT('L-S-', d.id), 'sales', {$p->id}, d.branch_id, d.document_date, CONCAT('Sale ', d.document_number), '{$sale}', d.id, 'posted', 1, d.posted_at, d.created_at, d.created_at FROM sales_documents d WHERE d.document_type = 'invoice' AND d.document_date BETWEEN '{$p->start_date}' AND '{$p->end_date}'");
                DB::statement("INSERT INTO gl_journals {$columns} SELECT CONCAT('L-R-', r.id), 'receipt', {$p->id}, r.branch_id, r.receipt_date, CONCAT('Money received ', r.receipt_number), '{$receipt}', r.id, 'posted', 1, r.posted_at, r.created_at, r.created_at FROM customer_receipts r WHERE r.receipt_date BETWEEN '{$p->start_date}' AND '{$p->end_date}'");
            }
        });
        $this->step('links from documents to journals', function () use ($sale, $receipt) {
            DB::statement("UPDATE sales_documents d JOIN gl_journals j ON j.source_type = '{$sale}' AND j.source_id = d.id SET d.gl_journal_id = j.id");
            DB::statement("UPDATE customer_receipts r JOIN gl_journals j ON j.source_type = '{$receipt}' AND j.source_id = r.id SET r.gl_journal_id = j.id");
        });
        $this->step('lines of journals', function () use ($a, $lines, $sale, $receipt) {
            foreach ([['1310', 'v', 0], ['3300', 0, 'v']] as [$code, $debit, $credit]) {
                DB::statement("INSERT INTO {$lines} SELECT j.id, {$a[$code]}, {$debit}, {$credit}, j.created_at, j.created_at FROM gl_journals j JOIN (SELECT branch_id, SUM(qty * unit_cost) AS v FROM stock_ledger WHERE transaction_type = 'OPENING_BALANCE' GROUP BY branch_id) s ON s.branch_id = j.branch_id WHERE j.journal_type = 'opening'");
            }
            // The cost is half of the price without VAT, for every part.
            $of = [
                ["CASE p.method WHEN 'cash' THEN {$a['1110']} WHEN 'card' THEN {$a['1120']} ELSE {$a['1210']} END", 'd.total_incl', '0'],
                [$a['4100'], '0', 'd.subtotal_excl'], [$a['2210'], '0', 'd.vat_amount'], [$a['5100'], 'd.subtotal_excl / 2', '0'], [$a['1310'], '0', 'd.subtotal_excl / 2'],
            ];
            $last = (int) DB::table('gl_journals')->max('id');
            for ($at = 0; $at < $last; $at += self::STEP) {
                $some = "j.id > {$at} AND j.id <= ".($at + self::STEP);
                foreach ($of as [$account, $debit, $credit]) {
                    DB::statement("INSERT INTO {$lines} SELECT j.id, {$account}, {$debit}, {$credit}, j.created_at, j.created_at FROM gl_journals j JOIN sales_documents d ON d.id = j.source_id JOIN sales_payments p ON p.document_id = d.id WHERE j.source_type = '{$sale}' AND {$some}");
                }
                foreach ([[$a['1120'], 'r.amount', '0'], [$a['1210'], '0', 'r.amount']] as [$account, $debit, $credit]) {
                    DB::statement("INSERT INTO {$lines} SELECT j.id, {$account}, {$debit}, {$credit}, j.created_at, j.created_at FROM gl_journals j JOIN customer_receipts r ON r.id = j.source_id WHERE j.source_type = '{$receipt}' AND {$some}");
                }
            }
        });
    }

    /** Whole twenties, so 15% VAT and half of it as cost come out without a rest. */
    private static function price(string $part): string
    {
        return "(20 * (2 + {$part} % 98))";
    }

    private static function cost(string $part): string
    {
        return "(10 * (2 + {$part} % 98))";
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Services\GrnPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\PricingService;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * How long do the screens take in the very big shop that load:fill made? (docs/operations/speed-and-size.md)
 * Every line runs in a program of its own, through the whole application as in a browser: once to warm up,
 * then three times; the middle time counts. Run it before a release and compare with the recorded times.
 */
class MeasureSpeed extends Command
{
    protected $signature = 'load:measure {--only= : part of a name} {--one= : used by itself} {--wait=60 : seconds after which it gives up} {--save= : write the times to this file} {--slow : show the slowest question to the database}';

    protected $description = 'Measure the screens in a database made by load:fill (name ends in _load)';

    /** The most milliseconds that a line may take; the others are measured against the last line. */
    private const LIMITS = ['search' => 300, 'sale' => 1000, 'receive' => 1000, 'screen' => 1000, 'report' => 3000, 'night' => 120_000];

    /** name => [kind, route, what goes with it] */
    private const PAGES = [
        'till: search words' => ['search', 'sales.pos.part-lookup', ['q' => 'brake pads hilux']],
        'till: search one common word' => ['search', 'sales.pos.part-lookup', ['q' => 'filter']],
        'till: search middle of a number' => ['search', 'sales.pos.part-lookup', ['q' => '-250417']],
        'till: search mistyped' => ['search', 'sales.pos.part-lookup', ['q' => 'shok absorber corolla']],
        'till: search nothing there' => ['search', 'sales.pos.part-lookup', ['q' => 'qqzzxx']],
        'till: scan' => ['search', 'sales.pos.part-lookup', ['q' => '600000123456', 'exact' => 1]],
        'till: find customer' => ['search', 'sales.pos.customer-lookup', ['q' => 'naledi moyo']],
        'till: open' => ['screen', 'sales.pos', []],
        'home' => ['screen', 'dashboard', []],
        'parts: list' => ['screen', 'inventory.parts.index', []],
        'parts: search' => ['screen', 'inventory.parts.index', ['search' => 'clutch kit polo']],
        'parts: page 5000' => ['screen', 'inventory.parts.index', ['page' => 5000]],
        'parts: one part' => ['screen', 'inventory.parts.show', 'part'],
        'stock: list' => ['screen', 'inventory.stock.index', []],
        'stock: search' => ['screen', 'inventory.stock.index', ['search' => 'radiator']],
        'what to order' => ['report', 'inventory.reorder.index', []],
        'customers: list' => ['screen', 'customers.index', []],
        'customers: search' => ['screen', 'customers.index', ['search' => 'sipho']],
        'customers: one customer' => ['screen', 'customers.show', 'customer'],
        'invoices: list' => ['screen', 'sales.invoices.index', []],
        'invoices: search number' => ['screen', 'sales.invoices.index', ['search' => '00777777']],
        'invoices: search customer' => ['screen', 'sales.invoices.index', ['search' => 'Lerato Dube']],
        'invoices: a month' => ['screen', 'sales.invoices.index', ['date_from' => '-400 days', 'date_to' => '-370 days']],
        'invoices: page 5000' => ['screen', 'sales.invoices.index', ['page' => 5000]],
        'invoices: export' => ['report', 'sales.invoices.export', ['format' => 'csv']],
        'quotes: list' => ['screen', 'sales.quotes.index', []],
        'orders: list' => ['screen', 'sales.orders.index', []],
        'online orders' => ['screen', 'sales.online-orders.index', []],
        'returns: list' => ['screen', 'sales.credit-notes.index', []],
        'cash-up' => ['screen', 'reports.cashup', []],
        'money today' => ['report', 'finance.today', []],
        'money received: list' => ['screen', 'finance.receipts.index', []],
        'who owes us' => ['report', 'finance.owed-to-us.index', []],
        'journals: list' => ['screen', 'finance.journals.index', []],
        'one account in the books' => ['report', 'finance.gl.index', ['account_id' => 'till']],
        'chart of accounts' => ['report', 'finance.coa.index', []],
        'trial balance' => ['report', 'finance.reports.trial-balance', []],
        'profit and loss' => ['report', 'finance.reports.income-statement', []],
        'balance sheet' => ['report', 'finance.reports.balance-sheet', []],
        'overview of the owner' => ['report', 'my-business.overview', []],
        'report: dashboard' => ['report', 'reports.dashboard', []],
        'report: sales' => ['report', 'reports.sales.index', []],
        'report: stock' => ['report', 'reports.inventory.index', []],
        'report: customers' => ['report', 'reports.customers.index', []],
        'report: suppliers' => ['report', 'reports.suppliers.index', []],
        'stock health' => ['report', 'inventory.health.index', []],
        'price lists' => ['screen', 'sales.price-lists.index', []],
        'record of changes' => ['screen', 'admin.audit-log.index', []],
        'till: sale' => ['sale', null, 'sale'],
        'till: sale on account' => ['sale', null, 'account'],
        'receive goods' => ['receive', null, 'receive'],
        'system check' => ['night', null, 'health'],
    ];

    public function handle(): int
    {
        if (app()->isProduction() || ! str_ends_with((string) DB::getDatabaseName(), '_load')) {
            $this->error('This only works in a database whose name ends in "_load": it saves sales.');

            return self::FAILURE;
        }

        return $this->option('one') ? $this->measure((string) $this->option('one')) : $this->all();
    }

    private function all(): int
    {
        $rows = $slow = [];
        foreach (self::PAGES as $name => [$kind]) {
            if (! str_contains($name, (string) $this->option('only'))) {
                continue;
            }
            $wait = (int) $this->option('wait') * ($kind === 'night' ? 5 : 1);
            $run = new Process([PHP_BINARY, 'artisan', 'load:measure', '--one='.$name], base_path(), null, null, $wait);
            try {
                $run->run();
                $got = json_decode(trim((string) strrchr("\n".trim($run->getOutput()), "\n")), true) ?? ['error' => mb_substr(trim($run->getOutput().$run->getErrorOutput()), 0, 200)];
            } catch (ProcessTimedOutException) {
                $got = ['error' => "more than {$wait} s"];
            }
            $limit = self::LIMITS[$kind];
            $ok = isset($got['ms']) && $got['ms'] <= $limit;
            $slow[] = $ok ? 0 : 1;
            $rows[$name] = [$name, isset($got['ms']) ? number_format($got['ms']) : $got['error'], $got['questions'] ?? '', number_format($limit), $ok ? 'yes' : 'NO'];
            $this->line(sprintf('%-34s %12s ms  %5s questions  %s', $name, $rows[$name][1], $rows[$name][2], $ok ? '' : '<comment>too slow</comment>'));
            if ($this->option('slow') && isset($got['slowest'])) {
                $this->line("      {$got['slowest'][0]} ms: {$got['slowest'][1]}");
            }
        }
        $this->newLine();
        $this->line(array_sum($slow) === 0 ? 'Everything is fast enough.' : array_sum($slow).' of '.count($rows).' are too slow.');
        if ($file = $this->option('save')) {
            file_put_contents($file, "| Screen | Time (ms) | Questions to the database | Limit (ms) | Fast enough |\n|---|---|---|---|---|\n".implode('', array_map(fn ($r) => '| '.implode(' | ', $r)." |\n", $rows)));
        }

        return array_sum($slow) === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function measure(string $name): int
    {
        [$kind, $route, $with] = self::PAGES[$name];
        config(['session.driver' => 'array']);
        $user = User::where('username', 'admin')->firstOrFail();
        $user->forceFill(['password_changed_at' => now()])->saveQuietly();
        $times = [];
        for ($i = 0; $i < ($kind === 'night' ? 1 : 4); $i++) {
            $request = is_string($with) && ! $route ? null : $this->page($route, $with);
            $before = in_array($with, ['sale', 'account', 'receive'], true) ? $this->prepare($with, $i) : null;
            Auth::guard()->setUser($user->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            $from = hrtime(true);
            $answer = match (true) {
                $with === 'health' => app(HealthCheckRunner::class)->run(),
                $before instanceof \Closure => $before(),
                default => $this->through($before ?? $request),
            };
            $times[] = (hrtime(true) - $from) / 1e6;
            if ($with === 'health' && $answer['summary']['overall'] !== 'ok') {
                $this->line(json_encode(['error' => 'not green: '.json_encode(array_filter(array_merge(...array_values($answer['groups'])), fn ($r) => $r['status'] !== 'ok'))]));

                return self::FAILURE;
            }
            if (is_int($answer) && $answer >= 400) {
                $this->line(json_encode(['error' => "answer {$answer}"]));

                return self::FAILURE;
            }
        }
        $log = collect(DB::getQueryLog());
        $slowest = $log->sortByDesc('time')->first();
        $times = count($times) > 1 ? array_slice($times, 1) : $times; // the first one warms up
        sort($times);
        $this->line(json_encode(['ms' => (int) round($times[intdiv(count($times), 2)]), 'questions' => $log->count(),
            'slowest' => $slowest ? [(int) $slowest['time'], mb_substr(preg_replace('/\s+/', ' ', $slowest['query']), 0, 400)] : null]));

        return self::SUCCESS;
    }

    private function through(Request $request): int
    {
        Facade::clearResolvedInstance('request');
        $kernel = app(Kernel::class);
        $response = $kernel->handle($request);
        method_exists($response, 'streamedContent') ? $response->streamedContent() : (ob_start() && ($response->getContent() ?: $response->sendContent()) && ob_end_clean());
        if (session('errors')) {
            return 422;
        }

        return $response->getStatusCode();
    }

    private function page(string $route, array|string $with): Request
    {
        $with = match ($with) {
            'part' => ['part' => Part::where('id', '>=', 1000)->value('id')],
            'customer' => ['customer' => Customer::whereHas('documents')->where('is_walk_in', false)->value('id')],
            default => array_map(fn ($v) => match (true) {
                $v === 'till' => DB::table('gl_accounts')->where('account_code', '1110')->value('id'),
                is_string($v) && str_ends_with($v, ' days') => now()->modify($v)->toDateString(),
                default => $v,
            }, $with),
        };
        $request = Request::create(route($route, $with), 'GET');
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('X-Inertia-Version', (string) (is_file($m = public_path('build/manifest.json')) ? hash_file('xxh128', $m) : ''));

        return $request;
    }

    /** A sale of five parts through the till, or an order of ten parts that is received. */
    private function prepare(string $what, int $turn): Request|\Closure
    {
        $branch = Branch::orderBy('id')->firstOrFail();
        $ids = DB::table('stock_levels')->where('branch_id', $branch->id)->where('part_id', '>=', 100 + $turn * 40)->where('qty_on_hand', '>', 5)->orderBy('part_id')->limit(10)->pluck('part_id');
        if ($what === 'receive') {
            $supplier = Supplier::firstOrCreate(['supplier_number' => 'LOAD-1'], ['name' => 'Supplier for measuring', 'payment_terms_days' => 30]);
            $order = PurchaseOrder::create(['po_number' => 'LOAD-'.uniqid(), 'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'buyer_id' => 1, 'status' => 'submitted', 'order_date' => now(), 'expected_date' => now()]);
            foreach ($ids as $id) {
                $order->lines()->create(['part_id' => $id, 'description' => 'x', 'qty_ordered' => 1, 'unit_cost' => 50, 'line_total' => 50]);
            }

            return fn () => app(GrnPostingService::class)->receive($order->fresh('lines'), $order->lines->map(fn ($l) => ['po_line_id' => $l->id, 'qty_received' => 1])->all(), 1);
        }
        $customer = $what === 'account' ? Customer::whereHas('documents')->where('is_walk_in', false)->firstOrFail() : Customer::where('is_walk_in', true)->firstOrFail();
        $pricing = app(PricingService::class);
        $lines = $ids->take(5)->map(fn ($id) => ['part_id' => $id, 'qty' => 1])->all();
        $total = array_sum(array_column($pricing->settle(array_map(fn ($l) => $pricing->lineMaths($l + ['unit_price' => $pricing->priceFor(Part::find($l['part_id']), $customer, $branch->id)]), $lines)), 'line_total_incl'));
        session()->start();
        $request = Request::create(route('sales.pos.store'), 'POST', ['customer_id' => $customer->id, 'lines' => $lines, 'payments' => [['method' => $what === 'account' ? 'account' : 'cash', 'amount' => round($total, 2)]]]);
        $request->headers->set('X-CSRF-TOKEN', session()->token());

        return $request;
    }
}

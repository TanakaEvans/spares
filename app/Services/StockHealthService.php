<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Part;
use App\Models\StockHealth;
use App\Models\StockLevel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Which stock earns and which stands still (docs/modules/01-inventory-management/1.11-stock-health.md). */
class StockHealthService
{
    /** Goods that went to a customer, and what came back. Moves between branches and corrections are not sales. */
    private const SOLD = ['SALE', 'JOB_CARD_OUT', 'ASSEMBLY_OUT', 'RETURN_IN'];

    private const FEWEST_DAYS = 14; // one sale in the first week is not a pattern

    private const CHUNK = 2000;

    private const LONG = 20_000;

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{health:int,little:int,slow:int,dead:int,much:int,order:int,off:float} */
    public function days(): array
    {
        return [
            'health' => (int) $this->settings->get('inventory.health_days'),
            'little' => (int) $this->settings->get('inventory.too_little_days'),
            'slow' => (int) $this->settings->get('inventory.slow_days'),
            'dead' => (int) $this->settings->get('inventory.dead_stock_days'),
            'much' => (int) $this->settings->get('inventory.too_much_days'),
            'order' => (int) $this->settings->get('inventory.order_for_days'),
            'off' => (float) $this->settings->get('inventory.clear_out_off_pct'),
        ];
    }

    public function workedAt(): ?CarbonImmutable
    {
        $at = StockHealth::min('worked_at');

        return $at ? CarbonImmutable::parse($at) : null;
    }

    public function freshen(): void
    {
        $at = $this->workedAt();
        if ($at?->isToday() || ($at && $this->takesLong())) {
            return; // a big shop is worked out at night, or when somebody asks for it
        }
        $this->workOut();
    }

    /** Too many parts to wait for with the page open. */
    public function takesLong(): bool
    {
        return StockLevel::query()->toBase()->select('id')->orderBy('id')->offset(self::LONG)->limit(1)->get()->isNotEmpty();
    }

    public function workOut(): void
    {
        $lock = Cache::lock('stock-health', 900);
        if (! $lock->get()) {
            return; // somebody else is at it
        }
        try {
            $at = now()->startOfSecond();
            foreach (Branch::pluck('id') as $branch) {
                $last = (int) StockLevel::where('branch_id', $branch)->max('part_id');
                for ($from = 0; $from < $last;) {
                    $ids = StockLevel::where('branch_id', $branch)->where('part_id', '>', $from)->orderBy('part_id')->limit(self::CHUNK)->pluck('part_id');
                    $this->chunk($branch, $ids->all(), $at);
                    Background::step(StockHealth::where('worked_at', $at)->count());
                    $from = $ids->last();
                }
                $this->rank($branch, $at);
            }
            StockHealth::where('worked_at', '<', $at)->delete();
        } finally {
            $lock->release();
        }
    }

    private function chunk(int $branch, array $ids, $at): void
    {
        $days = $this->days();
        $since = now()->subDays($days['health'])->startOfDay();
        $sold = "'".implode("','", self::SOLD)."'";
        $moves = DB::table('stock_ledger')->where('branch_id', $branch)->whereIn('part_id', $ids)->groupBy('part_id')
            ->selectRaw("part_id, MIN(created_at) AS first_at, MAX(CASE WHEN transaction_type IN ({$sold}) AND qty < 0 THEN created_at END) AS last_at,
                SUM(CASE WHEN transaction_type IN ({$sold}) AND created_at >= ? THEN -qty ELSE 0 END) AS sold", [$since])->get()->keyBy('part_id');
        $profit = DB::table('sales_document_lines as l')->join('sales_documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.branch_id', $branch)->whereIn('l.part_id', $ids)->where('l.line_type', 'part')->where('d.status', 'posted')
            ->whereIn('d.document_type', ['invoice', 'credit_note'])->fromDay('d.document_date', $since->toDateString())->groupBy('l.part_id')
            ->selectRaw("l.part_id, SUM(CASE WHEN d.document_type = 'invoice' THEN 1 ELSE -1 END * (l.line_total_excl - l.qty * l.unit_cost)) AS profit")->pluck('profit', 'part_id');
        $selling = Part::active()->whereIn('id', $ids)->pluck('id')->flip();

        $rows = [];
        foreach (StockLevel::where('branch_id', $branch)->whereIn('part_id', $ids)->get() as $level) {
            $move = $moves->get($level->part_id);
            $qty = (float) $level->qty_on_hand;
            $free = max(0, $level->qty_available);
            $cost = (float) $level->average_cost;
            $here = $move ? (int) CarbonImmutable::parse($move->first_at)->startOfDay()->diffInDays(today()) : 0;
            $since_sale = $move?->last_at ? (int) CarbonImmutable::parse($move->last_at)->startOfDay()->diffInDays(today()) : $here;
            $gone = max(0, round((float) ($move->sold ?? 0), 2));
            $perDay = $gone / max(self::FEWEST_DAYS, min($days['health'], $here));
            $left = $perDay > 0 ? (int) min(99999, floor($free / $perDay)) : null;
            $state = match (true) {
                $qty > 0 && $since_sale >= $days['dead'] => 'dead',
                $qty > 0 && $since_sale >= $days['slow'] => 'slow',
                $left !== null && $left < $days['little'] => $selling->has($level->part_id) ? 'little' : null,
                $left !== null && $left > $days['much'] => 'much',
                default => null,
            };
            $spare = $state === 'much' ? floor($free - $perDay * $days['much']) : (in_array($state, ['dead', 'slow'], true) ? $free : 0);
            if ($qty == 0.0 && $gone == 0.0 && ! isset($profit[$level->part_id])) {
                continue;
            }
            $rows[] = [
                'branch_id' => $branch, 'part_id' => $level->part_id, 'qty' => $qty, 'value' => round($qty * $cost, 2), 'sold' => $gone, 'per_day' => round($perDay, 4),
                'profit' => round((float) ($profit[$level->part_id] ?? 0), 2), 'days_left' => $left, 'last_sold_on' => $move?->last_at ? substr($move->last_at, 0, 10) : null,
                'state' => $state, 'grade' => 'C', 'spare_qty' => max(0, $spare), 'spare_value' => round(max(0, $spare) * $cost, 2), 'worked_at' => $at,
            ];
        }
        foreach (array_chunk($rows, 500) as $some) {
            StockHealth::upsert($some, ['branch_id', 'part_id']);
        }
    }

    /** A makes the first 80% of the profit of the branch, B the next 15%. */
    private function rank(int $branch, $at): void
    {
        $made = StockHealth::where('branch_id', $branch)->where('worked_at', $at)->where('profit', '>', 0);
        $total = (float) (clone $made)->sum('profit');
        $sum = 0.0;
        $grades = ['A' => [], 'B' => []];
        foreach ((clone $made)->orderByDesc('profit')->orderBy('id')->toBase()->cursor(['id', 'profit']) as $row) {
            $grade = $sum < $total * 0.8 - 0.001 ? 'A' : ($sum < $total * 0.95 - 0.001 ? 'B' : null);
            if (! $grade) {
                break;
            }
            $grades[$grade][] = $row->id;
            $sum += (float) $row->profit;
        }
        foreach ($grades as $grade => $ids) {
            foreach (array_chunk($ids, 900) as $some) {
                StockHealth::whereIn('id', $some)->update(['grade' => $grade]);
            }
        }
    }

    /** A part type and what it earned in a year for each 100 on the shelf. */
    public function types(): array
    {
        $year = 365 / max(1, $this->days()['health']);

        return StockHealth::seen()->toBase()->join('parts as p', 'p.id', '=', 'stock_health.part_id')->leftJoin('part_categories as c', 'c.id', '=', 'p.category_id')
            ->groupBy('c.id', 'c.name')
            ->selectRaw("c.id AS id, c.name AS name, COUNT(*) AS parts, SUM(value) AS value, SUM(profit) AS profit, SUM(CASE WHEN state = 'dead' THEN value ELSE 0 END) AS dead")
            ->orderByDesc('value')->limit(200)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name ?? 'No part type', 'parts' => (int) $r->parts, 'value' => round((float) $r->value, 2), 'profit' => round((float) $r->profit, 2), 'dead_value' => round((float) $r->dead, 2),
                'return_pct' => (float) $r->value > 0 ? (int) round((float) $r->profit * $year / (float) $r->value * 100) : null])->all();
    }

    /** @return array{value:float,dead:float,slow:float,spare:float,little:int} */
    public function totals(): array
    {
        $t = StockHealth::seen()->toBase()->selectRaw("SUM(value) AS value, SUM(CASE WHEN state = 'dead' THEN value ELSE 0 END) AS dead, SUM(CASE WHEN state = 'slow' THEN value ELSE 0 END) AS slow,
            SUM(CASE WHEN state = 'much' THEN spare_value ELSE 0 END) AS spare, SUM(CASE WHEN state = 'little' THEN 1 ELSE 0 END) AS little")->first();

        return ['value' => round((float) $t->value, 2), 'dead' => round((float) $t->dead, 2), 'slow' => round((float) $t->slow, 2), 'spare' => round((float) $t->spare, 2), 'little' => (int) $t->little];
    }
}

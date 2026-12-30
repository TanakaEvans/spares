<?php

namespace App\Services;

use App\Models\LostSale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What customers asked for and we could not sell (docs/product/05-service-kits.md §5.8). */
class LostSalesService
{
    private const RECENT_DAYS = 60;

    public function __construct(private readonly FeatureService $features) {}

    /** A search that found nothing. The same words by the same person within the hour count once, and half-typed words are replaced by the longer ones. */
    public function searched(string $words, int $branchId, ?int $userId, ?string $vehicle = null): void
    {
        $words = mb_strtolower(trim(preg_replace('/\s+/', ' ', $words)));
        if (mb_strlen($words) < 3 || ! $this->features->enabled('sales.lost_sales')) {
            return;
        }
        $last = LostSale::where('branch_id', $branchId)->where('user_id', $userId)->where('reason', 'not_found')->where('created_at', '>=', now()->subHour())->latest('id')->first();
        if ($last && (str_starts_with($words, $last->search_text) || str_starts_with($last->search_text, $words))) {
            $last->update(['search_text' => mb_substr(mb_strlen($words) > mb_strlen($last->search_text) ? $words : $last->search_text, 0, 150)]);

            return;
        }
        LostSale::create(['branch_id' => $branchId, 'user_id' => $userId, 'reason' => 'not_found', 'search_text' => mb_substr($words, 0, 150), 'vehicle' => $vehicle]);
    }

    /** Asked for but not on the shelf lately, per branch and part: "3|17" => 4. */
    public function outOfStock(int|array|null $branchId): array
    {
        if (! $this->features->enabled('sales.lost_sales')) {
            return [];
        }

        return LostSale::where('reason', 'out_of_stock')->whereNotNull('part_id')->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))
            ->groupBy('branch_id', 'part_id')->get(['branch_id', 'part_id', DB::raw('SUM(qty) as qty')])
            ->mapWithKeys(fn ($r) => ["{$r->branch_id}|{$r->part_id}" => (float) $r->qty])->all();
    }

    /** Parts asked for since then, most often first, with what they were worth. */
    public function parts(Carbon $since): Collection
    {
        return LostSale::seen()->with('part:id,part_number,description')->whereNotNull('part_id')->where('created_at', '>=', $since)
            ->groupBy('part_id')->selectRaw('part_id, COUNT(*) as times, SUM(qty) as qty, SUM(qty * COALESCE(price_at_time, 0)) as worth, MAX(created_at) as last_at')
            ->orderByDesc('times')->orderByDesc('worth')->limit(100)->get()
            ->map(fn ($r) => ['part_id' => $r->part_id, 'part_number' => $r->part?->part_number, 'description' => $r->part?->description, 'times' => (int) $r->times,
                'qty' => (float) $r->qty, 'worth' => round((float) $r->worth, 2), 'last_at' => Carbon::parse($r->last_at)->toDateString()]);
    }

    /** Words that found nothing, most often first. */
    public function words(Carbon $since): Collection
    {
        return LostSale::seen()->whereNull('part_id')->whereNotNull('search_text')->where('created_at', '>=', $since)
            ->groupBy('search_text')->selectRaw('search_text, COUNT(*) as times, SUM(qty) as qty, MAX(vehicle) as vehicle, MAX(created_at) as last_at')
            ->orderByDesc('times')->orderByDesc('last_at')->limit(100)->get()
            ->map(fn ($r) => ['words' => $r->search_text, 'times' => (int) $r->times, 'qty' => (float) $r->qty, 'vehicle' => $r->vehicle, 'last_at' => Carbon::parse($r->last_at)->toDateString()]);
    }
}

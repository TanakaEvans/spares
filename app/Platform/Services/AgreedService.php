<?php

namespace App\Platform\Services;

use App\Platform\Models\BackupCheck;
use App\Platform\Models\Business;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\Release;
use App\Platform\Models\ServiceDay;
use App\Services\Watch;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** What we agreed with a large customer, watched every minute and told every month. */
class AgreedService
{
    private const MOST_FAULTS = 100;

    /** Ask every such shop at its own address, as its people do. */
    public function watch(): void
    {
        $shops = Business::whereNotNull('service_percent')->where('status', 'active')->get()->values();
        if ($shops->isEmpty()) {
            return;
        }
        $answers = Http::pool(fn (Pool $pool) => $shops->map(fn (Business $b) => $pool->as($b->id)->timeout(10)->connectTimeout(5)->withoutRedirecting()->get($b->url('/up/shop')))->all());
        foreach ($shops as $shop) {
            $answer = $answers[$shop->id];
            $good = $answer instanceof Response && $answer->ok() && trim($answer->body()) === 'ok';
            $planned = ! $good && $shop->fresh()->shut_until?->isFuture();
            $this->note($shop, $good, $planned, $good ? (int) round(($answer->handlerStats()['total_time'] ?? 0) * 1000) : 0,
                $answer instanceof Response ? 'answer '.$answer->status() : 'no answer');
        }
    }

    private function note(Business $shop, bool $good, bool $planned, int $ms, string $fault): void
    {
        DB::connection('central')->transaction(function () use ($shop, $good, $planned, $ms, $fault) {
            $day = ServiceDay::where('business_id', $shop->id)->whereDate('day', today())->lockForUpdate()->first()
                ?? new ServiceDay(['business_id' => $shop->id, 'day' => today()->toDateString(), 'watched' => 0, 'down' => 0, 'planned' => 0, 'total_ms' => 0]);
            $day->watched++;
            $day->total_ms += $ms;
            if ($planned) {
                $day->planned++;
            } elseif (! $good) {
                $day->down++;
                $day->faults = array_slice([...($day->faults ?? []), [now()->format('H:i'), $fault]], 0, self::MOST_FAULTS);
            }
            $day->save();
        });
        // One bad minute can be the line; the second one is told, once.
        $key = "service.down.{$shop->id}";
        if ($good || $planned) {
            if ((int) Cache::pull($key) >= 2) {
                Watch::tell("{$shop->name} answers again.");
            }
        } else {
            Cache::add($key, 0, 86400);
            if ((int) Cache::increment($key) === 2) {
                app(ProvisionBusiness::class)->alert("{$shop->name} does not answer", "Since two minutes: {$fault}. {$shop->url()}");
            }
        }
    }

    /** @return array<string, mixed> */
    public function month(Business $shop, CarbonImmutable $month): array
    {
        $from = $month->startOfMonth()->max(CarbonImmutable::parse($shop->service_since)->startOfDay());
        $to = $month->endOfMonth()->min(CarbonImmutable::now());
        $minutes = max(0, (int) floor($from->diffInMinutes($to, false)));
        $days = ServiceDay::where('business_id', $shop->id)->whereDate('day', '>=', $from)->whereDate('day', '<=', $to)->orderBy('day')->get();
        $planned = (int) $days->sum('planned');
        $down = (int) $days->sum('down');
        // A minute in which nobody looked is not a good minute: perhaps we were all down.
        $unseen = max(0, $minutes - (int) $days->sum('watched'));
        $counted = max(0, $minutes - $planned);
        $good = $days->sum('watched') - $down - $planned;
        $asked = HelpRequest::where('business_id', $shop->id)->where('created_at', '>=', $from)->where('created_at', '<=', $to)->get();
        $hours = $shop->service_answer_hours;
        $late = $hours ? $asked->filter(fn ($h) => $h->created_at->diffInMinutes($h->answered_at ? CarbonImmutable::parse($h->answered_at) : now()) > $hours * 60)->count() : 0;
        $percent = $counted > 0 ? floor(min(1, ($counted - $down - $unseen) / $counted) * 10000) / 100 : null;

        return [
            'shop' => $shop->name, 'month' => $month->format('F Y'), 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'agreed' => (float) $shop->service_percent, 'percent' => $percent, 'kept' => $percent === null || $percent >= (float) $shop->service_percent,
            'minutes' => $minutes, 'down' => $down, 'unseen' => $unseen, 'planned' => $planned, 'ms' => $good > 0 ? (int) round($days->sum('total_ms') / $good) : null,
            'faults' => $days->flatMap(fn ($d) => array_map(fn ($f) => $d->day->toDateString()." {$f[0]}: {$f[1]}", $d->faults ?? []))->take(60)->values()->all(),
            'answer_hours' => $hours, 'asked' => $asked->count(), 'late' => $late,
            'updates' => Release::where('business_id', $shop->id)->where('created_at', '>=', $from)->where('created_at', '<=', $to)->orderBy('id')->get()->map(fn ($r) => $r->created_at->format('Y-m-d H:i').": {$r->version} {$r->result}")->all(),
            'backup' => $shop->last_backup_at?->toDateTimeString(),
            'proved' => BackupCheck::where('business_id', $shop->id)->where('passed', true)->max('created_at'),
        ];
    }

    public function pdf(Business $shop, CarbonImmutable $month): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('platform.service-report', ['r' => $this->month($shop, $month), 'us' => app(PlatformRules::class)->detail('company_name')])->setPaper('a4');
    }
}

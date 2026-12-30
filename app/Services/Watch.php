<?php

namespace App\Services;

use App\Platform\Models\Business;
use App\Platform\Models\DatabaseServer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** What a watching program outside asks every minute (/up/deep). Says what is wrong, never anything about a shop's work. */
class Watch
{
    /** @return array{ok:bool,checks:array<string,array{ok:bool,say:string}>} */
    public function look(): array
    {
        $checks = array_map(function (callable $c) {
            try {
                [$ok, $say] = $c();
            } catch (Throwable $e) {
                Log::error('watch.failed', ['error' => $e->getMessage()]);
                [$ok, $say] = [false, 'Does not answer'];
            }

            return ['ok' => $ok, 'say' => $say];
        }, array_filter([
            'database' => fn () => [DB::select('select 1') !== [], 'Answers'],
            'scheduler' => fn () => $this->scheduler(),
            'queue' => fn () => $this->queue(),
            'disk' => fn () => $this->disk(),
            'database_servers' => config('tenancy.enabled') ? fn () => $this->servers() : null,
            'backups' => config('tenancy.enabled') ? fn () => $this->backups() : null,
            'read_copy' => ! config('tenancy.enabled') && app(ReadCopy::class)->place() ? function () {
                $s = app(ReadCopy::class)->behind();

                return [$s !== null && $s <= config('ops.read_max_behind'), $s === null ? 'Does not answer' : "{$s} seconds behind"];
            } : null,
        ]));

        return ['ok' => ! in_array(false, array_column($checks, 'ok'), true), 'checks' => $checks];
    }

    /** To the channel where we hear about faults. */
    public static function tell(string $text): void
    {
        if (! $url = config('ops.alert_url')) {
            return;
        }
        try {
            Http::timeout(5)->post($url, ['text' => $text])->throw();
        } catch (Throwable $e) {
            Log::error('watch.alert_not_sent', ['error' => $e->getMessage()]);
        }
    }

    private function scheduler(): array
    {
        $beat = Cache::get('scheduler.heartbeat');
        $minutes = $beat ? (int) Carbon::parse($beat)->diffInMinutes(now()) : null;

        return [$minutes !== null && $minutes <= 5, $minutes === null ? 'Never ran' : "Ran {$minutes} minutes ago"];
    }

    private function queue(): array
    {
        $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp)->min('available_at');
        $wait = $oldest ? intdiv(now()->timestamp - $oldest, 60) : 0;

        return [$wait <= 10, "Longest wait {$wait} minutes"];
    }

    private function disk(): array
    {
        $dir = config('tenancy.central_storage') ?: storage_path();
        $free = (int) floor(disk_free_space($dir) / disk_total_space($dir) * 100);

        return [$free >= 10, "{$free}% free"];
    }

    private function servers(): array
    {
        $silent = DatabaseServer::all()->reject(function (DatabaseServer $s) {
            try {
                return DB::connection($s->connection)->select('select 1') !== [];
            } catch (Throwable) {
                return false;
            }
        })->pluck('name');

        return [$silent->isEmpty(), $silent->isEmpty() ? 'All answer' : 'No answer: '.$silent->implode(', ')];
    }

    private function backups(): array
    {
        $late = Business::where('status', 'active')->whereNull('practice_of')->where('created_at', '<', now()->subHours(30))
            ->where(fn ($q) => $q->whereNull('last_backup_at')->orWhere('last_backup_at', '<', now()->subHours(30)))->count();

        return [$late === 0, "{$late} late"];
    }
}

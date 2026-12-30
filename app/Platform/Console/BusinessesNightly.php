<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use App\Platform\Services\BackupVault;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\UsageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BusinessesNightly extends Command
{
    protected $signature = 'businesses:nightly {--all : do every business now} {--business=}';

    protected $description = 'Backup, System check and counts for the businesses whose turn it is';

    use PicksBusinesses;

    private const SLOTS = 32; // quarters of an hour from 21:00 to 05:00

    public function handle(BackupVault $vault, UsageService $usage, ProvisionBusiness $platform): int
    {
        $slot = intdiv((now()->hour + 3) % 24 * 60 + now()->minute, 15);
        $faults = [];
        foreach ($this->chosen() as $business) {
            if ($business->practice_of) {
                continue; // made-up data
            }
            // A business that missed its turn (server was off) is caught up as soon as the night work runs again.
            $due = crc32($business->id) % self::SLOTS === $slot || ($business->last_backup_at?->lt(now()->subHours(26)) ?? true);
            if (! $due && ! $this->option('all') && ! $this->option('business')) {
                continue;
            }
            try {
                $vault->backup($business);
                $snapshot = $usage->snapshot($business);
                $this->line("{$business->name}: backed up, check {$snapshot->health}");
                if ($snapshot->health === 'fail') {
                    $faults[] = "{$business->name}: System check is red";
                }
            } catch (\Throwable $e) {
                Log::error('platform.nightly_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
                $this->error("{$business->name}: {$e->getMessage()}");
                $faults[] = "{$business->name}: {$e->getMessage()}";
            }
        }
        if ($faults !== []) {
            $platform->alert('Night work needs attention', implode("\n", $faults));
        }

        return $faults === [] ? self::SUCCESS : self::FAILURE;
    }
}

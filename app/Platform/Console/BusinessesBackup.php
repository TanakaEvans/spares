<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use App\Platform\Services\BackupVault;
use Illuminate\Console\Command;

class BusinessesBackup extends Command
{
    protected $signature = 'businesses:backup {--business=}';

    protected $description = 'Back up one business or all of them';

    use PicksBusinesses;

    public function handle(BackupVault $vault): int
    {
        $failed = 0;
        foreach ($this->chosen() as $business) {
            try {
                $this->info($business->name.': '.basename($vault->backup($business)));
            } catch (\Throwable $e) {
                $this->error($business->name.': '.$e->getMessage());
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

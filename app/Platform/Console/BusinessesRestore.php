<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use App\Platform\Services\BackupVault;
use Illuminate\Console\Command;

class BusinessesRestore extends Command
{
    protected $signature = 'businesses:restore {business} {file : full path of the backup} {--yes}';

    protected $description = 'Put one business back to a backup. No other business is touched';

    use PicksBusinesses;

    public function handle(BackupVault $vault): int
    {
        $business = $this->one($this->argument('business'));
        if (! $this->option('yes') && ! $this->confirm("Everything {$business->name} did after this backup will be lost. Go on?")) {
            return self::FAILURE;
        }
        $this->info('Put back. The state just before is kept in '.$vault->restore($business, $this->argument('file')));

        return self::SUCCESS;
    }
}

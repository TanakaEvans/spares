<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use App\Platform\Services\BackupVault;
use App\Platform\Services\ProvisionBusiness;
use Illuminate\Console\Command;

class BusinessesCheckBackup extends Command
{
    protected $signature = 'businesses:check-backup {--business=} {--random}';

    protected $description = 'Restore a backup into a spare database and compare it table by table';

    use PicksBusinesses;

    public function handle(BackupVault $vault, ProvisionBusiness $platform): int
    {
        $list = $this->option('random') ? $this->chosen()->shuffle()->take(1) : $this->chosen();
        $failed = 0;
        foreach ($list as $business) {
            $check = $vault->check($business);
            $this->line(($check->passed ? '<info>PASS</info> ' : '<error>FAIL</error> ').$business->name.': '.$check->message);
            if (! $check->passed) {
                $failed++;
                $platform->alert('Backup test failed for '.$business->name, $check->message);
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

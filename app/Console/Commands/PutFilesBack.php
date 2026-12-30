<?php

namespace App\Console\Commands;

use App\Platform\Services\FileCopies;
use Illuminate\Console\Command;

class PutFilesBack extends Command
{
    protected $signature = 'backup:files-back';

    protected $description = 'Bring back photos, signatures and slips that are missing here from the second backup location';

    public function handle(FileCopies $files): int
    {
        $away = config('tenancy.backup.second_location');
        if (config('tenancy.enabled') || ! $away) {
            $this->error($away ? 'On a hosted server, restore a business: its files come back with it.' : 'No second location is set (PLATFORM_BACKUP_DIR).');

            return self::FAILURE;
        }
        $this->info($files->putBack($away.'/files').' files came back.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Platform\Services\BackupVault;
use App\Platform\Services\FileCopies;
use App\Services\BackupService;
use App\Services\NotificationRouterService;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class BackupDatabase extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Dump the database to storage/app/backups (gzipped) and apply retention';

    public function handle(BackupService $backups, NotificationRouterService $notifications): int
    {
        try {
            $file = $backups->run();
            // A locked copy in another place: a second disk, or a folder that a cloud service copies when there is a line.
            if (! config('tenancy.enabled') && $away = config('tenancy.backup.second_location')) {
                File::ensureDirectoryExists($away);
                app(BackupVault::class)->encrypt($file, $away.DIRECTORY_SEPARATOR.basename($file).'.enc');
                app(FileCopies::class)->keep($away.'/files', (int) app(SettingsService::class)->get('backup.retention_days'));
            }
            $this->info('Backup written: '.basename($file).' ('.round(filesize($file) / 1024).' KB)');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('backup.failed', ['error' => $e->getMessage()]);
            $this->error('Backup failed: '.$e->getMessage());
            try {
                $notifications->fire('system.backup_failed', [
                    'title' => 'Database backup failed',
                    'message' => $e->getMessage(),
                    'url' => 'admin.backups.index',
                ]);
            } catch (\Throwable) {
                // notification plumbing must never mask the backup failure
            }

            return self::FAILURE;
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use App\Services\PermissionUpdater;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/** Brings a one-shop installation to this release. Hosted shops use businesses:update. */
class UpdateApp extends Command
{
    protected $signature = 'app:update';

    protected $description = 'Bring this shop to the installed release: backup first, then database changes and new permissions. Safe to run again';

    public function handle(BackupService $backups, PermissionUpdater $permissions): int
    {
        if (config('tenancy.enabled')) {
            $this->error('This server runs many shops. Use businesses:update.');

            return self::FAILURE;
        }
        // Closed for a minute: a sale made after the backup would be lost if we have to go back.
        $wasDown = app()->isDownForMaintenance();
        $wasDown || Artisan::call('down', ['--retry' => 15]);
        try {
            return $this->update($backups, $permissions);
        } finally {
            $wasDown || Artisan::call('up');
        }
    }

    private function update(BackupService $backups, PermissionUpdater $permissions): int
    {
        try {
            $file = $backups->run();
        } catch (Throwable $e) {
            $this->error('Nothing was changed: the backup failed. '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Backup made: '.$file);
        try {
            if (Artisan::call('migrate', ['--force' => true], $this->output) !== 0) {
                throw new \RuntimeException('the database change stopped.');
            }
            $this->info($permissions->addNew().' new permissions added.');
        } catch (Throwable $e) {
            $this->error('The update did not finish: '.$e->getMessage());
            try {
                $backups->putBack($file);
                $this->line('Your data was put back as it was before. Now put the old program files back too, and send us the message above.');
            } catch (Throwable $again) {
                $this->error('Putting the data back failed as well: '.$again->getMessage());
            }
            $this->line('The backup is in: '.$file);

            return self::FAILURE;
        }
        Artisan::call('optimize:clear');
        $this->info('This shop is up to date.');

        return self::SUCCESS;
    }
}

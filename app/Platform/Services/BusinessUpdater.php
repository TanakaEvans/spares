<?php

namespace App\Platform\Services;

use App\Platform\Models\Business;
use App\Platform\Models\Release;
use App\Services\Health\HealthCheckRunner;
use App\Services\PermissionUpdater;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Brings one business to the present release: backup, database changes, new
 * permission keys, System check. A fault puts that business back as it was and
 * the caller stops the wave (docs/product/10 §10.8).
 */
class BusinessUpdater
{
    public function __construct(private readonly BackupVault $vault) {}

    public function update(Business $business): Release
    {
        $version = (string) config('tenancy.release');
        $backup = null;
        try {
            $redBefore = $business->within(fn () => $this->red());
            $business->shut(); // a sale made after the backup would be lost if we have to go back
            $backup = $this->vault->backup($business);
            $business->within(function () {
                if (Artisan::call('migrate', ['--force' => true, '--path' => [database_path('migrations')], '--realpath' => true]) !== 0) {
                    throw new RuntimeException('Database change failed: '.trim(Artisan::output()));
                }
                app(PermissionUpdater::class)->addNew();
            });
            if ($new = array_diff($business->within(fn () => $this->red()), $redBefore)) {
                throw new RuntimeException('System check turned red: '.implode('; ', $new));
            }
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if ($backup !== null) {
                try {
                    $this->vault->restore($business, $backup);
                    $message .= ' (put back as it was)';
                } catch (Throwable $r) {
                    $message .= ' AND PUTTING IT BACK FAILED: '.$r->getMessage().' Backup: '.$backup;
                }
            }
            $business->openAgain();
            Log::critical('platform.update_failed', ['business' => $business->id, 'error' => $message]);

            return Release::create(['version' => $version, 'business_id' => $business->id, 'result' => 'failed', 'message' => $message]);
        }

        $business->openAgain();
        $business->update(['release' => $version]);

        return Release::create(['version' => $version, 'business_id' => $business->id, 'result' => 'updated']);
    }

    /** @return list<string> */
    private function red(): array
    {
        return collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->pluck('label')->values()->all();
    }
}

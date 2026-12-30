<?php

namespace App\Platform\Services;

use App\Models\Setting;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Business;
use App\Services\BackupService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A shop's own test copy: its real data at its own address, updated before the
 * shop itself. It writes to nobody and is connected to nothing.
 */
class TestCopy
{
    /** Whatever could reach the world outside, or let somebody in from there. */
    private const EMPTIED = ['sessions', 'jobs', 'failed_jobs', 'cache', 'cache_locks', 'login_links', 'sign_ins', 'api_keys', 'webhooks', 'webhook_deliveries', 'file_jobs', 'file_runs', 'work_accounts'];

    public function __construct(private readonly ProvisionBusiness $provision, private readonly BackupService $backups) {}

    /** Make it, or make it anew from the shop as it is now. */
    public function make(Business $shop): Business
    {
        if ($shop->practice_of) {
            throw new RefusedException('This is a practice shop or a test copy itself.');
        }
        $this->remove($shop);
        $copy = $this->provision->create(['name' => 'TEST '.Str::limit($shop->name, 60, ''), 'slug' => Str::limit($shop->slug, 32, '').'-test', 'owner_name' => $shop->contact_name ?: 'Test',
            'owner_email' => 'test@example.invalid', 'practice_of' => $shop->id, 'status' => 'creating', 'wave' => 1])['business'];
        $dump = tempnam(sys_get_temp_dir(), 'sp');
        try {
            $from = $shop->within(function () use ($dump) {
                $this->backups->dumpTo($dump);

                return storage_path('app/public');
            });
            $copy->within(function () use ($dump, $from) {
                $this->backups->putBack($dump);
                Schema::disableForeignKeyConstraints();
                foreach (self::EMPTIED as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }
                Schema::enableForeignKeyConstraints();
                Setting::where('key', 'like', 'comms.%')->delete();
                Cache::flush();
                if (is_dir($from)) {
                    File::copyDirectory($from, storage_path('app/public'));
                }
            });
        } catch (\Throwable $e) {
            tenancy()->end();
            $this->provision->erase($copy);
            throw $e;
        } finally {
            @unlink($dump);
        }
        $copy->update(['status' => 'active', 'is_copy' => true, 'copied_at' => now(), 'release' => $shop->release]);

        return $copy;
    }

    public function of(Business $shop): ?Business
    {
        return Business::where('practice_of', $shop->id)->where('is_copy', true)->first();
    }

    public function remove(Business $shop): void
    {
        if ($copy = $this->of($shop)) {
            $this->provision->erase($copy);
        }
    }
}

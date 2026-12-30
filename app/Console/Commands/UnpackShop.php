<?php

namespace App\Console\Commands;

use App\Fiscal\FiscalConnect;
use App\Platform\Services\TwoStep;
use App\Services\BackupService;
use App\Services\PermissionUpdater;
use App\Services\ShopPackage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class UnpackShop extends Command
{
    protected $signature = 'app:unpack {file}';

    protected $description = 'Load a package from app:pack into this new, empty in-shop installation';

    public function handle(ShopPackage $package, BackupService $backups, PermissionUpdater $permissions, TwoStep $twoStep): int
    {
        if (config('tenancy.enabled')) {
            $this->error('This server runs many shops. Use businesses:adopt --package.');

            return self::FAILURE;
        }
        foreach (['sales_documents', 'stock_ledger', 'gl_journals', 'parts', 'customers'] as $table) {
            // The walk-in customer of a new installation is not work.
            if (Schema::hasTable($table) && DB::table($table)->count() > ($table === 'customers' ? 1 : 0)) {
                $this->error('There is work in this shop already. A package can only go into a new, empty installation.');

                return self::FAILURE;
            }
        }
        try {
            ['dir' => $dir, 'about' => $about] = $package->open($this->argument('file'), (string) $this->secret('Password of the package'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        try {
            $safety = $backups->run();
            $backups->putBack("{$dir}/database.sql");
            if ($different = $package->different($about)) {
                $backups->putBack($safety);
                $this->error('The figures differ ('.implode(', ', $different).'). This installation was put back as it was.');

                return self::FAILURE;
            }
            $package->placeFiles($dir);
            Artisan::call('migrate', ['--force' => true]);
            $twoStep->forgetEverybody();
            app(FiscalConnect::class)->moved($about['fiscal_keys'] ?? []);
            $permissions->addNew();
        } finally {
            File::deleteDirectory($dir);
        }
        Artisan::call('optimize:clear');
        $this->info('Every figure is the same.');
        $this->line('People who used a code from their phone sign in with the password only, and can connect the phone again.');
        $this->line('Add this line to .env, so QR codes already printed stay valid:');
        $this->line('DOCUMENT_STAMP_KEY="'.$about['stamp_key'].'"');

        return self::SUCCESS;
    }
}

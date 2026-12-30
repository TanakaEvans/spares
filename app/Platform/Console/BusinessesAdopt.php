<?php

namespace App\Platform\Console;

use App\Fiscal\FiscalConnect;
use App\Models\Company;
use App\Platform\Models\Business;
use App\Platform\Models\DatabaseServer;
use App\Platform\Services\BooksComparison;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\SqlLoader;
use App\Platform\Services\TwoStep;
use App\Services\BackupService;
use App\Services\ShopPackage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BusinessesAdopt extends Command
{
    protected $signature = 'businesses:adopt {database : name of the existing database, or a file from app:pack} {name} {address} {owner} {email} {--logo= : folder that holds the old public/uploads}';

    protected $description = 'Copy an existing one-shop installation into a new business. The old database is only read';

    public function handle(BackupService $backups, SqlLoader $loader, BooksComparison $books, ProvisionBusiness $platform, ShopPackage $package, TwoStep $twoStep): int
    {
        $slug = $platform->address($this->argument('address'));
        $dump = tempnam(sys_get_temp_dir(), 'sp');
        $packed = is_file($this->argument('database')) ? $package->open($this->argument('database'), (string) $this->secret('Password of the package')) : null;
        if ($packed) {
            $before = $packed['about']['figures'];
            copy($packed['dir'].'/database.sql', $dump);
        } else {
            $before = $this->read($dump, $backups, $books);
        }
        $id = Business::newId();
        $business = new Business(['id' => $id, 'name' => $this->argument('name'), 'slug' => $slug, 'status' => 'creating', 'wave' => 3,
            'database_server_id' => DatabaseServer::firstOrFail()->id, 'release' => config('tenancy.release'),
            // The key in use today, so QR codes already printed stay valid.
            'signing_key' => $packed['about']['stamp_key'] ?? (string) config('app.key'), 'contact_name' => $this->argument('owner'), 'contact_email' => $this->argument('email')]);
        $business->setInternal('db_name', config('tenancy.database.prefix').$id);
        $business->setInternal('db_username', config('tenancy.database.prefix').$id);
        $business->setInternal('db_password', Str::random(32));
        $business->save();
        $business->domains()->create(['domain' => $slug.'.'.config('tenancy.base_domain'), 'is_primary' => true]);

        try {
            $business->database()->manager()->createDatabase($business);
            $after = $business->within(function () use ($loader, $dump, $books, $packed, $package, $twoStep) {
                foreach (['app/private', 'app/public/brand', 'app/backups', 'framework/cache/data'] as $dir) {
                    File::ensureDirectoryExists(storage_path($dir));
                }
                $loader->load(DB::connection(), $dump);
                DB::purge('tenant');
                $figures = $books->figures(); // before anything is changed
                Artisan::call('migrate', ['--force' => true, '--path' => [database_path('migrations')], '--realpath' => true]);
                $twoStep->forgetEverybody();
                app(FiscalConnect::class)->moved($packed['about']['fiscal_keys'] ?? []);
                $packed ? $package->placeFiles($packed['dir']) : $this->moveLogo();

                return $figures;
            });
        } catch (\Throwable $e) {
            $platform->erase($business);
            throw $e;
        } finally {
            @unlink($dump);
            $packed && File::deleteDirectory($packed['dir']);
        }

        $different = array_filter(array_keys($before + $after), fn ($k) => ($before[$k] ?? null) !== ($after[$k] ?? null));
        $this->table(['Figure', 'Old', 'New', ''], collect($before)->map(fn ($v, $k) => [$k, $v, $after[$k] ?? '-', $v === ($after[$k] ?? null) ? 'same' : 'DIFFERENT'])->values());
        if ($different !== []) {
            $platform->erase($business);
            $this->error('The figures differ. The new business was removed; the old one is unchanged.');

            return self::FAILURE;
        }
        $business->update(['status' => 'active']);
        $this->info("{$business->id}: every figure is the same. Address: {$business->url()}  The old database is unchanged.");

        return self::SUCCESS;
    }

    /** The figures of the old shop; its data goes into the file. */
    private function read(string $dump, BackupService $backups, BooksComparison $books): array
    {
        config(['database.connections.old_shop' => ['database' => $this->argument('database')] + config('database.connections.central')]);

        $default = config('database.default');
        config(['database.default' => 'old_shop']);
        DB::setDefaultConnection('old_shop');
        try {
            $before = $books->figures();
            $backups->dumpTo($dump);
        } finally {
            config(['database.default' => $default]);
            DB::setDefaultConnection($default);
        }

        return $before;
    }

    private function moveLogo(): void
    {
        $company = Company::first();
        $old = rtrim($this->option('logo') ?: public_path(), '/\\').'/'.ltrim((string) $company?->logo, '/');
        if ($company?->logo && preg_match('/\.(jpe?g|png|gif|webp)$/i', $old, $m) && is_file($old)) {
            $name = 'brand/logo-'.Str::lower(Str::random(12)).'.'.strtolower($m[1]);
            File::copy($old, storage_path('app/public/'.$name));
            $company->update(['logo' => $name]);
        }
    }
}

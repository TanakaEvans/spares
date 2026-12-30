<?php

namespace App\Platform\Services;

use App\Platform\Models\Business;
use App\Services\BackupService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * A ready-made empty shop, prepared once per release and copied for every new
 * business: seconds instead of running every migration and seeder at sign-up.
 */
class TemplateDatabase
{
    public function __construct(private readonly BackupService $backups)
    {
    }

    /** Path of the prepared copy for the code as it is now, built if missing. */
    public function file(): string
    {
        $dir = config('tenancy.central_storage').'/app/platform';
        if (app()->runningUnitTests()) {
            $dir = sys_get_temp_dir().'/sparespro-test-template'; // shared by the parts of the suite that run side by side
        }
        File::ensureDirectoryExists($dir);
        $file = $dir.'/template-'.$this->fingerprint().'.db';

        $lock = fopen($dir.'/template.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            if (! is_file($file)) {
                $this->build($file);
                foreach (File::glob($dir.'/template-*.db') as $old) {
                    if ($old !== $file && basename($old) !== basename($file)) {
                        File::delete($old);
                    }
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $file;
    }

    private function build(string $file): void
    {
        // Not saved: the template is not a business and must never be found by an address.
        $template = new Business(['id' => 'template', 'name' => 'Template']);
        $template->setInternal('db_name', config('tenancy.database.prefix').'template');
        $manager = $template->database()->manager();
        if ($manager->databaseExists($template->database()->getName())) {
            $this->drop($template); // left by an interrupted build; the name is reserved for us
        }
        $template->database()->makeCredentials();
        $manager->createDatabase($template);

        try {
            $template->within(function () use ($file) {
                config(['setup.admin.create' => false]);
                Artisan::call('migrate', ['--force' => true, '--path' => [database_path('migrations')], '--realpath' => true]);
                Artisan::call('db:seed', ['--force' => true]);
                $this->backups->dumpTo($file.'.part');
            });
            rename($file.'.part', $file);
        } finally {
            config(['setup.admin.create' => true]);
            @unlink($file.'.part');
            $this->drop($template);
            File::deleteDirectory(config('tenancy.central_storage').'/businesses/template');
        }
    }

    private function drop(Business $template): void
    {
        $template->database()->makeCredentials();
        $template->database()->manager()->deleteDatabase($template);
        if (method_exists($template->database()->manager(), 'deleteUser')) {
            $template->database()->manager()->deleteUser($template->database());
        }
    }

    private function fingerprint(): string
    {
        $files = [...File::glob(database_path('migrations/*.php')), ...File::glob(database_path('seeders/*.php')),
            ...File::glob(database_path('data/*.csv')), base_path('routes/web.php'), config_path('setup.php')];
        // The month: financial periods are laid out from the current date.
        $parts = [now()->format('Y-m'), config('tenancy.release')];
        foreach ($files as $f) {
            $parts[] = basename($f).md5_file($f);
        }

        return substr(sha1(implode('|', $parts)), 0, 12);
    }
}

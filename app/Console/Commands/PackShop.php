<?php

namespace App\Console\Commands;

use App\Platform\Models\Business;
use App\Services\ShopPackage;
use Illuminate\Console\Command;

class PackShop extends Command
{
    protected $signature = 'app:pack {file : where to write the package} {--business= : on our server: which shop}';

    protected $description = 'Put one whole shop in one locked file, to move it to or from our server. Only reads';

    public function handle(ShopPackage $package): int
    {
        $password = (string) $this->secret('Choose a password for the package (10 letters or more)');
        try {
            if (config('tenancy.enabled')) {
                Business::findOrFail((string) $this->option('business'))->within(fn () => $package->make($this->argument('file'), $password));
            } else {
                $package->make($this->argument('file'), $password);
            }
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Written: '.$this->argument('file').'. Stop working in this shop now: later sales are not in the package.');

        return self::SUCCESS;
    }
}

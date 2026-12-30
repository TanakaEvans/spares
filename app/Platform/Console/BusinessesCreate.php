<?php

namespace App\Platform\Console;

use App\Platform\Services\ProvisionBusiness;
use Illuminate\Console\Command;

class BusinessesCreate extends Command
{
    protected $signature = 'businesses:create {name} {address} {owner} {email} {--wave=3}';

    protected $description = 'Create a shop and print the one-time link for its owner';

    public function handle(ProvisionBusiness $provision): int
    {
        $start = microtime(true);
        $made = $provision->create(['name' => $this->argument('name'), 'slug' => $this->argument('address'),
            'owner_name' => $this->argument('owner'), 'owner_email' => $this->argument('email'), 'wave' => (int) $this->option('wave')]);
        $this->info(sprintf('%s created in %.1f s: %s', $made['business']->id, microtime(true) - $start, $made['business']->url()));
        $this->line('Link for the owner (works once, 7 days): '.$made['link']);

        return self::SUCCESS;
    }
}

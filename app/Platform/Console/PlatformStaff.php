<?php

namespace App\Platform\Console;

use App\Platform\Models\PlatformUser;
use App\Platform\Services\StaffService;
use Illuminate\Console\Command;

class PlatformStaff extends Command
{
    protected $signature = 'platform:staff {email} {name?} {--role=owner}';

    protected $description = 'Add one of our own people to the console, or give them a new link (lost phone)';

    public function handle(StaffService $staff): int
    {
        $user = PlatformUser::where('email', strtolower($this->argument('email')))->first();
        $link = $user ? $staff->link($user) : $staff->add($this->argument('name') ?: $this->argument('email'), $this->argument('email'), $this->option('role'));
        $this->info('Open this link once, within 3 days: '.$link);

        return self::SUCCESS;
    }
}

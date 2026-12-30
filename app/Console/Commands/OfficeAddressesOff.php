<?php

namespace App\Console\Commands;

use App\Services\AuditLogService;
use App\Services\SettingsService;
use Illuminate\Console\Command;

/** For an owner who can no longer come in from the office, for example after a new internet line. */
class OfficeAddressesOff extends Command
{
    protected $signature = 'people:office-addresses-off';

    protected $description = 'Open the head-office screens from every address again';

    public function handle(SettingsService $settings, AuditLogService $audit): int
    {
        $settings->set('security.office_addresses', '');
        $audit->record('safety.office_addresses_off', note: 'Switched off on the server');
        $this->info('The head-office screens open from every address.');

        return self::SUCCESS;
    }
}

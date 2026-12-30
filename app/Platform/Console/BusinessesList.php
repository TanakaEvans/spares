<?php

namespace App\Platform\Console;

use App\Platform\Models\Business;
use Illuminate\Console\Command;

class BusinessesList extends Command
{
    protected $signature = 'businesses:list';

    protected $description = 'Every business with its address, status, release, last backup and check';

    public function handle(): int
    {
        $this->table(['Id', 'Name', 'Address', 'Status', 'Wave', 'Release', 'Last backup', 'Check'], Business::orderBy('created_at')->get()->map(fn ($b) => [
            $b->id, $b->name, $b->primaryDomain(), $b->status, $b->wave, $b->release, $b->last_backup_at?->diffForHumans() ?? 'never', $b->last_health ?? '-',
        ]));

        return self::SUCCESS;
    }
}

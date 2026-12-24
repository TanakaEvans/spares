<?php

namespace App\Console\Commands;

use App\Services\PartWords;
use Illuminate\Console\Command;

/** Parts that were loaded or changed in bulk are found again. Runs each night; safe to run at any time. */
class IndexParts extends Command
{
    protected $signature = 'parts:index';

    protected $description = 'Make parts that were loaded or changed in bulk findable in every search';

    public function handle(): int
    {
        $this->info(PartWords::catchUp().' part(s) made findable.');

        return self::SUCCESS;
    }
}

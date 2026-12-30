<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class BusinessesRun extends Command
{
    protected $signature = 'businesses:run {what : an artisan command, in quotes} {--business= : id or address; leave out for all}';

    protected $description = 'Run an artisan command inside one business or every business';

    use PicksBusinesses;

    public function handle(): int
    {
        $what = (string) $this->argument('what');
        if (! $this->option('business') && preg_match('/^(migrate:(fresh|refresh|reset|rollback)|db:wipe|db:seed)\b/', $what)) {
            $this->error('That can destroy data. Name one business with --business.');

            return self::FAILURE;
        }
        $failed = 0;
        foreach ($this->chosen() as $business) {
            $this->line("<comment>{$business->name}</comment> ({$business->id})");
            try {
                $code = $business->within(fn () => Artisan::call($what, [], $this->output));
            } catch (\Throwable $e) {
                $this->error($e->getMessage());
                $code = 1;
            }
            $failed += $code === 0 ? 0 : 1;
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

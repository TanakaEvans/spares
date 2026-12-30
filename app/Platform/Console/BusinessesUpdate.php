<?php

namespace App\Platform\Console;

use App\Platform\Console\Concerns\PicksBusinesses;
use App\Platform\Models\Business;
use App\Platform\Models\Release;
use App\Platform\Services\BusinessUpdater;
use App\Platform\Services\ProvisionBusiness;
use Illuminate\Console\Command;

class BusinessesUpdate extends Command
{
    protected $signature = 'businesses:update {--wave= : 0 ours, 1 volunteers, 2 first tenth, 3 everyone} {--business=} {--due : those whose own chosen time is now}';

    protected $description = 'Bring businesses to this release: backup, database changes, check. Stops at the first fault';

    use PicksBusinesses;

    public function handle(BusinessUpdater $updater, ProvisionBusiness $platform): int
    {
        $wave = $this->option('wave');
        if ($this->option('due')) {
            return $this->due($updater, $platform);
        }
        if ($wave === null && ! $this->option('business')) {
            $this->error('Choose --wave=0, then 1, 2 and 3, or one --business.');

            return self::FAILURE;
        }
        if ($wave !== null && ! $this->option('business')) {
            $behind = Business::where('wave', '<', (int) $wave)->whereNull('update_hour')->whereNotIn('status', ['creating', 'closed', 'deleted'])
                ->where(fn ($q) => $q->whereNull('release')->orWhere('release', '!=', config('tenancy.release')))->count();
            if ($behind > 0) {
                $this->error("{$behind} business(es) of an earlier wave are not on this release yet. Finish those first.");

                return self::FAILURE;
            }
        }
        foreach ($this->chosen()->when($wave !== null, fn ($c) => $c->where('wave', (int) $wave)) as $business) {
            if ($business->update_hour !== null && ! $this->option('business')) {
                $this->line("{$business->name}: at its own time, ".($business->update_day ? now()->startOfWeek()->addDays($business->update_day - 1)->format('l').' ' : '')."{$business->update_hour}:00");

                continue;
            }
            $result = $updater->update($business);
            $this->line(($result->result === 'updated' ? '<info>updated</info> ' : '<error>FAILED</error>  ').$business->name.($result->message ? ': '.$result->message : ''));
            if ($result->result !== 'updated') {
                Release::create(['version' => config('tenancy.release'), 'result' => 'stopped', 'message' => "Wave stopped at {$business->id}"]);
                $platform->alert('Update stopped at '.$business->name, (string) $result->message);

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /** Only when all others of our own and the volunteers have it: a customer who chose a time never goes first. */
    private function due(BusinessUpdater $updater, ProvisionBusiness $platform): int
    {
        $behind = fn ($q) => $q->where(fn ($w) => $w->whereNull('release')->orWhere('release', '!=', config('tenancy.release')))->whereNotIn('status', ['creating', 'closed', 'deleted']);
        if ($behind(Business::query())->whereNull('update_hour')->where('wave', '<=', 1)->exists()) {
            return self::SUCCESS;
        }
        $failed = 0;
        foreach ($behind(Business::query())->whereNotNull('update_hour')->get()->filter(fn (Business $b) => $b->wantsUpdateNow()) as $business) {
            if (Release::where(['business_id' => $business->id, 'version' => config('tenancy.release'), 'result' => 'failed'])->exists()) {
                continue; // somebody looks first; then: --business
            }
            $result = $updater->update($business);
            $this->line("{$result->result} {$business->name}");
            if ($result->result !== 'updated') {
                $failed++;
                $platform->alert('Update failed at '.$business->name, (string) $result->message);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

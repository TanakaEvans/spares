<?php

namespace App\Fiscal;

use App\Fiscal\Models\FiscalDevice;
use App\Services\CountryService;

/** How the connection of a branch with the tax office is, for the till, the status page, the console and the system check. */
class FiscalState
{
    public function __construct(private readonly CountryService $country) {}

    /** @return array{status:string, words:string, waiting:int, hours:int} status: ok, warn or fail */
    public function of(FiscalDevice $d): array
    {
        $waiting = $d->receipts()->whereNull('sent_at')->count();
        $oldest = $waiting ? $d->receipts()->whereNull('sent_at')->min('sealed_at') : null;
        $hours = $oldest ? (int) now()->diffInHours($oldest, true) : 0;
        $wait = $waiting === 1 ? '1 receipt waits to be sent' : "{$waiting} receipts wait to be sent";
        [$status, $words] = match (true) {
            (bool) $d->stopped_because => ['fail', $d->stopped_because],
            (bool) $d->problem => ['fail', $d->problem],
            (bool) $d->certificate_until?->lt(now()->addDays(14)) => ['warn', "The certificate ends on {$d->certificate_until->toDateString()} and could not be renewed yet."],
            $hours >= 12 => ['warn', "{$wait}, the oldest for {$hours} hours."],
            default => ['ok', $waiting ? "{$wait}." : 'Everything has been sent.'],
        };

        return ['status' => $status, 'words' => $words, 'waiting' => $waiting, 'hours' => $hours];
    }

    /** One short line on the till; null for a branch without fiscal receipts. */
    public function onTill(int $branchId): ?array
    {
        $device = FiscalDevice::where('branch_id', $branchId)->first();
        if (! $device?->counts()) {
            return null;
        }
        $state = $this->of($device);
        $office = $this->country->fact('tax_office', 'Tax office', $device->country);

        return ['status' => $state['status'], 'title' => $state['words'],
            'words' => $office.': '.match (true) {
                $state['status'] === 'fail' => 'needs attention',
                $state['waiting'] > 0 => "{$state['waiting']} waiting",
                default => 'connected',
            }];
    }
}

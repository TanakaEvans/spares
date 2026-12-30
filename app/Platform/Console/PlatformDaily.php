<?php

namespace App\Platform\Console;

use App\Platform\Models\SupportVisit;
use App\Platform\Services\BillingService;
use App\Platform\Services\PracticeService;
use App\Platform\Services\ProvisionBusiness;
use App\Platform\Services\SupportService;
use Illuminate\Console\Command;

class PlatformDaily extends Command
{
    protected $signature = 'platform:daily';

    protected $description = 'Invoices, reminders, card payments and statuses of all businesses. Safe to run again';

    public function handle(BillingService $billing, ProvisionBusiness $platform, SupportService $support, PracticeService $practice): int
    {
        foreach (SupportVisit::where('status', 'allowed')->where('expires_at', '<', now())->get() as $visit) {
            $support->end($visit);
        }
        $done = $billing->daily();
        try { // after the money, and never in its way
            $removed = $practice->removeUnused();
        } catch (\Throwable $e) {
            $removed = 0;
            $done['faults'][] = 'Practice shops: '.$e->getMessage();
        }
        $this->info("{$done['invoiced']} invoices, {$done['reminded']} reminders, {$done['charged']} cards tried. {$removed} unused practice shops removed.");
        if ($done['faults'] !== []) {
            $platform->alert('Daily work needs attention', implode("\n", $done['faults']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

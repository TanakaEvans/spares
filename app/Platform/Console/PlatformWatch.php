<?php

namespace App\Platform\Console;

use App\Platform\Models\Business;
use App\Platform\Services\AgreedService;
use App\Platform\Services\ProvisionBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class PlatformWatch extends Command
{
    protected $signature = 'platform:watch {--report : mail the customers last month}';

    protected $description = 'Does every shop with agreed service answer? And the monthly report about it';

    public function handle(AgreedService $service, ProvisionBusiness $platform): int
    {
        if (! $this->option('report')) {
            $service->watch();

            return self::SUCCESS;
        }
        $month = CarbonImmutable::now()->subMonthNoOverflow();
        $failed = 0;
        foreach (Business::whereNotNull('service_percent')->where('status', 'active')->whereDate('service_since', '<=', $month->endOfMonth())->get() as $shop) {
            try {
                $pdf = $service->pdf($shop, $month)->output();
                Mail::raw("Hello {$shop->contact_name},\n\nHere is how {$shop->name} ran in {$month->format('F Y')}.", fn ($m) => $m->to($shop->contact_email)
                    ->subject("Service report {$month->format('F Y')}")->attachData($pdf, "service-{$month->format('Y-m')}.pdf", ['mime' => 'application/pdf']));
                $this->line($shop->name);
            } catch (\Throwable $e) {
                $failed++;
                $platform->alert("No service report for {$shop->name}", $e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

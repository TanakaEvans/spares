<?php

namespace App\Services\Safety;

use App\Models\Customer;
use App\Models\DocumentSend;
use App\Models\SignIn;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use App\Services\AuditLogService;
use App\Services\ForgetCustomer;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Takes away what the owner no longer wants to keep. Never invoices, books or stock movements (10.17). */
class ClearOld
{
    /** What can be cleared => how many years it is kept. */
    public const YEARS = ['audit' => 'keep.audit_years', 'sends' => 'keep.sends_years', 'customers' => 'keep.customers_years'];

    private const AT_ONCE = 5000;

    public function __construct(private readonly SettingsService $settings, private readonly AuditLogService $audit) {}

    /** How much would go with these numbers of years. @param array<string,int> $years @return array<string,int> */
    public function wouldGo(array $years): array
    {
        return collect(self::YEARS)->map(fn ($s, $what) => ($n = (int) ($years[$what] ?? 0)) > 0 ? $this->old($what, $n)->count() : 0)->all();
    }

    /** @return array<string,int> what went */
    public function work(): array
    {
        $gone = [];
        foreach (self::YEARS as $what => $setting) {
            $years = (int) $this->settings->get($setting);
            $gone[$what] = $years > 0 ? $this->{$what}($years) : 0;
        }
        SignIn::where('seen_at', '<', now()->subDays(90))->limit(self::AT_ONCE)->delete();

        return $gone;
    }

    private function old(string $what, int $years)
    {
        $day = today()->subYears($years);

        return match ($what) {
            'audit' => DB::table('audit_logs')->where('created_at', '<', $day)->whereNotIn('action', ['audit.cleared', 'customer.details_removed']),
            'sends' => DocumentSend::where('created_at', '<', $day),
            // Nothing bought, repaired, paid or written for so long, and nothing open.
            'customers' => Customer::where('is_walk_in', false)->whereNull('sister_company_id')->where('created_at', '<', $day)->where(fn (Builder $q) => $q->whereNotNull('phone')->orWhereNotNull('email')->orWhereNotNull('address'))
                ->whereDoesntHave('documents', fn ($q) => $q->where('created_at', '>=', $day))
                ->whereNotExists(fn ($q) => $q->from('job_cards')->whereColumn('customer_id', 'customers.id')->where('created_at', '>=', $day))
                ->whereNotExists(fn ($q) => $q->from('customer_receipts')->whereColumn('customer_id', 'customers.id')->where('created_at', '>=', $day))
                ->whereNotExists(fn ($q) => $q->from('customer_notes')->whereColumn('customer_id', 'customers.id')->where('created_at', '>=', $day)),
        };
    }

    private function audit(int $years): int
    {
        // Only from the oldest on, and only what is on the chain already.
        $until = (int) $this->old('audit', $years)->whereIn('id', DB::table('audit_links')->select('audit_log_id'))->max('id');
        $n = $until ? $this->old('audit', $years)->where('id', '<=', $until)->count() : 0;
        if ($n > 0) {
            DB::transaction(function () use ($years, $until, $n) {
                $this->audit->record('audit.cleared', null, null, ['until' => $until, 'lines' => $n], "Older than {$years} years");
                $this->old('audit', $years)->where('id', '<=', $until)->delete();
            });
        }

        return $n;
    }

    private function sends(int $years): int
    {
        $n = $this->old('sends', $years)->delete();
        $n && $this->audit->record('safety.cleared', null, null, ['what' => 'sends', 'lines' => $n], "Older than {$years} years");

        return $n;
    }

    private function customers(int $years): int
    {
        $owner = User::whereHas('roles', fn ($q) => $q->where('name', 'Superuser'))->orderBy('id')->value('id');
        $n = 0;
        foreach ($owner ? $this->old('customers', $years)->limit(500)->get() : [] as $customer) {
            try {
                app(ForgetCustomer::class)->forget($customer, $owner);
                $n++;
            } catch (RefusedException) {
                continue; // still owes, or something is open: that customer stays
            }
        }

        return $n;
    }
}

<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\DocumentSend;
use App\Models\JobCard;
use App\Models\JobCardCheck;
use App\Models\JobCardEstimate;
use App\Models\JobCardNote;
use App\Models\PortalUser;
use App\Models\WorkshopFollowUp;
use App\Platform\Exceptions\RefusedException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A person asks us to remove their details (POPIA). What we do not need goes.
 * Invoices stay as they are: the law wants them kept, with the buyer's name,
 * so a customer with invoices of the last five years keeps the name only.
 */
class ForgetCustomer
{
    private const KEEP_YEARS = 5;

    public function __construct(private readonly AuditLogService $audit) {}

    public function keepsName(Customer $customer): bool
    {
        return $customer->documents()->whereIn('document_type', ['invoice', 'credit_note'])->fromDay('document_date', today()->subYears(self::KEEP_YEARS))->exists();
    }

    public function forget(Customer $customer, int $by): void
    {
        if ($customer->is_walk_in) {
            throw new RefusedException('This is the walk-in customer. It holds nobody\'s details.');
        }
        if (abs($customer->arBalance()) > 0.005) {
            throw new RefusedException("{$customer->name} still owes money, or is owed money. Settle that first.");
        }
        if ($customer->laybysOpen()) {
            throw new RefusedException("{$customer->name} has a lay-by or a job that is not finished. Finish that first.");
        }
        DB::transaction(function () use ($customer, $by) {
            $name = $this->keepsName($customer) ? $customer->name : "Removed customer {$customer->id}";
            CustomerNote::where('customer_id', $customer->id)->delete();
            DocumentSend::where('customer_id', $customer->id)->delete(); // and the links stop
            PortalUser::where('customer_id', $customer->id)->delete(); // nobody logs in for them any more
            Alert::where('route', 'customers.show')->where('route_id', $customer->id)->delete();
            DB::table('customer_vehicles')->where('customer_id', $customer->id)->update(['is_active' => false]);
            $files = $this->forgetVisits($customer);
            // Earlier versions of these details in the change history go too.
            DB::table('audit_logs')->where('auditable_type', Customer::class)->where('auditable_id', $customer->id)->update(['before' => null, 'after' => null, 'label' => $name]);
            Customer::withoutEvents(fn () => $customer->forceFill(['name' => $name, 'trading_name' => null, 'email' => null, 'phone' => null, 'address' => null, 'city' => null, 'notes' => null, 'hold_reason' => null, 'is_active' => false, 'credit_limit' => 0])->save());
            $this->audit->record('customer.details_removed', $customer, note: 'Personal details removed at the person\'s request', userId: $by);
            DB::afterCommit(fn () => Storage::disk('local')->delete($files));
        });
    }

    /** Signatures, photos of the car and who signed or collected. @return list<string> files that can go */
    private function forgetVisits(Customer $customer): array
    {
        $jobs = JobCard::where('customer_id', $customer->id)->select('id');
        $files = [...JobCardNote::whereIn('job_card_id', $jobs)->whereNotNull('photo_path')->pluck('photo_path'), ...JobCardCheck::whereIn('job_card_id', $jobs)->whereNotNull('signature_path')->pluck('signature_path')];
        JobCard::where('customer_id', $customer->id)->whereNotNull('agreed_by')->update(['agreed_by' => 'Removed']);
        JobCardEstimate::whereIn('job_card_id', $jobs)->update(['decided_by_name' => null]);
        JobCardNote::whereIn('job_card_id', $jobs)->delete();
        WorkshopFollowUp::where('customer_id', $customer->id)->delete();
        JobCardCheck::whereIn('job_card_id', $jobs)->update(['signature_path' => null, 'signed_by' => null, 'collected_by' => null, 'remarks' => null]);

        return $files;
    }
}

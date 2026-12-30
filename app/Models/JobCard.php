<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class JobCard extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'job_number', 'customer_id', 'vehicle_id', 'branch_id', 'technician_id', 'status',
        'reported_fault', 'work_done', 'odometer_in', 'odometer_out', 'authorisation_required',
        'promised_at', 'sales_document_id', 'opened_by', 'started_at', 'completed_at', 'invoiced_at', 'notes',
        'comeback_of_id', 'comeback_answered', 'no_charge_reason', 'odometer_reason',
        'agreed_limit', 'agreed_by', 'bill_to_customer_id', 'order_number', 'drop_off_at', 'estimated_hours', 'arrived_at', 'reminded_at', 'late_told_at', 'bay_id',
    ];

    protected $casts = [
        'authorisation_required' => 'boolean',
        'comeback_answered' => 'boolean',
        'agreed_limit' => 'decimal:2',
        'promised_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'invoiced_at' => 'datetime',
        'estimated_hours' => 'decimal:2',
        'drop_off_at' => 'datetime',
        'arrived_at' => 'datetime',
        'reminded_at' => 'datetime',
        'late_told_at' => 'datetime',
    ];

    /** The status in a sentence of the job's history. */
    private const SAY = [
        'booked' => 'Booked', 'no_show' => 'The car did not come', 'open' => 'The car is here', 'allocated' => 'Ready to start', 'estimate_sent' => 'Waiting for the customer to say yes', 'approved' => 'The customer said yes',
        'in_progress' => 'Work started or went on', 'awaiting_parts' => 'Waiting for parts', 'awaiting_customer' => 'Waiting for the customer', 'on_hold' => 'Put on hold', 'quality_check' => 'Sent to quality control',
        'completed' => 'Work finished', 'invoiced' => 'Invoice made', 'closed' => 'Job closed', 'cancelled' => 'Job cancelled',
    ];

    /** Every step is written down by itself, whoever takes it. */
    protected static function booted(): void
    {
        static::created(fn (self $job) => JobCardEvent::note($job->id, 'status', $job->status === 'booked' ? 'Booked in the calendar' : 'Job opened'));
        static::updated(function (self $job) {
            if ($job->wasChanged('status')) {
                JobCardEvent::note($job->id, 'status', self::SAY[$job->status] ?? $job->status);
            }
            if ($job->wasChanged('technician_id')) {
                JobCardEvent::note($job->id, 'people', $job->technician_id ? 'Given to '.Technician::whereKey($job->technician_id)->value('name') : 'No technician any more');
            }
            if ($job->wasChanged('bay_id')) {
                JobCardEvent::note($job->id, 'people', $job->bay_id ? 'In bay '.WorkshopBay::whereKey($job->bay_id)->value('name') : 'Out of the bay');
            }
        });
    }

    /** Nothing more happens to these. */
    public const OVER = ['invoiced', 'closed', 'cancelled', 'no_show'];

    public const FLOW = [
        // Booked for a day; the car is not here. BookingService::here() makes it an ordinary job.
        'booked' => ['no_show', 'cancelled'],
        'no_show' => [],
        'open' => ['in_progress', 'allocated', 'cancelled'],
        'allocated' => ['in_progress', 'cancelled'],
        // These two are set by EstimateService: sent to the customer, and the customer said yes.
        'estimate_sent' => ['cancelled'],
        'approved' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'awaiting_parts', 'awaiting_customer', 'on_hold', 'quality_check', 'cancelled'],
        'awaiting_parts' => ['in_progress', 'cancelled'],
        'awaiting_customer' => ['in_progress', 'cancelled'],
        'on_hold' => ['in_progress', 'cancelled'],
        'quality_check' => ['completed', 'in_progress'],
        'completed' => ['invoiced', 'closed'], // closed without an invoice only when it is free of charge
        'invoiced' => ['closed'],
        'closed' => [],
        'cancelled' => [],
    ];

    /** When its parts must be here: a booked car needs them on the day it comes. */
    public function neededBy(): ?Carbon
    {
        return $this->status === 'booked' ? $this->drop_off_at : $this->promised_at;
    }

    /** The day the car was here, also when it was booked long before. */
    public function cameOn(): Carbon
    {
        return $this->arrived_at ?? $this->created_at;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(CustomerVehicle::class, 'vehicle_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /** Real work only: what waits on an estimate, or was refused, is not here. */
    public function labours(): HasMany
    {
        return $this->hasMany(JobCardLabour::class)->where('approved', true);
    }

    public function parts(): HasMany
    {
        return $this->hasMany(JobCardPart::class)->where('approved', true);
    }

    public function allLabours(): HasMany
    {
        return $this->hasMany(JobCardLabour::class);
    }

    public function allParts(): HasMany
    {
        return $this->hasMany(JobCardPart::class);
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(JobCardEstimate::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(JobCardDeposit::class);
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(TechnicianTimeLog::class);
    }

    public function check(): HasOne
    {
        return $this->hasOne(JobCardCheck::class);
    }

    public function photosAndNotes(): HasMany
    {
        return $this->hasMany(JobCardNote::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesDocument::class, 'sales_document_id');
    }

    public function bay(): BelongsTo
    {
        return $this->belongsTo(WorkshopBay::class, 'bay_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(JobInspection::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(JobFinding::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(JobCardEvent::class);
    }

    /** Who gets the invoice: a fleet or an insurance, or else the customer. */
    public function billTo(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'bill_to_customer_id');
    }

    /** The earlier job this one puts right. */
    public function comebackOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'comeback_of_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }

    /** @return list<string> */
    public function nextStatuses(): array
    {
        $next = self::FLOW[$this->status] ?? [];

        return $this->status === 'completed' ? [$this->no_charge_reason ? 'closed' : 'invoiced'] : $next;
    }

    // ── Costing (Module 4.6) ─────────────────────────────────────────────

    public function labourBilled(): float
    {
        return $this->no_charge_reason ? 0.0 : round((float) $this->labours->where('is_warranty', false)->sum('line_total'), 2);
    }

    public function partsBilled(): float
    {
        return $this->no_charge_reason ? 0.0 : round((float) $this->parts->where('is_warranty', false)
            ->whereNotIn('status', ['returned', 'not_needed', 'brought'])
            ->sum(fn (JobCardPart $p) => $p->charged()), 2);
    }

    /** What the mechanics really worked, when they use the clock; otherwise the hours on the job card. */
    public function labourCost(): float
    {
        $worked = $this->timeLogs->whereNotNull('clock_off');
        if ($worked->isNotEmpty()) {
            return round((float) $worked->sum(fn (TechnicianTimeLog $l) => $l->minutes / 60 * (float) $l->technician?->cost_rate) + (float) $this->labours->whereNotNull('outside_by')->sum('cost'), 2);
        }

        return round((float) $this->labours->sum('cost'), 2);
    }

    public function partsCost(): float
    {
        return round((float) $this->parts->where('status', 'issued')
            ->sum(fn (JobCardPart $p) => (float) $p->qty * (float) $p->unit_cost), 2);
    }

    public function totalCost(): float
    {
        return round($this->labourCost() + $this->partsCost(), 2);
    }

    public function totalBilled(): float
    {
        return round($this->labourBilled() + $this->partsBilled(), 2);
    }

    public function marginPct(): float
    {
        $billed = $this->totalBilled();

        return $billed > 0 ? round(($billed - $this->totalCost()) / $billed * 100, 1) : 0.0;
    }
}

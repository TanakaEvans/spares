<?php

namespace App\Services;

use App\Exceptions\WorkshopException;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\CustomerVehicle;
use App\Models\JobCard;
use App\Models\VehicleAdvisedWork;
use App\Models\WorkshopFollowUp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Customers to call again (docs/product/06-workshop-pro.md §6.11). A person always
 * sends the message. A car that is here or booked is on no list, and somebody who
 * was asked rests for a while.
 */
class FollowUpService
{
    /** A visit this soon after we asked counts as brought by the question. */
    public const COUNTS_FOR_DAYS = 60;

    private const SHOWN = 100;

    private const MESSAGES = ['service' => 'workshop.message_service', 'advised' => 'workshop.message_advised', 'how' => 'workshop.message_how', 'licence' => 'workshop.message_licence'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly BranchContext $branches,
        private readonly CurrencyService $currency,
        private readonly ReminderService $reminders,
    ) {}

    /** @return array<string, int> kind => how many wait */
    public function counts(): array
    {
        return collect(WorkshopFollowUp::KINDS)->map(fn ($_, string $kind) => $this->waiting($kind)->count())->all();
    }

    /** @return array{due:list<array>, asked:list<array>, total:int} */
    public function lists(string $kind): array
    {
        $due = $this->waiting($kind);
        $asked = $this->base($kind)->whereIn($this->carColumn($kind), $this->contacts($kind)->where('answer', 'asked')->select('vehicle_id'))
            ->when($kind !== 'how', fn ($q) => $q->whereNotIn('id', $this->contacts($kind)->where('answer', 'not_now')->select('vehicle_id')))
            ->when($kind === 'how', fn ($q) => $q->whereIn('id', $this->contacts('how')->select('job_card_id')));

        return ['due' => $this->rows($kind, (clone $due)), 'asked' => $this->rows($kind, $asked), 'total' => $due->count()];
    }

    /** Asked, not now, or how it was. The words also go to Calls and notes. */
    public function contact(string $kind, CustomerVehicle $car, ?JobCard $job, ?string $channel, string $answer, ?string $note, ?int $userId): void
    {
        if ($kind === 'how' && (! $job || $job->vehicle_id !== $car->id)) {
            throw new WorkshopException('Choose the job.', 'follow_up');
        }
        if ($kind !== 'how' && in_array($answer, ['happy', 'problem'], true)) {
            throw new WorkshopException('This answer does not belong to this list.', 'follow_up');
        }
        if ($answer === 'problem' && ! $note) {
            throw new WorkshopException('Write down what is wrong.', 'note');
        }
        DB::transaction(function () use ($kind, $car, $job, $channel, $answer, $note, $userId) {
            WorkshopFollowUp::create(['kind' => $kind, 'vehicle_id' => $car->id, 'customer_id' => $car->customer_id, 'job_card_id' => $job?->id, 'branch_id' => $job?->branch_id ?? $this->branches->current()->id,
                'channel' => $channel, 'answer' => $answer, 'note' => $note, 'user_id' => $userId]);
            if ($channel || $note || $kind === 'how') {
                CustomerNote::create(['customer_id' => $car->customer_id, 'user_id' => $userId, 'channel' => $channel ?? 'phone', 'body' => $note,
                    'subject' => mb_substr(WorkshopFollowUp::KINDS[$kind].": {$car->registration}".match ($answer) {
                        'happy' => ', happy', 'problem' => ', a problem', 'not_now' => ', not now', default => ''
                    }, 0, 150)]);
            }
            if ($answer === 'problem') {
                app(JobNoteService::class)->add($job, 'done', "The customer says: {$note}", null, true, null, $userId);
            }
        });
    }

    /**
     * What asking brought: cars asked about, cars that came after it, and what they paid.
     *
     * @return list<array{kind:string,asked:int,came:int,value:float}>
     */
    public function brought(string $from, string $to, int|array|null $branchId): array
    {
        $first = WorkshopFollowUp::whereNotNull('channel')->where('kind', '!=', 'how')->fromDay('created_at', $from)->untilDay('created_at', $to)
            ->when($branchId, fn ($q) => $q->whereIn('branch_id', (array) $branchId))->orderBy('created_at')->get(['kind', 'vehicle_id', 'created_at'])->unique('vehicle_id'); // a car counts once
        $visits = JobCard::whereIn('vehicle_id', $first->pluck('vehicle_id'))->whereNotIn('status', ['cancelled', 'no_show'])->where('created_at', '>=', $from)
            ->with('invoice:id,total_incl,deposits_total')->orderBy('created_at')->get(['id', 'vehicle_id', 'created_at', 'sales_document_id'])->groupBy('vehicle_id');

        return $first->groupBy('kind')->map(function (Collection $asked, string $kind) use ($visits) {
            $came = $asked->map(fn ($a) => $visits->get($a->vehicle_id, collect())->first(fn ($j) => $j->created_at->gte($a->created_at) && $j->created_at->lte($a->created_at->copy()->addDays(self::COUNTS_FOR_DAYS))))->filter();

            return ['kind' => WorkshopFollowUp::KINDS[$kind], 'asked' => $asked->count(), 'came' => $came->count(), 'value' => round((float) $came->sum(fn ($j) => $j->invoice ? $j->invoice->total_incl - $j->invoice->deposits_total : 0), 2)];
        })->values()->all();
    }

    /** At night: when does each car reach its next service, by date or by kilometres? */
    public function workOutDates(): void
    {
        $history = app(CarHistoryService::class);
        CustomerVehicle::where('is_active', true)->where(fn ($q) => $q->whereNotNull('next_service_date')->orWhereNotNull('next_service_km')->orWhereNotNull('service_due_on'))
            ->chunkById(200, fn (Collection $cars) => $cars->each(fn (CustomerVehicle $car) => $history->setDue($car)));
    }

    // ── The lists ────────────────────────────────────────────────────────

    private function waiting(string $kind): Builder
    {
        return $kind === 'how'
            ? $this->base('how')->whereNotIn('id', WorkshopFollowUp::where('kind', 'how')->whereNotNull('job_card_id')->select('job_card_id'))
            : $this->base($kind)->whereNotIn('id', $this->contacts($kind)->select('vehicle_id'));
    }

    /** Cars that were asked about not long ago. */
    private function contacts(string $kind): Builder
    {
        $query = WorkshopFollowUp::where('kind', $kind)->where('created_at', '>=', now()->subDays((int) $this->settings->get('workshop.ask_again_days')));

        // Somebody who told us how it was is done; only an unanswered question stays.
        return $kind === 'how' ? $query->whereNotIn('job_card_id', WorkshopFollowUp::where('kind', 'how')->where('answer', '!=', 'asked')->whereNotNull('job_card_id')->select('job_card_id')) : $query;
    }

    private function carColumn(string $kind): string
    {
        return $kind === 'how' ? 'vehicle_id' : 'id';
    }

    private function base(string $kind): Builder
    {
        $soon = today()->addDays((int) $this->settings->get('workshop.reminder_days_before'));
        $longAgo = today()->subMonths((int) $this->settings->get('workshop.follow_up_months'));
        $mayAsk = fn ($q) => $q->where('is_active', true)->where('is_walk_in', false)->where('no_follow_ups', false);

        if ($kind === 'how') {
            $days = (int) $this->settings->get('workshop.how_was_it_days');

            return JobCard::seen()->whereIn('status', ['invoiced', 'closed'])->whereNotNull('vehicle_id')->untilDay('completed_at', today()->subDays($days))->afterDay('completed_at', today()->subDays($days + (int) $this->settings->get('workshop.ask_again_days')))
                ->whereHas('customer', $mayAsk)->whereHas('vehicle', fn ($q) => $q->where('is_active', true)->whereDoesntHave('jobCards', fn ($j) => $j->whereNotIn('status', JobCard::OVER)))->orderBy('completed_at');
        }
        $branch = $this->branches->seen();
        $cars = CustomerVehicle::where('is_active', true)->whereHas('customer', $mayAsk)->whereDoesntHave('jobCards', fn ($q) => $q->whereNotIn('status', JobCard::OVER))
            ->when($branch, fn ($q) => $q->where(fn ($x) => $x->whereHas('jobCards', fn ($j) => $j->whereIn('branch_id', (array) $branch))
                ->orWhere(fn ($n) => $n->whereDoesntHave('jobCards')->where(fn ($b) => $b->whereNull('branch_id')->orWhereIn('branch_id', (array) $branch)))));

        return match ($kind) {
            'service' => $cars->whereRaw('COALESCE(service_due_on, next_service_date) IS NOT NULL')->whereRaw('COALESCE(service_due_on, next_service_date) <= ?', [$soon->toDateString().' 23:59:59'])
                ->whereRaw('COALESCE(service_due_on, next_service_date) >= ?', [$longAgo->toDateString()])->orderByRaw('COALESCE(service_due_on, next_service_date)'),
            'licence' => $cars->untilDay('licence_expiry', $soon)->fromDay('licence_expiry', $longAgo)->orderBy('licence_expiry'),
            'advised' => $cars->whereHas('advisedWork', fn ($q) => $q->where('status', 'open')->where('created_at', '>=', $longAgo))
                ->orderByDesc(VehicleAdvisedWork::selectRaw("MAX(CASE priority WHEN 'safety' THEN 3 WHEN 'soon' THEN 2 ELSE 1 END)")->whereColumn('vehicle_id', 'customer_vehicles.id')->where('status', 'open'))->orderBy('id'),
        };
    }

    /** @return list<array> */
    private function rows(string $kind, Builder $query): array
    {
        $found = $query->limit(self::SHOWN)->with($kind === 'how' ? ['customer', 'vehicle.make', 'vehicle.model'] : ['customer', 'make', 'model', 'nextServiceKit', 'advisedWork' => fn ($q) => $q->where('status', 'open')->oldest('id')])->get();
        $said = WorkshopFollowUp::where('kind', $kind)->whereIn('vehicle_id', $found->pluck($this->carColumn($kind)))->with('user:id,name')->latest('id')->get()->unique($kind === 'how' ? 'job_card_id' : 'vehicle_id')->keyBy($kind === 'how' ? 'job_card_id' : 'vehicle_id');

        return $found->map(function ($x) use ($kind, $said) {
            $car = $kind === 'how' ? $x->vehicle : $x;
            $date = match ($kind) {
                'how' => $x->completed_at, 'licence' => $x->licence_expiry, 'service' => $x->service_due_on ?? $x->next_service_date, default => null
            };
            $work = match ($kind) {
                'service' => $x->nextServiceKit?->name ?? 'The next service', 'advised' => $x->advisedWork->pluck('description')->join(', '),
                'how' => $x->reported_fault ?: 'the work we did', 'licence' => 'Roadworthy check',
            };
            $last = $said->get($x->id);

            return [
                'key' => "{$kind}-{$x->id}", 'vehicle_id' => $car->id, 'car' => $car->label(), 'customer_id' => $x->customer_id, 'customer' => $x->customer->name, 'phone' => $x->customer->phone,
                'date' => $date?->toDateString(), 'late' => $kind !== 'how' && $date?->lt(today()), 'work' => mb_substr($work, 0, 250), 'km' => $kind === 'service' ? $x->next_service_km : null,
                'job_id' => $kind === 'how' ? $x->id : null, 'job_number' => $kind === 'how' ? $x->job_number : null,
                'advised' => $kind === 'advised' ? $x->advisedWork->map->forPage()->all() : [],
                'whatsapp' => $this->reminders->whatsapp($x->customer->phone, $this->words($kind, $x->customer, $car, $work, $date, $kind === 'advised' ? (float) $x->advisedWork->sum('amount_incl') : 0.0)),
                'asked' => $last ? ['on' => $last->created_at->toDateString(), 'by' => $last->user?->name, 'channel' => $last->channel] : null,
            ];
        })->all();
    }

    private function words(string $kind, Customer $customer, CustomerVehicle $car, string $work, ?Carbon $date, float $amount): string
    {
        $identity = app(DocumentIdentityService::class)->for($this->branches->current());

        return trim(strtr((string) $this->settings->get(self::MESSAGES[$kind], $this->branches->current()), [
            '{customer}' => $customer->name, '{car}' => $car->label(), '{work}' => $work, '{date}' => $date?->format('j F') ?? '', '{amount}' => $amount > 0 ? $this->currency->say($amount) : '',
            '{business}' => ($identity['trading_name'] ?? null) ?: ($identity['name'] ?? ''),
        ]));
    }
}

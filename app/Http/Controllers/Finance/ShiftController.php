<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\ShiftException;
use App\Http\Controllers\Controller;
use App\Models\GlJournal;
use App\Models\TillShift;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\CashPlaces;
use App\Services\CurrencyService;
use App\Services\SettingsService;
use App\Services\TillShiftService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** Who has which drawer (docs/modules/07-finance-accounts/7.13-cashier-shifts.md). */
class ShiftController extends Controller
{
    private const ALL = 'finance.shifts.correct';

    public function __construct(private readonly TillShiftService $shifts, private readonly SettingsService $settings, private readonly CashPlaces $cash) {}

    public function index(Request $request, BranchContext $branches): Response
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'user_id' => ['nullable', 'integer']]);
        $me = $request->user();
        $all = $me->mayUse(self::ALL);
        $branch = $branches->current();
        $from = $request->date('from') ?? today()->subDays(30);
        $to = $request->date('to') ?? today();

        $open = TillShift::where('branch_id', $branch->id)->whereNull('closed_at')->when(! $all, fn ($q) => $q->where('user_id', $me->id))->with('user:id,name', 'counts', 'drops')->orderBy('opened_at')->get();
        $done = TillShift::seen()->whereNotNull('closed_at')->when(! $all, fn ($q) => $q->where('user_id', $me->id))
            ->where('opened_at', '>=', $from->startOfDay())->where('opened_at', '<=', $to->copy()->endOfDay());
        $people = $all ? $this->people((clone $done)->with('user:id,name', 'counts')->get()) : [];
        $page = $done->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))->with('user:id,name', 'branch:id,name', 'counts', 'drops')->latest('opened_at')->latest('id')->pages(25)->withQueryString();

        return Inertia::render('Finance/Shifts', [
            'branch' => $branch->only('id', 'name'),
            'used' => $this->shifts->used($branch->id),
            'mine' => ($m = $open->firstWhere('user_id', $me->id)) ? $this->row($m, $this->sees($m, $me)) : null,
            'open' => $all ? $open->where('user_id', '!=', $me->id)->map(fn ($s) => $this->row($s, true))->values() : [],
            'done' => $page->through(fn ($s) => $this->row($s, true)),
            'people' => $people,
            'tills' => $this->shifts->toCount(),
            'lastLeft' => $this->shifts->lastLeft($branch->id),
            'stays' => (float) $this->settings->get('money.till_float', $branch->id),
            'all' => $all,
            'safe' => $all && $me->mayUse('finance.takings.index') ? round($this->cash->inTill($branch->id) - $this->shifts->inDrawers($branch->id), 2) : null,
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'user_id' => $request->integer('user_id') ?: null],
        ]);
    }

    public function show(Request $request, TillShift $shift): Response
    {
        $me = $request->user();
        abort_unless($shift->user_id === $me->id || $me->mayUse(self::ALL), 403);
        $sees = $this->sees($shift, $me);
        $tills = $this->shifts->tills()->pluck('id')->all();

        return Inertia::render('Finance/Shift', [
            'shift' => $this->row($shift->load('user:id,name', 'branch:id,name', 'closedBy:id,name', 'counts', 'drops.account'), $sees),
            'tills' => $this->shifts->toCount(),
            'drops' => $shift->drops->map(fn ($d) => ['id' => $d->id, 'at' => $d->created_at->toIso8601String(), 'till' => $d->gl_account_id, 'amount' => (float) $d->amount, 'note' => $d->note])->all(),
            'entries' => ! $sees ? null : $shift->journals()->with(['lines' => fn ($q) => $q->whereIn('account_id', $tills)])->orderBy('id')->get()->flatMap(fn (GlJournal $j) => $j->lines->map(fn ($l) => [
                'id' => $l->id, 'journal' => $j->id, 'at' => $j->posted_at?->toIso8601String(), 'what' => $j->description, 'till' => $l->account_id,
                'amount' => $l->amount_fc !== null ? (float) $l->amount_fc : round((float) $l->debit - (float) $l->credit, 2),
                'late' => $shift->closed_at && $j->posted_at?->gt($shift->closed_at)]))->values()->all(),
            'corrections' => $sees && $shift->closed_at,
        ]);
    }

    public function open(Request $request, BranchContext $branches): RedirectResponse
    {
        $data = $this->counted($request);

        return $this->do(fn () => $this->shifts->start($request->user(), $branches->current()->id, $data['counted']), 'Your shift has started.');
    }

    public function drop(Request $request, TillShift $shift): RedirectResponse
    {
        $this->mine($request, $shift);
        $data = $request->validate(['account_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'note' => ['nullable', 'string', 'max:200']], ['amount.*' => 'Enter how much money it is.']);
        $till = $this->shifts->tills()->firstWhere('id', $data['account_id']);
        abort_unless($till !== null, 404);

        return $this->do(fn () => $this->shifts->drop($shift, $till, (float) $data['amount'], $request->user(), $data['note'] ?? null), 'Saved. The money is now in the safe.');
    }

    public function close(Request $request, TillShift $shift): RedirectResponse
    {
        $this->mine($request, $shift);
        $data = $this->counted($request) + $request->validate(['left' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'note' => ['nullable', 'string', 'max:200']]);

        return $this->do(fn () => $this->shifts->end($shift, $data['counted'], isset($data['left']) ? (float) $data['left'] : null, $request->user(), $data['note'] ?? null),
            fn (TillShift $s) => $this->result($s), fn (TillShift $s) => redirect()->route('finance.shifts.show', $s));
    }

    public function correct(Request $request, TillShift $shift): RedirectResponse
    {
        $data = $this->counted($request) + $request->validate(['why' => ['required', 'string', 'max:200']], ['why.required' => 'Write down why.']);

        return $this->do(fn () => $this->shifts->correct($shift, $data['counted'], $request->user(), $data['why']), fn (TillShift $s) => $this->result($s));
    }

    /** @return array{counted: array<int, mixed>} every kind of money must be filled in: an empty box is not the same as nothing */
    private function counted(Request $request): array
    {
        $ids = $this->shifts->tills()->pluck('id');

        return $request->validate(['counted' => ['required', 'array']] + $ids->mapWithKeys(fn ($id) => ["counted.{$id}" => ['required', 'numeric', 'min:0', 'max:9999999999']])->all(),
            ['counted.*.required' => 'Enter how much you counted. Nothing in the drawer? Enter 0.']);
    }

    private function mine(Request $request, TillShift $shift): void
    {
        abort_unless($shift->user_id === $request->user()->id || $request->user()->mayUse(self::ALL), 403);
    }

    /** The cashier counts first and sees afterwards what it should have been. */
    private function sees(TillShift $shift, User $me): bool
    {
        return $shift->closed_at !== null || ($shift->user_id !== $me->id && $me->mayUse(self::ALL)) || $this->settings->get('money.shift_show_expected', $shift->branch_id);
    }

    private function row(TillShift $s, bool $sees): array
    {
        $now = $sees && ! $s->closed_at ? $this->shifts->expected($s) : [];

        return ['id' => $s->id, 'user_id' => $s->user_id, 'user' => $s->user?->name, 'branch' => $s->relationLoaded('branch') ? $s->branch->name : null, 'opened' => $s->opened_at->toIso8601String(), 'closed' => $s->closed_at?->toIso8601String(),
            'closed_by' => $s->relationLoaded('closedBy') && $s->closed_by !== $s->user_id ? $s->closedBy?->name : null, 'left' => $s->left_in_drawer === null ? null : (float) $s->left_in_drawer, 'note' => $s->note,
            'old' => ! $s->closed_at && ! $s->opened_at->isToday(),
            'counts' => $s->counts->map(fn ($c) => ['till' => $c->gl_account_id, 'opened' => (float) $c->opened, 'safe' => round((float) $s->drops->where('gl_account_id', $c->gl_account_id)->sum('amount'), 2),
                'expected' => $s->closed_at ? (float) $c->expected : ($now[$c->gl_account_id] ?? null), 'counted' => $c->counted === null ? null : (float) $c->counted, 'over' => $s->closed_at ? (float) $c->over : null])->values()->all()];
    }

    /** Short and too much per person, our own money only. @param Collection<int, TillShift> $shifts */
    private function people(Collection $shifts): array
    {
        $own = $this->cash->till()->id;

        return $shifts->groupBy('user_id')->map(function ($of) use ($own) {
            $over = $of->map(fn ($s) => (float) $s->counts->firstWhere('gl_account_id', $own)?->over);

            return ['id' => $of[0]->user_id, 'name' => $of[0]->user?->name, 'shifts' => $of->count(), 'wrong' => $over->filter(fn ($v) => $v != 0.0)->count(),
                'short' => round(-$over->filter(fn ($v) => $v < 0)->sum(), 2), 'over' => round($over->filter(fn ($v) => $v > 0)->sum(), 2), 'net' => round($over->sum(), 2)];
        })->sortBy('net')->values()->all();
    }

    private function result(TillShift $shift): string
    {
        $words = [];
        foreach ($shift->counts()->with('account')->get() as $c) {
            if ((float) $c->over != 0.0) {
                $symbol = $c->account->currency ? collect($this->shifts->toCount())->firstWhere('id', $c->gl_account_id)['symbol'] : null;
                $words[] = app(CurrencyService::class)->say(abs((float) $c->over), $symbol).((float) $c->over > 0 ? ' too much' : ' short');
            }
        }

        return $words === [] ? 'The drawer is exactly right.' : 'The drawer is '.implode(' and ', $words).'.';
    }

    private function do(Closure $work, string|Closure $say, ?Closure $to = null): RedirectResponse
    {
        try {
            $done = $work();
        } catch (ShiftException $e) {
            return back()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return ($to ? $to($done) : back())->with('success', $say instanceof Closure ? $say($done) : $say);
    }
}

<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\BooksRefusedException;
use App\Http\Controllers\Controller;
use App\Models\GlPeriod;
use App\Models\GlYear;
use App\Models\Till;
use App\Models\User;
use App\Services\Companies;
use App\Services\YearEnd;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PeriodController extends Controller
{
    public function __construct(private readonly YearEnd $years) {}

    public function index(): Response
    {
        $years = GlYear::ofCompany(app(Companies::class)->onScreen()?->id)->with(['periods' => fn ($q) => $q->orderBy('period_number')])
            ->orderByDesc('start_date')->get()
            ->map(fn (GlYear $y) => [
                'id' => $y->id,
                'name' => $y->name,
                'status' => $y->status,
                'result' => $y->result === null ? null : (float) $y->result,
                'closed' => $y->closed_at ? ['at' => $y->closed_at->toDateString(), 'by' => $y->closed_by ? User::whereKey($y->closed_by)->value('name') : null] : null,
                'may_close' => $y->status === 'open' && $y->end_date->isPast(),
                'periods' => $y->periods->map(fn (GlPeriod $p) => [
                    'id' => $p->id,
                    'period_number' => $p->period_number,
                    'name' => $p->name,
                    'start_date' => $p->start_date->toDateString(),
                    'end_date' => $p->end_date->toDateString(),
                    'status' => $p->status,
                    'open_work' => $p->status === 'open' && $p->start_date->lte(today()) && $p->end_date->gte(today()->subMonthsNoOverflow(3)) ? $this->years->stillOpen($p) : [],
                ]),
            ]);

        return Inertia::render('Finance/Periods/Index', ['years' => $years, 'companyName' => app(Companies::class)->many() ? app(Companies::class)->onScreen()?->name : null]);
    }

    /** The whole year for good. */
    public function closeYear(Request $request, GlYear $year): RedirectResponse
    {
        abort_unless(GlYear::ofCompany(app(Companies::class)->onScreen()?->id)->whereKey($year->id)->exists(), 404);
        try {
            $year = $this->years->close($year, $request->user());
        } catch (BooksRefusedException $e) {
            return back()->withErrors(['action' => $e->userMessage()]);
        }

        return back()->with('success', "{$year->name} is closed for good. Income and costs of the next year start at nothing.");
    }

    public function transition(Request $request, GlPeriod $period): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'in:close,reopen,lock']])['action'];

        $allowed = match ($action) {
            'close' => $period->status === 'open',
            'reopen' => $period->status === 'closed',
            'lock' => in_array($period->status, ['open', 'closed'], true),
        };

        if (! $allowed) {
            return back()->withErrors(['action' => "Cannot {$action} a period that is {$period->status}."]);
        }

        if ($action !== 'reopen' && $tills = Till::where('is_active', true)->when(app(Companies::class)->many(), fn ($q) => $q->whereIn('branch_id', app(Companies::class)->branches($period->year->company_id ?? app(Companies::class)->first()->id)))->where(fn ($q) => $q->where('waiting', '>', 0)->orWhere('last_seen_at', '<', $period->end_date->copy()->addDay()))->get()->filter(fn (Till $t) => $t->waiting > 0 || $period->end_date->isPast())->pluck('name')->join(', ')) {
            return back()->withErrors(['action' => "{$tills} may still have sales of {$period->name}. Switch that PC on with internet first, or stop the till under Sell, Selling without internet."]);
        }

        $period->update([
            'status' => match ($action) {
                'close' => 'closed', 'reopen' => 'open', 'lock' => 'locked'
            },
            'closed_by' => in_array($action, ['close', 'lock'], true) ? $request->user()->id : null,
            'closed_at' => in_array($action, ['close', 'lock'], true) ? now() : null,
        ]);

        return back()->with('success', "Period {$period->name} ".match ($action) {
            'close' => 'closed.', 'reopen' => 'reopened.', 'lock' => 'locked — no further postings.',
        });
    }
}

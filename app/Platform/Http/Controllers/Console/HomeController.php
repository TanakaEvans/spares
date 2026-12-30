<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Platform\Models\Business;
use App\Platform\Models\HelpRequest;
use App\Platform\Models\PlatformApproval;
use App\Platform\Models\PlatformBankLine;
use App\Platform\Models\PlatformInvoice;
use App\Platform\Models\Release;
use App\Platform\Models\Subscription;
use App\Platform\Models\UsageSnapshot;
use App\Platform\Services\PlatformRules;
use App\Platform\Services\SubscriptionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Today and Health. */
class HomeController extends Controller
{
    public function today(SubscriptionService $subscriptions, PlatformRules $rules): Response
    {
        $subs = Subscription::with('planVersion.plan', 'items.addon')->get();
        $paying = $subs->filter(fn ($s) => $s->period_starts_on && $s->status !== 'closed');
        $monthly = round($paying->sum(function ($s) use ($subscriptions) {
            $price = $subscriptions->price($s);

            return ($price - $subscriptions->discount($s, $price)) / ($s->period === 'year' ? 12 : 1);
        }), 2);
        $quiet = UsageSnapshot::whereIn('id', UsageSnapshot::selectRaw('max(id)')->groupBy('business_id'))
            ->where(fn ($q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<', now()->subDays($rules->int('quiet_days'))))->pluck('business_id');
        $open = $subs->where('status', '!=', 'closed')->pluck('business_id');

        return Inertia::render('Today', [
            'monthly' => $monthly,
            'tiles' => [
                ['label' => 'Paying shops', 'value' => $paying->count(), 'show' => 'active'],
                ['label' => 'On trial', 'value' => $subs->where('status', 'trial')->count(), 'show' => 'trial'],
                ['label' => 'Trials ending within 7 days', 'value' => $subs->filter(fn ($s) => $s->status === 'trial' && $s->trial_ends_on->lte(today()->addDays(7)))->count(), 'show' => 'trial'],
                ['label' => 'Behind with payment', 'value' => $subs->whereIn('status', ['late', 'limited', 'paused'])->count(), 'show' => 'behind', 'bad' => true],
                ['label' => 'Gone quiet', 'value' => $quiet->intersect($open)->count(), 'show' => 'quiet', 'bad' => true],
                ['label' => 'Red System check', 'value' => Business::whereNull('practice_of')->where('last_health', 'fail')->count(), 'show' => 'red', 'bad' => true],
            ],
            'new' => $subs->where('created_at', '>=', now()->startOfMonth())->count(), 'lost' => $subs->filter(fn ($s) => $s->closed_on?->gte(now()->startOfMonth()))->count(),
            'help' => HelpRequest::where('status', 'open')->count(), 'bank' => PlatformBankLine::where('status', 'new')->count(), 'approvals' => PlatformApproval::where('status', 'waiting')->count(),
            'owing' => round((float) PlatformInvoice::where('kind', 'invoice')->where('status', 'open')->beforeDay('due_on', today())->selectRaw('sum(total - paid) as t')->value('t'), 2),
            'to_erase' => $subs->filter(fn ($s) => $s->closed_on?->addDays($rules->int('keep_data_days', $s))->lt(today()))->count(),
        ]);
    }

    /** Every shop that gives fiscal receipts, worst first. The shops tell it themselves (fiscal:work); nothing is opened here. */
    public function fiscal(PlatformRules $rules): Response
    {
        $order = ['fail' => 0, 'warn' => 1, 'ok' => 2];

        return Inertia::render('Fiscal', [
            'shops' => Business::where('data->fiscal', true)->whereNotIn('status', ['closed', 'deleted'])->get()->map(function (Business $b) use ($rules) {
                $told = $b->fiscal_state ?? [];

                return ['id' => $b->id, 'name' => $b->name, 'branches' => $told['branches'] ?? [], 'status' => collect($told['branches'] ?? [])->pluck('status')->sortBy(fn ($s) => $order[$s] ?? 2)->first(),
                    'at' => isset($told['at']) ? Carbon::parse($told['at'])->diffForHumans() : null, 'late' => ! isset($told['at']) || Carbon::parse($told['at'])->lt(now()->subHours(2)),
                    'live' => $rules->forShop($b->id, 'fiscal_live') === '1'];
            })->sortBy(fn ($s) => [$s['late'] ? 0 : 1, $order[$s['status']] ?? 0, $s['name']])->values(),
        ]);
    }

    public function health(): Response
    {
        $failed = DB::connection('central')->table('failed_jobs')->count();
        $order = ['fail' => 0, null => 1, 'warn' => 2, 'ok' => 3];

        return Inertia::render('Health', [
            'release' => config('tenancy.release'), 'failed_jobs' => $failed, 'waiting_jobs' => DB::connection('central')->table('jobs')->count(),
            'businesses' => Business::where('status', 'active')->get()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'release' => $b->release, 'health' => $b->last_health,
                'backup' => $b->last_backup_at?->diffForHumans(), 'backup_late' => ! $b->last_backup_at || $b->last_backup_at->lt(now()->subHours(30))])
                ->sortBy(fn ($b) => [$b['backup_late'] ? 0 : 1, $order[$b['health']] ?? 1, $b['name']])->values(),
            'updates' => Release::latest('id')->limit(30)->get(['id', 'version', 'business_id', 'result', 'message', 'created_at']),
        ]);
    }
}

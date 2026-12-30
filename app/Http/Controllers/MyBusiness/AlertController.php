<?php

namespace App\Http\Controllers\MyBusiness;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Services\ExceptionAlerts;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Unusual things that happened, and what the owner wants to hear about. */
class AlertController extends Controller
{
    private const RULES = [
        'margin' => ['alerts.margin_pct'], 'refund' => ['alerts.refund_above'], 'correction' => ['alerts.correction_above'], 'price' => ['alerts.price_change_pct'],
        'short' => ['alerts.till_short_above'], 'credit' => [], 'login' => ['alerts.open_from', 'alerts.open_until'],
    ];

    public function __construct(private readonly ExceptionAlerts $alerts, private readonly SettingsService $settings) {}

    public function index(Request $request): Response
    {
        $kind = $request->input('kind');
        $all = $request->input('show') === 'all';
        $waiting = $this->mine($request)->whereNull('seen_at');

        return Inertia::render('MyBusiness/Alerts', [
            'alerts' => $this->mine($request)->when(! $all, fn ($q) => $q->whereNull('seen_at'))->when(isset(ExceptionAlerts::KINDS[$kind]), fn ($q) => $q->where('kind', $kind))
                ->with('user:id,name', 'seenBy:id,name', 'branch:id,name')->latest('updated_at')->latest('id')->pages(30)->withQueryString()
                ->through(fn (Alert $a) => $a->only('id', 'message', 'times') + ['kind' => ExceptionAlerts::KINDS[$a->kind] ?? $a->kind, 'at' => $a->updated_at->toIso8601String(), 'branch' => $a->branch?->name, 'by' => $a->user?->name,
                    'url' => $a->route && $request->user()->mayUse($a->route) ? $a->url() : null, 'seen' => $a->seen_at ? ['at' => $a->seen_at->toIso8601String(), 'by' => $a->seenBy?->name] : null]),
            'counts' => $waiting->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind'),
            'kinds' => ExceptionAlerts::KINDS, 'filters' => ['kind' => $kind, 'show' => $all ? 'all' : null],
            'rules' => $request->user()->mayUse('my-business.alerts.rules') ? ['email' => (bool) $this->settings->get('alerts.email'), 'kinds' => collect(self::RULES)->map(fn ($keys, $k) => ['on' => $this->alerts->on($k), 'values' => array_map(fn ($key) => $this->settings->get($key), $keys)])] : null,
        ]);
    }

    public function seen(Request $request, Alert $alert): RedirectResponse
    {
        abort_unless($this->mine($request)->whereKey($alert->id)->exists(), 404);
        $this->alerts->seen($alert, $request->user());

        return back();
    }

    public function seenAll(Request $request): RedirectResponse
    {
        $data = $request->validate(['until' => ['required', 'integer']]); // not what came in while they were reading
        $n = $this->mine($request)->whereNull('seen_at')->where('id', '<=', $data['until'])->update(['seen_at' => now(), 'seen_by' => $request->user()->id]);

        return back()->with('success', $n === 1 ? '1 alert is seen.' : "{$n} alerts are seen.");
    }

    public function rules(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'boolean'], 'kinds' => ['required', 'array:'.implode(',', array_keys(self::RULES))], 'kinds.*.on' => ['required', 'boolean'], 'kinds.*.values' => ['present', 'array']]);
        $save = ['alerts.email' => $data['email'], 'alerts.off' => collect($data['kinds'])->reject(fn ($k) => $k['on'])->keys()->join(',')];
        foreach (self::RULES as $kind => $keys) {
            foreach ($keys as $i => $key) {
                $save[$key] = $data['kinds'][$kind]['values'][$i] ?? '';
            }
        }
        $this->settings->save($save, null, $request->user()->id, array_keys($save));

        return back()->with('success', 'Saved. You will hear about these from now on.');
    }

    /** @return Builder<Alert> */
    private function mine(Request $request): Builder
    {
        return Alert::query()->seen()->when(! $request->user()->mayUse('see.cost'), fn ($q) => $q->whereNotIn('kind', ExceptionAlerts::ABOUT_COST));
    }
}

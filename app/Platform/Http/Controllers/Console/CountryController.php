<?php

namespace App\Platform\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Platform\Models\Announcement;
use App\Platform\Models\CountryValue;
use App\Platform\Services\PlatformAudit;
use App\Services\CountryService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The law of a country, from a date: one of us writes it, another checks it, every shop there follows. */
class CountryController extends Controller
{
    /** Shops hear of a change this many days before it starts, and see the note as long after. */
    private const TELL_DAYS = 7;

    public function __construct(private readonly CountryService $countries, private readonly PlatformAudit $audit) {}

    public function index(): Response
    {
        $label = fn (string $key) => config('settings_registry')[$key]['label'] ?? $key;
        $me = Auth::guard('platform')->id();

        return Inertia::render('Countries', [
            'countries' => collect(config('countries.packs'))->map(fn (array $pack, string $code) => [
                'code' => $code, 'name' => $pack['name'],
                'facts' => ['Time zone' => $pack['timezone'], 'Books are kept in' => $pack['currency'], 'Currencies' => implode(', ', $pack['currencies']), 'Tax office' => $pack['tax_office'], 'Privacy law' => $pack['privacy_law']],
                'values' => collect($this->keys($code))->map(function (string $key) use ($code, $label) {
                    $now = $this->countries->value($key, null, $code);

                    return ['key' => $key, 'label' => $label($key), 'locked' => in_array($key, config('countries.locked'), true), 'now' => $now,
                        'changes' => array_map(fn (array $c) => ['from' => $c['from'], 'value' => $c['value'], 'source' => $c['source'], 'future' => $c['from'] > today()->toDateString()], $this->countries->changes($key, $code))];
                })->values(),
            ])->values(),
            'waiting' => CountryValue::with('asker:id,name')->where('status', 'waiting')->orWhere(fn ($q) => $q->where('status', 'agreed')->afterDay('starts_on', today()))->latest('id')->get()
                ->map(fn (CountryValue $v) => $v->only('id', 'country', 'value', 'source', 'reason', 'status') + ['label' => $label($v->key), 'starts_on' => $v->starts_on->toDateString(), 'by' => $v->asker->name, 'mine' => $v->asked_by === $me]),
        ]);
    }

    public function propose(Request $request): RedirectResponse
    {
        $code = (string) $request->input('country');
        $data = $request->validate([
            'country' => ['required', Rule::in(array_keys(config('countries.packs')))],
            'key' => ['required', Rule::in(isset(config('countries.packs')[$code]) ? $this->keys($code) : [])],
            'starts_on' => ['required', 'date', 'after:today'],
            'source' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
            'value' => ['required', ...(config('settings_registry')[$request->input('key')]['rules'] ?? ['string'])],
        ], ['starts_on.after' => 'Choose tomorrow or later: what was sold until today keeps its rate.']);
        $data['value'] = app(SettingsService::class)->serialize($data['value'], config('settings_registry')[$data['key']]['type']);

        $change = CountryValue::create($data + ['asked_by' => Auth::guard('platform')->id()]);
        $this->audit->record('country.asked', null, $data['reason'], after: $change->only('country', 'key', 'value') + ['starts_on' => $data['starts_on']]);

        return back()->with('success', 'Written down. It counts only after a second person has checked it.');
    }

    public function decide(Request $request, CountryValue $change): RedirectResponse
    {
        $agree = $request->validate(['agree' => ['required', 'boolean']])['agree'];
        $me = Auth::guard('platform')->id();
        if ($agree && $change->starts_on->lte(today())) {
            return back()->with('error', 'Its first day has passed. Write it again with a later day.');
        }
        // In one step, so two clicks cannot do it twice; never agreed by the person who asked.
        $taken = CountryValue::whereKey($change->id)->where('status', 'waiting')->when($agree, fn ($q) => $q->where('asked_by', '!=', $me))
            ->update(['status' => $agree ? 'agreed' : 'refused', 'decided_by' => $me]);
        if ($taken === 0) {
            return back()->with('error', 'Somebody other than the person who asked must agree.');
        }
        if ($agree) {
            $this->tell($change);
        }
        $this->audit->record($agree ? 'country.agreed' : 'country.refused', null, $change->reason, after: $change->only('country', 'key', 'value'));
        $this->countries->forget();

        return back()->with('success', $agree ? "It starts by itself on {$change->starts_on->format('j F Y')}. The shops hear of it a week before." : 'Refused.');
    }

    /** Agreed, but not started: stop it. */
    public function takeBack(Request $request, CountryValue $change): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $done = DB::connection($change->getConnectionName())->transaction(function () use ($change) {
            $done = CountryValue::whereKey($change->id)->where('status', 'agreed')->afterDay('starts_on', today())->update(['status' => 'taken_back']);
            Announcement::where('audience', 'country')->where('audience_value', $change->country)->where('title', $this->title($change))->delete();

            return $done;
        });
        if ($done === 0) {
            return back()->with('error', 'It has started. Write a new change instead.');
        }
        $this->audit->record('country.taken_back', null, $reason, before: $change->only('country', 'key', 'value'));
        $this->countries->forget();

        return back()->with('success', 'Taken back. Nothing changes on that day.');
    }

    /** @return list<string> */
    private function keys(string $code): array
    {
        return array_values(array_unique([...config('countries.locked'), ...array_keys(config('countries.packs')[$code]['dated'])]));
    }

    private function title(CountryValue $change): string
    {
        $label = config('settings_registry')[$change->key]['label'] ?? $change->key;

        return "{$label}: {$change->value} from {$change->starts_on->format('j F Y')}";
    }

    private function tell(CountryValue $change): void
    {
        Announcement::create([
            'title' => $this->title($change), 'audience' => 'country', 'audience_value' => $change->country,
            'body' => "Source: {$change->source}. The system changes by itself on that day. You do not have to do anything. Look at your prices if you want to keep them the same with VAT.",
            'starts_at' => max(now(), $change->starts_on->copy()->subDays(self::TELL_DAYS)), 'ends_at' => $change->starts_on->copy()->addDays(self::TELL_DAYS),
        ]);
    }
}

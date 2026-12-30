<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PaymentRefusedException;
use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\GlJournal;
use App\Models\PayWay;
use App\Services\AuditLogService;
use App\Services\CurrencyService;
use App\Services\ForeignMoneyService;
use App\Services\PayWayService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CurrencyController extends Controller
{
    use ListQuery;

    public function __construct(private readonly CurrencyService $currency) {}

    public function index(Request $request): Response
    {
        $canSwitch = $this->safeToSwitchBase();

        $currencies = Currency::orderByDesc('is_base')->orderBy('code')->get()
            ->map(function (Currency $c) {
                $latest = $c->exchangeRates()->orderByDesc('rate_date')->first();

                return [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'symbol' => $c->symbol,
                    'decimal_places' => $c->decimal_places,
                    'is_base' => $c->is_base,
                    'is_active' => $c->is_active,
                    'latest_rate' => $latest ? [
                        'date' => $latest->rate_date->toDateString(),
                        'buy' => (float) $latest->buy_rate,
                        'sell' => (float) $latest->sell_rate,
                        'is_today' => $latest->rate_date->isToday(),
                    ] : null,
                ];
            });

        return Inertia::render('Admin/Currencies/Index', [
            'currencies' => $currencies,
            'ways' => app(PayWayService::class)->list(),
            'canSwitchBase' => $canSwitch,
            'defaultPaymentMethod' => (string) app(SettingsService::class)->get('sales.default_payment_method'),
            'filters' => $this->listFilters($request),
            'rateHistory' => $this->listApply(ExchangeRate::with('currency:id,code'), $request, [
                    'searchable' => ['currency.code'],
                    'sortable' => ['rate_date' => 'rate_date', 'buy_rate' => 'buy_rate', 'sell_rate' => 'sell_rate'],
                    'defaultSort' => ['rate_date' => 'desc'],
                ])
                ->pages(20)->withQueryString()
                ->through(fn (ExchangeRate $r) => [
                    'id' => $r->id,
                    'currency' => $r->currency->code,
                    'date' => $r->rate_date->toDateString(),
                    'buy' => (float) $r->buy_rate,
                    'sell' => (float) $r->sell_rate,
                    'source' => $r->source,
                ]),
        ]);
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency_id' => ['required', 'exists:currencies,id'],
            'buy_rate' => ['required', 'numeric', 'gt:0'],
            'sell_rate' => ['required', 'numeric', 'gt:0', 'gte:buy_rate'],
            'rate_date' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $currency = Currency::findOrFail($data['currency_id']);

        if ($currency->is_base) {
            return back()->withErrors(['currency_id' => 'The base currency does not take exchange rates.']);
        }

        [$rate, $profit] = DB::transaction(fn () => [$this->currency->captureRate(
            $currency,
            (float) $data['buy_rate'],
            (float) $data['sell_rate'],
            $data['rate_date'],
            $request->user()->id,
        ), app(ForeignMoneyService::class)->revalue($currency, $request->user()->id)]);

        return back()->with('success', "Rate of {$currency->code} saved: {$rate->sell_rate}.".($profit == 0.0 ? '' : ' The money you hold is now worth '.$this->currency->say(abs($profit)).($profit > 0 ? ' more.' : ' less.')));
    }

    /** Switch a way to pay on or off; one the country offers is made the first time. */
    public function toggleWay(Request $request, PayWayService $ways): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'on' => ['required', 'boolean']]);

        return $this->way(fn () => $data['on'] ? $ways->switchOn($data['code']) : tap(PayWay::where('code', $data['code'])->firstOrFail())->update(['is_active' => false]),
            fn (PayWay $w) => "{$w->name} is ".($w->is_active ? 'on.' : 'off. What was paid with it stays in the books.'));
    }

    public function addWay(Request $request, PayWayService $ways): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40', 'unique:pay_ways,name'], 'method' => ['required', 'in:cash,card,eft'], 'currency' => ['required', 'exists:currencies,code'], 'needs_reference' => ['boolean']]);

        return $this->way(fn () => $ways->add($data['name'], $data['method'], $data['currency'], (bool) ($data['needs_reference'] ?? false)), fn (PayWay $w) => "{$w->name} added.");
    }

    private function way(\Closure $work, \Closure $say): RedirectResponse
    {
        try {
            return back()->with('success', $say($work()));
        } catch (PaymentRefusedException $e) {
            return back()->withErrors(['way' => $e->userMessage()]);
        }
    }

    public function renameWay(Request $request, PayWay $payWay, PayWayService $ways, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $old = $payWay->name;

        return $this->way(fn () => $ways->rename($payWay, $data['name']),
            function (PayWay $w) use ($old, $audit) {
                $audit->record('admin.pay_way.renamed', $w, before: ['name' => $old], after: ['name' => $w->name]);

                return "Renamed to {$w->name}.";
            });
    }

    public function moveWay(Request $request, PayWay $payWay, PayWayService $ways): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);

        return $this->way(fn () => tap($payWay, fn ($w) => $ways->move($w, $data['direction'])),
            fn (PayWay $w) => "Moved {$w->name} {$data['direction']}.");
    }

    public function setDefaultWay(Request $request, SettingsService $settings, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['method' => ['required', 'in:cash,card,eft,account']]);
        $before = $settings->get('sales.default_payment_method');
        $settings->set('sales.default_payment_method', $data['method']);
        $audit->record('admin.pay_way.default_set', null, before: ['method' => $before], after: ['method' => $data['method']]);

        return back()->with('success', "The till now opens on {$data['method']}.");
    }

    public function toggleActive(Currency $currency): RedirectResponse
    {
        if ($currency->is_base) {
            return back()->withErrors(['currency' => 'The base currency cannot be deactivated.']);
        }

        if ($currency->is_active && ($used = PayWay::where('is_active', true)->where('currency', $currency->code)->pluck('name'))->isNotEmpty()) {
            return back()->withErrors(['way' => "First switch off what is paid in {$currency->code}: {$used->join(', ', ' and ')}."]);
        }

        $currency->update(['is_active' => ! $currency->is_active]);

        return back()->with('success', "{$currency->code} ".($currency->is_active ? 'activated' : 'deactivated').'.');
    }

    /**
     * Make a currency the base currency. Only allowed before the books have been
     * posted to — i.e. there are no GL journals yet. Every price, cost and GL
     * balance is held in base-currency units, so switching after trading begins
     * would silently misstate everything. Audited on success.
     */
    public function setBase(Request $request, Currency $currency, AuditLogService $audit, SettingsService $settings): RedirectResponse
    {
        if ($currency->is_base) {
            return back()->with('success', "{$currency->code} is already the base currency.");
        }

        if (! $this->safeToSwitchBase()) {
            return back()->withErrors(['currency' => 'The base currency can only be changed on a fresh install, before any journal entries have been posted. Reseed with the right base or open a correction request.']);
        }

        $data = $request->validate([
            'confirm' => ['required', 'in:'.$currency->code],
        ], [
            'confirm.in' => "Type {$currency->code} to confirm.",
        ]);

        $old = Currency::where('is_base', true)->first();

        DB::transaction(function () use ($currency, $old, $settings) {
            Currency::where('is_base', true)->update(['is_base' => false]);
            $currency->is_base = true;
            $currency->is_active = true;
            $currency->save();
            $settings->set('currency.base', $currency->code);
        });

        $audit->record(
            'admin.currency.base_switched',
            $currency,
            before: $old ? ['code' => $old->code] : null,
            after: ['code' => $currency->code],
            note: 'Base currency changed on a fresh install'
        );

        app(CurrencyService::class)->forgetCachedBase();

        return redirect()->route('admin.currencies.index')
            ->with('success', "Base currency is now {$currency->code}. All new documents post in {$currency->code}.");
    }

    /**
     * True when no transactions have been posted yet: no journals on the ledger.
     * Only in this state is changing the base currency safe.
     */
    private function safeToSwitchBase(): bool
    {
        return ! GlJournal::query()->exists();
    }
}

<?php

namespace App\Services;

use App\Mail\DocumentMail;
use App\Models\Alert;
use App\Models\Customer;
use App\Models\NotificationRoute;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\StockAdjustment;
use App\Models\TillShift;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the owner about unusual things, once each. Called where they happen,
 * inside the same transaction, so what did not happen is not told.
 */
class ExceptionAlerts
{
    /** kind => what it is called on the screen */
    public const KINDS = [
        'margin' => 'Sold too cheap', 'refund' => 'Large refund', 'correction' => 'Large stock correction', 'price' => 'Price changed',
        'short' => 'Money missing', 'credit' => 'Credit limit raised', 'login' => 'Login at a strange hour',
    ];

    /** These say something about what we earn. */
    public const ABOUT_COST = ['margin'];

    public function __construct(private readonly SettingsService $settings, private readonly FeatureService $features, private readonly CurrencyService $currency) {}

    public function on(string $kind): bool
    {
        return $this->features->enabled('business.alerts') && ! in_array($kind, explode(',', (string) $this->settings->get('alerts.off')), true);
    }

    public function sold(SalesDocument $invoice): void
    {
        $this->quietly('margin', function () use ($invoice) {
            $least = (float) $this->settings->get('alerts.margin_pct');
            // A kit has one price: its parts are judged together.
            $low = $invoice->lines()->get()->filter(fn ($l) => $l->part_id && (float) $l->unit_cost > 0)->groupBy(fn ($l) => $l->kit_ref ? "k{$l->kit_ref}" : "l{$l->id}")
                ->map(function (Collection $lines) {
                    $price = $lines->sum(fn ($l) => (float) $l->line_total_excl);
                    $cost = $lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_cost);

                    return ['name' => $lines[0]->kit_name ?: ($lines[0]->part?->part_number ?? $lines[0]->description), 'price' => $price, 'pct' => $price > 0 ? ($price - $cost) / $price * 100 : -100.0];
                })->filter(fn ($x) => $x['pct'] < $least - 0.05)->sortBy('pct');
            if ($low->isEmpty()) {
                return;
            }
            $names = $low->take(3)->map(fn ($x) => "{$x['name']} (".($x['pct'] < 0 ? 'below cost' : round($x['pct'], 1).'%').')')->join(', ').($low->count() > 3 ? ' and '.($low->count() - 3).' more' : '');
            $this->raise('margin', "margin:{$invoice->id}", "Invoice {$invoice->document_number}: {$names}.", $low->sum('price'), $invoice->branch_id, $invoice->salesperson_id, 'sales.invoices.show', $invoice->id);
        });
    }

    public function refunded(SalesDocument $credit): void
    {
        $this->quietly('refund', function () use ($credit) {
            if ($credit->credit_mode === 'refund_cash' && (float) $credit->total_incl > (float) $this->settings->get('alerts.refund_above')) {
                $this->raise('refund', "refund:{$credit->id}", "Credit note {$credit->document_number}: {$this->currency->say((float) $credit->total_incl)} was given back.", (float) $credit->total_incl, $credit->branch_id, $credit->salesperson_id ?? auth()->id(), 'sales.credit-notes.show', $credit->id);
            }
        });
    }

    public function corrected(StockAdjustment $adjustment, float $in, float $out): void
    {
        $this->quietly('correction', function () use ($adjustment, $in, $out) {
            if (max($in, $out) > (float) $this->settings->get('alerts.correction_above')) {
                $say = collect([$out > 0 ? "{$this->currency->say($out)} taken off" : null, $in > 0 ? "{$this->currency->say($in)} put on" : null])->filter()->join(', ');
                $this->raise('correction', "correction:{$adjustment->id}", "Stock correction {$adjustment->adjustment_number}: {$say}.", max($in, $out), $adjustment->branch_id, $adjustment->created_by, 'inventory.adjustments.show', $adjustment->id);
            }
        });
    }

    public function repriced(PriceListItem $item, ?float $old, ?float $new): void
    {
        $this->quietly('price', function () use ($item, $old, $new) {
            if (! $old || $new === null || abs($pct = ($new - $old) / $old * 100) <= (float) $this->settings->get('alerts.price_change_pct')) {
                return;
            }
            // One line for each person, price list and day, however many prices.
            $this->raise('price', "price:{$item->price_list_id}:".(auth()->id() ?? 0).':'.today()->toDateString(),
                ($item->part?->part_number ?? 'A part').": {$this->currency->say($old)} became {$this->currency->say($new)} (".($pct > 0 ? '+' : '').round($pct).'%).', null, null, auth()->id(), 'sales.price-lists.show', $item->price_list_id);
        });
    }

    public function shiftShort(TillShift $shift, float $short): void
    {
        $this->quietly('short', function () use ($shift, $short) {
            if ($short > (float) $this->settings->get('alerts.till_short_above')) {
                $this->raise('short', "shift:{$shift->id}", "The drawer of {$shift->user?->name} was {$this->currency->say($short)} short.", $short, $shift->branch_id, $shift->user_id, 'finance.shifts.show', $shift->id);
            }
        });
    }

    public function countShort(int $movement, string $place, int $branch, float $short, ?int $by): void
    {
        $this->quietly('short', function () use ($movement, $place, $branch, $short, $by) {
            if ($short > (float) $this->settings->get('alerts.till_short_above')) {
                $this->raise('short', "count:{$movement}", ($place === 'petty' ? 'Petty cash' : 'The till')." was {$this->currency->say($short)} short when it was counted.", $short, $branch, $by, $place === 'petty' ? 'finance.petty-cash.index' : 'finance.takings.index');
            }
        });
    }

    public function creditRaised(Customer $customer, float $old, float $new): void
    {
        $this->quietly('credit', function () use ($customer, $old, $new) {
            if ($new > $old + 0.004) {
                $this->raise('credit', "credit:{$customer->id}:".now()->format('YmdHisu'), "{$customer->name} may now owe {$this->currency->say($new)}. It was {$this->currency->say($old)}.", $new, null, auth()->id(), 'customers.show', $customer->id);
            }
        });
    }

    public function signedIn(User $user): void
    {
        $this->quietly('login', function () use ($user) {
            [$from, $until, $now] = [(string) $this->settings->get('alerts.open_from'), (string) $this->settings->get('alerts.open_until'), now()->format('H:i')];
            if ($from === '' || $until === '' || $user->is_support) {
                return;
            }
            $open = $from <= $until ? $now >= $from && $now < $until : $now >= $from || $now < $until; // a shop may be open past midnight
            if (! $open) {
                $this->raise('login', "login:{$user->id}:".today()->toDateString(), "{$user->name} signed in at {$now}.", null, $user->branches()->wherePivot('is_home', true)->value('branches.id'), $user->id, 'auth.users.index');
            }
        });
    }

    /** Somebody looked at it. */
    public function seen(Alert $alert, User $by): void
    {
        if (! $alert->seen_at) {
            $alert->update(['seen_at' => now(), 'seen_by' => $by->id]);
        }
    }

    private function raise(string $kind, string $once, string $message, ?float $amount, ?int $branch, ?int $by, ?string $route = null, ?int $id = null): void
    {
        $now = now();
        $new = Alert::query()->insertOrIgnore(['kind' => $kind, 'once' => $once, 'message' => mb_substr($message, 0, 500), 'amount' => $amount, 'branch_id' => $branch, 'user_id' => $by, 'route' => $route, 'route_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
        if (! $new) {
            if (in_array($kind, ['price', 'login'], true)) { // happened again: look again
                Alert::where('once', $once)->increment('times', 1, ['message' => mb_substr($message, 0, 500), 'seen_at' => null, 'seen_by' => null, 'updated_at' => $now]);
            }

            return;
        }
        $alert = Alert::where('once', $once)->first();
        DB::afterCommit(function () use ($alert) {
            try {
                $this->tell($alert);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function tell(Alert $alert): void
    {
        $event = "alert.{$alert->kind}";
        $say = ['title' => self::KINDS[$alert->kind], 'message' => $alert->message, 'url' => $alert->url()];
        if (NotificationRoute::where('event_key', $event)->exists()) {
            app(NotificationRouterService::class)->fire($event, $say, $alert->branch_id);

            return;
        }
        $branches = app(BranchContext::class);
        $people = User::active()->where('is_support', false)->when($alert->user_id, fn ($q, $by) => $q->where('id', '!=', $by))->get()
            ->filter(fn (User $u) => $u->hasRouteAccess('my-business.alerts.index') && (! in_array($alert->kind, self::ABOUT_COST, true) || $u->hasRouteAccess('see.cost'))
                && $branches->reaches($u, $alert->branch_id));
        $people->each(fn (User $u) => $u->notify(new SystemAlert($event, config('notification_events')[$event], $say)));
        if ($this->settings->get('alerts.email')) {
            $who = app(DocumentIdentityService::class)->for($alert->branch_id);
            $people->filter(fn (User $u) => (bool) $u->email)->each(fn (User $u) => Mail::to($u->email)->queue(new DocumentMail($say['title'], $say['title'], $say['message'], $who)));
        }
    }

    /** An alert that goes wrong never stops the work it is about. */
    private function quietly(string $kind, callable $do): void
    {
        try {
            if ($this->on($kind)) {
                $do();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}

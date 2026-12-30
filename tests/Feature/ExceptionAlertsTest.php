<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Models\Alert;
use App\Models\GlAccount;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\CashMovementService;
use App\Services\SalesPostingService;
use App\Services\StockMovementService;
use App\Services\TillShiftService;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/10-system-administration/10.10-alerts.md */
class ExceptionAlertsTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function cheap(float $price, ?User $by = null): SalesDocument
    {
        return app(SalesPostingService::class)->postInvoice($this->customer, $this->north->id, [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => $price, 'discount_pct' => 0]], [['method' => 'cash', 'amount' => round($price * 1.15, 2)]], ($by ?? $this->owner)->id);
    }

    /** @return list<string> */
    private function heard(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => $n->data['title'])->all();
    }

    public function test_a_sale_that_earns_too_little_is_told_once_with_the_right_link(): void
    {
        $cashier = $this->person('Cashier');
        $manager = $this->person('Manager');
        $south = $this->person('Branch manager', $this->south);
        $this->cheap(100, $cashier);      // costs 40: fine
        $this->cheap(45, $cashier);       // earns 11.1%
        $this->assertSame(0, Alert::count());
        $sale = $this->cheap(42, $cashier); // earns 4.8%
        $alert = Alert::sole();
        $this->assertSame(['margin', "Invoice {$sale->document_number}: OFFICE-1 (4.8%).", $this->north->id, $cashier->id], [$alert->kind, $alert->message, $alert->branch_id, $alert->user_id]);
        $this->assertSame(route('sales.invoices.show', $sale->id, false), $alert->url());
        $this->assertSame(['Sold too cheap'], $this->heard($this->owner));
        $this->assertSame(['Sold too cheap'], $this->heard($manager));
        $this->assertSame([], $this->heard($south)); // not their branch
        $this->assertSame([], $this->heard($cashier));
        $this->assertStringContainsString('below cost', tap($this->cheap(30, $cashier), fn () => null) ? Alert::latest('id')->value('message') : '');
    }

    public function test_what_did_not_happen_is_not_told_and_a_broken_alert_stops_nothing(): void
    {
        try {
            DB::transaction(function () {
                $this->cheap(30);
                throw new RuntimeException('no');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame([0, []], [Alert::count(), $this->heard($this->person('Manager'))]);

        Schema::drop('alerts');
        $this->assertSame('posted', $this->cheap(30)->status);
    }

    public function test_refunds_and_corrections_above_the_amount(): void
    {
        $back = function (float $qty, string $mode) {
            $sale = $this->sale($this->north, $qty, $mode === 'account' ? 'account' : 'cash');

            return app(SalesPostingService::class)->postCreditNote($sale, [['line_id' => $sale->lines[0]->id, 'qty' => $qty, 'restock' => true]], $mode, 'Wrong part', $this->owner->id);
        };
        $back(4, 'refund_cash');  // 460
        $back(6, 'account');      // no cash
        $this->assertSame(0, Alert::count());
        $credit = $back(5, 'refund_cash'); // 575
        $this->assertSame(['refund', $credit->id, '575.00'], array_values(Alert::sole()->only('kind', 'route_id', 'amount')));

        $fix = fn (float $qty, $at) => app(StockMovementService::class)->postAdjustment($at->id, 'damaged', [['part_id' => $this->part->id, 'direction' => 'out', 'qty' => $qty]], null, $this->owner->id);
        $fix(25, $this->north); // 1 000: not more than
        $this->assertSame(1, Alert::count());
        $big = $fix(25.01, $this->south);
        $this->assertSame(['correction', $big->id], array_values(Alert::latest('id')->first()->only('kind', 'route_id')));
    }

    public function test_many_price_changes_are_one_alert(): void
    {
        $this->actingAs($this->owner);
        $item = PriceListItem::where('part_id', $this->part->id)->sole();
        $item->update(['price' => 115]);
        $this->assertSame(0, Alert::count());
        foreach ([200, 100, 300] as $price) {
            $item->update(['price' => $price]);
        }
        $alert = Alert::sole();
        $this->assertSame([3, 'sales.price-lists.show', $item->price_list_id], [$alert->times, $alert->route, $alert->route_id]);
        $this->assertStringContainsString('(+200%)', $alert->message);
        $alert->update(['seen_at' => now()]);
        $item->update(['price' => 100]);
        $this->assertNull($alert->refresh()->seen_at); // look again
    }

    public function test_money_missing_from_a_drawer_and_from_a_count(): void
    {
        $this->setSetting('feature.money.shifts', true);
        $cashier = $this->person('Cashier');
        $shifts = app(TillShiftService::class);
        $till = GlAccount::where('account_code', Books::TILL)->value('id');
        $day = function (float $missing) use ($shifts, $cashier, $till) {
            $shift = $shifts->start($cashier, $this->north->id, [$till => 0]);
            $this->sale($this->north, 1, 'cash', $cashier);

            return $shifts->end($shift, [$till => 115 - $missing], null, $cashier);
        };
        $day(20);
        $this->assertSame(0, Alert::count());
        $shift = $day(60);
        $alert = Alert::sole();
        $this->assertSame(['short', 'finance.shifts.show', $shift->id, '60.00'], array_values($alert->only('kind', 'route', 'route_id', 'amount')));
        $this->assertStringContainsString($cashier->name, $alert->message);
        $shifts->correct($shift, [$till => 0], $this->owner, 'Counted again');
        $this->assertSame(1, Alert::count()); // the same drawer

        $this->setSetting('feature.money.shifts', false);
        $cash = app(CashMovementService::class);
        $cash->count('till', $this->south->id, 0, $this->owner);
        $this->sale($this->south, 1);
        $cash->count('till', $this->south->id, 0, $this->owner);
        $this->assertSame(['short', $this->south->id, 'finance.takings.index'], array_values(Alert::latest('id')->first()->only('kind', 'branch_id', 'route')));
        $this->assertSame(2, Alert::count());
    }

    public function test_credit_limits_and_logins_at_night(): void
    {
        $this->actingAs($this->owner);
        $this->customer->update(['credit_limit' => 50000]);
        $this->customer->update(['name' => 'New name']);
        $this->assertSame(0, Alert::count());
        $this->customer->update(['credit_limit' => 60000]);
        $this->assertSame(['credit', $this->customer->id], array_values(Alert::sole()->only('kind', 'route_id')));

        auth()->logout();
        $cashier = $this->person('Cashier');
        $enter = function (string $time) use ($cashier) {
            $this->travelTo(today()->setTimeFromTimeString($time));
            $this->post(route('login.submit'), ['login' => $cashier->username, 'password' => 'password']);
            $this->assertAuthenticatedAs($cashier);
            auth()->logout();
        };
        $enter('03:00'); // no hours typed: never told
        $this->assertSame(1, Alert::count());
        $this->setSetting('alerts.open_from', '07:00');
        $this->setSetting('alerts.open_until', '18:00');
        $enter('07:00');
        $this->assertSame(1, Alert::count());
        $enter('18:00');
        $enter('23:10');
        $this->assertSame(['login', 2, $this->north->id], array_values(Alert::latest('id')->first()->only('kind', 'times', 'branch_id')));
        $this->assertStringContainsString('23:10', Alert::latest('id')->value('message'));
        $this->setSetting('alerts.open_from', '16:00');
        $this->setSetting('alerts.open_until', '02:00');
        $before = Alert::latest('id')->value('times');
        $enter('01:00');
        $this->assertSame($before, Alert::latest('id')->value('times')); // open past midnight
    }

    public function test_the_page_shows_marks_and_chooses(): void
    {
        Mail::fake();
        $cashier = $this->person('Cashier');
        $manager = $this->person('Manager');
        $this->cheap(41, $cashier);
        $this->cheap(39, $cashier);
        [$one, $two] = Alert::orderBy('id')->get()->all();
        $this->actingAs($cashier)->get(route('my-business.alerts.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('my-business.alerts.index'))->assertInertia(fn ($p) => $p->component('MyBusiness/Alerts')->has('alerts.data', 2)->where('counts.margin', fn ($n) => (int) $n === 2)->where('alerts.data.0.url', $two->url()));
        $this->get(route('my-business.overview'))->assertInertia(fn ($p) => $p->where('needs.0.label', 'alerts to look at')->where('needs.0.count', 2));
        $this->post(route('my-business.alerts.seen', $one))->assertRedirect();
        $this->assertSame($manager->id, $one->refresh()->seen_by);
        $this->post(route('my-business.alerts.seen-all'), ['until' => $one->id]);
        $this->assertNull($two->refresh()->seen_at); // came in later
        $this->post(route('my-business.alerts.seen-all'), ['until' => $two->id]);
        $this->assertNotNull($two->refresh()->seen_at);

        // A branch manager sees and marks only their own branch.
        $south = $this->person('Branch manager', $this->south);
        $this->actingAs($south)->get(route('my-business.alerts.index', ['show' => 'all']))->assertInertia(fn ($p) => $p->has('alerts.data', 0)->where('rules', null));
        $this->post(route('my-business.alerts.seen', $one))->assertForbidden();
        $this->put(route('my-business.alerts.rules'), [])->assertForbidden();

        $rules = ['email' => true, 'kinds' => ['margin' => ['on' => true, 'values' => [2]], 'refund' => ['on' => true, 'values' => [10]], 'correction' => ['on' => false, 'values' => [5]], 'price' => ['on' => true, 'values' => [20]], 'short' => ['on' => true, 'values' => [50]], 'credit' => ['on' => false, 'values' => []], 'login' => ['on' => true, 'values' => ['7', '18:00']]]];
        $this->actingAs($this->owner)->put(route('my-business.alerts.rules'), $rules)->assertSessionHasErrors();
        $rules['kinds']['login']['values'] = [null, null];
        $this->put(route('my-business.alerts.rules'), $rules)->assertSessionHasNoErrors();
        $this->cheap(41, $cashier); // earns 2.4%
        $this->customer->update(['credit_limit' => 999999]);
        $this->assertSame(2, Alert::count());
        $this->cheap(40, $cashier);
        $this->assertSame(3, Alert::count());
        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->hasTo($this->owner->email));

        $this->setSetting('feature.business.alerts', false);
        $this->cheap(20, $cashier);
        $this->assertSame(3, Alert::count());
        $this->get(route('my-business.alerts.index'))->assertForbidden();
    }
}

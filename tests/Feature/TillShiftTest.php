<?php

namespace Tests\Feature;

use App\Exceptions\ShiftException;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\Currency;
use App\Models\GlAccount;
use App\Models\GlJournal;
use App\Models\PayWay;
use App\Models\TillShift;
use App\Models\User;
use App\Services\ArReceiptService;
use App\Services\CashMovementService;
use App\Services\CashPlaces;
use App\Services\CashupService;
use App\Services\CurrencyService;
use App\Services\FeatureService;
use App\Services\ForeignMoneyService;
use App\Services\GlPostingService;
use App\Services\Health\HealthCheckRunner;
use App\Services\OfflineTillService;
use App\Services\PayWayService;
use App\Services\SalesPostingService;
use App\Services\SettingsService;
use App\Services\TillShiftService;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/07-finance-accounts/7.13-cashier-shifts.md */
class TillShiftTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function on(): void
    {
        $this->setSetting('feature.money.shifts', true);
    }

    private function till(): int
    {
        return app(CashPlaces::class)->till()->id;
    }

    private function start(User $by, float $float = 500): TillShift
    {
        return app(TillShiftService::class)->start($by, $this->north->id, [$this->till() => $float]);
    }

    private function end(TillShift $shift, float $counted, ?User $by = null): TillShift
    {
        return app(TillShiftService::class)->end($shift, [$this->till() => $counted], null, $by ?? $shift->user);
    }

    private function over(TillShift $shift): float
    {
        return (float) $shift->counts()->where('gl_account_id', $this->till())->value('over');
    }

    private function books(string $account): float
    {
        return round(app(GlPostingService::class)->accountBalance($account, $this->north->id), 2);
    }

    private function assertAgree(): void
    {
        $wrong = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->whereNotIn('key', ['stock_gl', 'offline_sales']);
        $this->assertSame([], $wrong->pluck('message')->all());
    }

    private function sell(User $by)
    {
        return $this->actingAs($by)->post(route('sales.pos.store'), ['customer_id' => $this->customer->id, 'lines' => [['part_id' => $this->part->id, 'qty' => 1, 'discount_pct' => 0]], 'payments' => [['method' => 'cash', 'amount' => 115, 'tendered' => 120]]]);
    }

    public function test_switched_off_nothing_changes(): void
    {
        $this->sell($by = $this->person('Cashier'))->assertSessionHasNoErrors();
        $this->assertNull(GlJournal::latest('id')->value('till_shift_id'));
        $this->get(route('sales.pos'))->assertInertia(fn ($p) => $p->where('shift', null));
        $this->actingAs($by)->get(route('finance.shifts.index'))->assertForbidden();
    }

    public function test_no_sale_without_a_shift_and_the_drawer_adds_up(): void
    {
        $this->on();
        $by = $this->person('Cashier');
        $this->sell($by)->assertSessionHasErrors('sale');
        $this->assertSame(0.0, $this->books(Books::TILL));
        $this->get(route('sales.pos'))->assertInertia(fn ($p) => $p->where('shift.open', null)->has('shift.tills', 1));

        $this->post(route('finance.shifts.open'), ['counted' => [$this->till() => '']])->assertSessionHasErrors("counted.{$this->till()}");
        $this->post(route('finance.shifts.open'), ['counted' => [$this->till() => 500]])->assertSessionHasNoErrors();
        $this->post(route('finance.shifts.open'), ['counted' => [$this->till() => 500]])->assertSessionHasErrors('shift');
        $shift = TillShift::sole();
        $this->sell($by)->assertSessionHasNoErrors();
        $this->sale($this->north, 2, 'card', $by); // not in the drawer
        app(ArReceiptService::class)->postReceipt($this->customer, $this->north->id, 'cash', 50, [], null, now()->toDateString(), $by->id);
        $this->post(route('finance.shifts.drop', $shift), ['account_id' => $this->till(), 'amount' => 5000])->assertSessionHasErrors('amount');
        $this->post(route('finance.shifts.drop', $shift), ['account_id' => $this->till(), 'amount' => 300, 'note' => 'Big notes'])->assertSessionHasNoErrors();
        $this->assertSame(365.0, app(TillShiftService::class)->expected($shift)[$this->till()]); // 500 + 115 + 50 - 300

        // Counted blind: nothing on the page says what it should be.
        $this->get(route('finance.shifts.index'))->assertOk()->assertInertia(fn ($p) => $p->where('mine.counts.0.expected', null)->where('safe', null)->where('all', false));
        $this->get(route('finance.shifts.show', $shift))->assertInertia(fn ($p) => $p->where('entries', null)->where('shift.counts.0.expected', null));

        $this->post(route('finance.shifts.close', $shift), ['counted' => [$this->till() => 345], 'left' => 400])->assertSessionHasErrors('left');
        $this->assertNull($shift->refresh()->closed_at);
        $this->post(route('finance.shifts.close', $shift), ['counted' => [$this->till() => 345], 'left' => 200, 'note' => 'Busy day'])->assertSessionHasNoErrors()->assertRedirect(route('finance.shifts.show', $shift));
        $this->assertStringContainsString('20', session('success'));
        $this->assertStringContainsString('short', session('success'));
        $this->assertSame(-20.0, $this->over($shift));
        $this->assertSame([145.0, 20.0], [$this->books(Books::TILL), $this->books(Books::TILL_DIFFERENCE)]); // 115 + 50 - 20
        $this->sell($by)->assertSessionHasErrors('sale');
        $this->get(route('sales.pos'))->assertInertia(fn ($p) => $p->where('shift.lastLeft', fn ($v) => (float) $v === 200.0));
        $this->get(route('finance.shifts.show', $shift))->assertInertia(fn ($p) => $p->has('entries', 2)->has('drops', 1));
        $this->assertAgree();
        $this->assertSame(-20.0, app(CashupService::class)->forDay(now()->toDateString(), $this->north->id)['shifts'][0]['over']);
        $this->actingAs($this->owner)->get(route('reports.cashup.print'))->assertOk();
    }

    public function test_two_people_each_have_their_own_drawer(): void
    {
        $this->on();
        [$a, $b, $boss] = [$this->person('Cashier'), $this->person('Cashier'), $this->owner];
        [$one, $two] = [$this->start($a, 100), $this->start($b, 200)];
        $this->sale($this->north, 1, 'cash', $a);
        $this->sale($this->north, 3, 'cash', $b);
        $this->assertSame(760.0, app(TillShiftService::class)->inDrawers($this->north->id)); // 215 + 545
        $this->end($one, 215);
        $this->end($two, 550);
        $this->assertSame([0.0, 5.0], [$this->over($one), $this->over($two)]);

        // Each sees their own; the owner sees all, per person.
        $this->actingAs($a)->get(route('finance.shifts.index'))->assertInertia(fn ($p) => $p->has('done.data', 1)->where('people', []));
        $this->get(route('finance.shifts.show', $two))->assertForbidden();
        $this->post(route('finance.shifts.close', $two), ['counted' => [$this->till() => 1]])->assertForbidden();
        $this->put(route('finance.shifts.correct', $one), ['counted' => [$this->till() => 1], 'why' => 'x'])->assertForbidden();
        $this->actingAs($boss)->get(route('finance.shifts.index'))->assertInertia(fn ($p) => $p->has('done.data', 2)->has('people', 2)->where('people.1.over', fn ($v) => (float) $v === 5.0));
        $this->assertAgree();
    }

    public function test_a_wrong_count_is_corrected_and_only_the_change_is_posted(): void
    {
        $this->on();
        $shift = $this->start($by = $this->person('Cashier'));
        $this->sale($this->north, 1, 'cash', $by);
        $this->actingAs($this->owner)->put(route('finance.shifts.correct', $shift), ['counted' => [$this->till() => 600], 'why' => 'x'])->assertSessionHasErrors('shift');
        $this->post(route('finance.shifts.close', $shift), ['counted' => [$this->till() => 515]])->assertSessionHasNoErrors(); // the cashier went home
        $this->assertSame([$this->owner->id, -100.0], [$shift->refresh()->closed_by, $this->over($shift)]);
        $count = CashMovement::where('till_shift_id', $shift->id)->sole();
        $this->post(route('finance.cash-movements.cancel', $count))->assertSessionHasErrors('amount');

        $this->put(route('finance.shifts.correct', $shift), ['counted' => [$this->till() => 615]])->assertSessionHasErrors('why');
        $this->put(route('finance.shifts.correct', $shift), ['counted' => [$this->till() => 615], 'why' => 'A bundle of 100 under the tray'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 115.0, 0.0], [$this->over($shift), $this->books(Books::TILL), $this->books(Books::TILL_DIFFERENCE)]);
        $this->assertSame(['100.00', '100.00'], CashMovement::where('till_shift_id', $shift->id)->pluck('amount')->all());
        $this->assertSame('A bundle of 100 under the tray', AuditLog::where('action', 'money.shift_corrected')->sole()->note);
        $this->assertAgree();
    }

    public function test_the_safe_is_not_a_drawer(): void
    {
        $this->on();
        $shift = $this->start($this->owner, 0);
        $this->sale($this->north, 4, 'cash');
        app(TillShiftService::class)->drop($shift, app(CashPlaces::class)->till(), 400, $this->owner);
        $bank = app(CashPlaces::class)->banks()->first()->id;
        app(CashMovementService::class)->bankTakings($this->north->id, 400, $bank, $this->owner);
        $this->assertSame(60.0, app(TillShiftService::class)->expected($shift)[$this->till()]); // the bank took it from the safe
        $this->actingAs($this->owner)->get(route('finance.takings.index'))->assertInertia(fn ($p) => $p->where('drawers', fn ($v) => (float) $v === 60.0));

        // Somebody in the office: takes no cash, but pays from the safe, and a cancelled entry comes back to it.
        $office = $this->person('Accountant');
        $this->assertThrows(fn () => app(ArReceiptService::class)->postReceipt($this->customer, $this->north->id, 'cash', 10, [], null, now()->toDateString(), $office->id), ShiftException::class);
        app(ArReceiptService::class)->postReceipt($this->customer, $this->north->id, 'eft', 10, [], null, now()->toDateString(), $office->id);
        $this->actingAs($office)->post(route('finance.expenses.store'), ['branch_id' => $this->north->id, 'gl_account_id' => GlAccount::where('account_code', '6800')->value('id'), 'total' => 30, 'vat_amount' => 0, 'paid_from' => 'till', 'expense_date' => now()->toDateString()])->assertSessionHasNoErrors();
        $paid = GlJournal::latest('id')->first();
        $this->assertSame([null, 'expense'], [$paid->till_shift_id, $paid->journal_type]);
        $this->assertNull(app(GlPostingService::class)->reverse($paid, 'Wrong', $office->id)->till_shift_id);
        $this->assertSame(60.0, app(TillShiftService::class)->expected($shift)[$this->till()]);

        // Another branch may work without shifts.
        app(SettingsService::class)->set('feature.money.shifts', false, $this->south->id);
        $this->sale($this->south, 1, 'cash', $office);
        $this->assertNull(GlJournal::latest('id')->value('till_shift_id'));
        $this->assertSame([$shift->id], array_map(fn ($u) => (int) basename($u['url']), app(FeatureService::class)->unfinished('money.shifts')));
    }

    public function test_a_sale_without_internet_finds_its_own_shift(): void
    {
        $this->on();
        ['till' => $till, 'secret' => $secret] = app(OfflineTillService::class)->register($this->north, 'Counter', $this->owner);
        $this->travelTo(now()->startOfDay()->addHours(9));
        $shift = $this->start($by = $this->person('Cashier'));
        $this->travel(2)->hours();
        $made = now()->toIso8601String();
        $this->travel(2)->hours();
        $this->end($shift, 615); // the money of that sale is in the drawer, the sale is not in the system
        $this->assertSame(115.0, $this->over($shift));

        $slip = fn (int $no, string $at) => ['key' => (string) Str::uuid(), 'number' => sprintf('INV-%s-%06d', $till->code, $no), 'at' => $at, 'total' => 115, 'vat_rate' => 15, 'seller_id' => $by->id,
            'lines' => [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => 100, 'discount_pct' => 0, 'excl' => 100, 'vat' => 15]], 'payments' => [['method' => 'cash', 'amount' => 115, 'tendered' => 115]]];
        $this->travel(1)->hours();
        $send = fn (array $s) => $this->actingAs($by)->postJson(route('sales.pos.offline.send'), ['sales' => [$s], 'waiting' => 0], ['X-Till' => $till->id, 'X-Till-Secret' => $secret])->assertOk()->json('results.0.status');
        $this->assertSame('saved', $send($slip(1, $made)));
        $this->assertSame([0.0, 115.0, 0.0], [$this->over($shift), $this->books(Books::TILL), $this->books(Books::TILL_DIFFERENCE)]);
        $this->actingAs($this->owner)->get(route('finance.shifts.show', $shift))->assertInertia(fn ($p) => $p->where('entries.0.late', true));

        // Sold with no shift at all: it happened, so it is saved.
        $this->assertSame('saved', $send($slip(2, now()->toIso8601String())));
        $this->assertNull(GlJournal::latest('id')->value('till_shift_id'));
        $this->assertAgree();
    }

    public function test_notes_of_another_currency_are_counted_beside_ours(): void
    {
        $this->on();
        Currency::updateOrCreate(['code' => 'ZWG'], ['name' => 'ZiG', 'symbol' => 'ZiG', 'is_active' => true, 'decimals' => 2]);
        app(CurrencyService::class)->captureRate('ZWG', 2, 2, now()->toDateString());
        $ways = app(PayWayService::class);
        $way = PayWay::where('method', 'cash')->where('currency', 'ZWG')->with('account')->first() ?? $ways->add('ZiG cash', 'cash', 'ZWG')->load('account');
        $zig = $way->account;
        $by = $this->person('Cashier');
        $shift = app(TillShiftService::class)->start($by, $this->north->id, [$this->till() => 100, $zig->id => 10]);
        app(SalesPostingService::class)->postInvoice($this->customer, $this->north->id, [['part_id' => $this->part->id, 'qty' => 1, 'unit_price' => 100, 'discount_pct' => 0]], [['method' => 'cash', 'way' => $way->id, 'amount' => 115, 'amount_fc' => 230]], $by->id);
        $this->assertSame([100.0, 240.0], [app(TillShiftService::class)->expected($shift)[$this->till()], app(TillShiftService::class)->expected($shift)[$zig->id]]);
        app(TillShiftService::class)->end($shift, [$this->till() => 100, $zig->id => 236], 100, $by);
        $this->assertSame(-4.0, (float) $shift->counts()->where('gl_account_id', $zig->id)->value('over'));
        $this->assertSame(226.0, app(GlPostingService::class)->foreignBalance($zig, $this->north->id)); // 230 less the 4 that are gone
        $this->assertSame(2.0, $this->books(Books::TILL_DIFFERENCE));
        app(ForeignMoneyService::class)->revalue('ZWG');
        $this->assertAgree();
    }
}

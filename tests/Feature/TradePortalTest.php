<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PortalUser;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Services\ForgetCustomer;
use App\Services\Portal\PortalAccounts;
use App\Services\SalesQuoteService;
use App\Services\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/02-sales-pos/2.15-trade-portal.md */
class TradePortalTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice { setUp as office; }

    private Customer $rival;

    private PortalUser $sipho;

    protected function setUp(): void
    {
        $this->office();
        config(['inertia.testing.ensure_pages_exist' => false]);
        $trade = PriceList::create(['name' => 'Garages', 'code' => 'GAR', 'is_active' => true]);
        PriceListItem::create(['price_list_id' => $trade->id, 'part_id' => $this->part->id, 'price' => 80]);
        $this->customer->refresh()->update(['price_list_id' => $trade->id]);
        $this->rival = Customer::create(['customer_number' => 'C-10', 'type' => 'business', 'name' => 'Rival Garage', 'payment_terms_days' => 30, 'credit_limit' => 1000, 'is_active' => true]);
        $this->sipho = $this->access($this->customer, 'Sipho', 'sipho@garage.test');
    }

    private function access(Customer $of, string $name, string $login): PortalUser
    {
        [$person] = app(PortalAccounts::class)->invite($of, $name, $login, $this->north->id, $this->owner);
        app(PortalAccounts::class)->choosePassword($person, 'Garage-2026');

        return $person->fresh();
    }

    private function logIn(PortalUser $as): self
    {
        $this->post(route('portal.logout'));
        $this->post(route('portal.enter'), ['login' => $as->login, 'password' => 'Garage-2026'])->assertRedirect(route('portal.parts'));

        return $this;
    }

    private function send(float $qty, array $more = [])
    {
        return $this->post(route('portal.order'), $more + ['lines' => [['part_id' => $this->part->id, 'qty' => $qty]], 'total' => round($qty * 92, 2), 'key' => bin2hex(random_bytes(16))]);
    }

    private function level(): StockLevel
    {
        return StockLevel::where('branch_id', $this->north->id)->where('part_id', $this->part->id)->first();
    }

    public function test_the_shop_gives_a_link_and_the_person_chooses_a_password(): void
    {
        $give = fn (array $more = []) => $this->actingAs($this->owner)->postJson(route('sales.online-orders.people.store'), $more + ['customer_id' => $this->customer->id, 'name' => 'Naledi', 'login' => '082 555 0101']);
        $link = $give()->assertOk()->assertJsonPath('name', 'Naledi')->json('link');
        $this->assertStringContainsString('wa.me/27835550102', $give(['login' => '083 555 0102'])->json('whatsapp'));
        $give(['login' => '+27 82 555 0101'])->assertStatus(422); // the same number, written differently
        $give(['login' => 'nonsense'])->assertStatus(422);
        $give(['customer_id' => Customer::walkIn()->id, 'login' => 'a@b.test'])->assertStatus(422);
        Auth::guard('web')->logout();

        $this->get($link)->assertInertia(fn (Assert $p) => $p->component('Welcome')->where('customer', 'Account Customer'));
        $this->post($link, ['password' => 'x', 'password_confirmation' => 'x'])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'Naledi-2026', 'password_confirmation' => 'Naledi-2026'])->assertRedirect(route('portal.parts'));
        $this->get(route('portal.parts'))->assertOk();
        $this->get($link)->assertInertia(fn (Assert $p) => $p->component('Closed')); // once only
        $this->post(route('portal.logout'));
        $this->post(route('portal.enter'), ['login' => '0825550101', 'password' => 'Naledi-2026'])->assertRedirect(route('portal.parts'));
    }

    public function test_they_see_their_own_price_and_never_a_quantity_or_a_cost(): void
    {
        $this->logIn($this->sipho);
        $found = $this->getJson(route('portal.find', ['q' => 'OFFICE']))->assertOk()->assertJsonPath('parts.0.price', 80)->assertJsonPath('parts.0.price_incl', 92)->assertJsonPath('parts.0.stock', 'in');
        $this->assertEqualsCanonicalizing(['id', 'part_number', 'description', 'by_measure', 'price', 'price_incl', 'deposit', 'stock', 'replaced_by'], array_keys($found->json('parts.0')));
        $none = Part::factory()->create(['part_number' => 'OFFICE-NONE']);
        $this->getJson(route('portal.find', ['q' => 'OFFICE-NONE']))->assertJsonPath('parts.0.price', null)->assertJsonPath('parts.0.stock', 'order');
        $this->post(route('portal.order'), ['lines' => [['part_id' => $none->id, 'qty' => 1]], 'total' => 0, 'key' => str_repeat('b', 32)])->assertSessionHasErrors('order');
        app(StockLedgerService::class)->post($this->part->id, $this->north, 'ADJUSTMENT_OUT', 48, 40, 'Test', 2);
        $this->getJson(route('portal.find', ['q' => 'OFFICE-1']))->assertJsonPath('parts.0.stock', 'low');

        $this->logIn($this->access($this->rival, 'Rita', 'rita@rival.test'));
        $this->getJson(route('portal.find', ['q' => 'OFFICE-1']))->assertJsonPath('parts.0.price', 100);
    }

    public function test_an_order_waits_for_yes_and_then_is_an_ordinary_order(): void
    {
        $this->logIn($this->sipho);
        $this->assertEquals(['subtotal' => 240, 'vat' => 36, 'deposits' => 0, 'total' => 276], $this->postJson(route('portal.total'), ['lines' => [['part_id' => $this->part->id, 'qty' => 3]]])->json());
        $key = str_repeat('a', 32);
        $this->send(3, ['key' => $key, 'order_number' => 'PO 77', 'note' => 'We collect at three'])->assertSessionHasNoErrors();
        $this->send(3, ['key' => $key]); // pressed twice
        $order = SalesDocument::where('from_portal', true)->sole();
        $this->assertSame(['to_confirm', 276.0, 'PO 77', $this->north->id], [$order->status, (float) $order->total_incl, $order->order_number, $order->branch_id]);
        $this->assertSame(0.0, (float) $this->level()->qty_reserved);
        $this->assertSame(1, $this->owner->notifications()->count());

        $this->actingAs($this->person('Cashier'))->get(route('sales.online-orders.index'))->assertInertia(fn (Assert $p) => $p->has('waiting', 1)->where('waiting.0.lines.0.free', 50)->where('waiting.0.by', 'Sipho')->where('people', null));
        $this->post(route('sales.orders.fulfil', $order), ['payments' => []])->assertSessionHasErrors('fulfil'); // not before the yes
        $this->post(route('sales.online-orders.accept', $order))->assertRedirect(route('sales.orders.show', $order));
        $this->assertSame(['confirmed', 3.0], [$order->fresh()->status, (float) $this->level()->qty_reserved]);
        $this->post(route('sales.online-orders.accept', $order))->assertSessionHas('error'); // answered already
        $this->post(route('sales.orders.fulfil', $order), ['payments' => [['method' => 'account', 'amount' => 276]]])->assertSessionHasNoErrors();
        $this->assertSame(276.0, $this->customer->arBalance());
        $this->assertCount(0, app(StockLedgerService::class)->verifyIntegrity());

        $this->get(route('portal.orders.show', $order->id))->assertInertia(fn (Assert $p) => $p->where('order.status', 'invoiced')->has('order.invoice.id'));
        $this->get(route('portal.account'))->assertInertia(fn (Assert $p) => $p->where('owes', 276)->has('open', 1)->has('papers.data', 1));
        $this->get(route('portal.paper', ['invoice', $order->children()->first()->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.paper', ['statement', 0]))->assertOk();
    }

    public function test_what_is_not_on_the_shelf_is_ordered_in(): void
    {
        $this->logIn($this->sipho)->send(60);
        $order = SalesDocument::where('from_portal', true)->sole();
        $this->actingAs($this->owner)->post(route('sales.online-orders.accept', $order));
        $this->assertSame([10.0, 50.0], [(float) $order->lines()->sole()->qty_waiting, (float) $this->level()->qty_reserved]);
        $this->assertNotNull($order->fresh()->special);
        $this->get(route('inventory.reorder.index'))->assertInertia(fn (Assert $p) => $p->has('forCustomers', 1));
        $this->get(route('portal.orders.show', $order->id))->assertInertia(fn (Assert $p) => $p->where('order.status', 'coming'));
        app(SalesQuoteService::class)->cancelOrder($order->fresh());
        $this->assertSame(0.0, (float) $this->level()->qty_reserved);
    }

    public function test_no_and_taking_back_and_orders_that_cannot_be_sent(): void
    {
        $this->logIn($this->sipho)->send(1);
        $first = SalesDocument::where('from_portal', true)->sole();
        $this->actingAs($this->owner)->post(route('sales.online-orders.decline', $first), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('sales.online-orders.decline', $first), ['reason' => 'No longer made']);
        $this->get(route('portal.orders.show', $first->id))->assertInertia(fn (Assert $p) => $p->where('order.status', 'cancelled')->where('order.reason', 'No longer made'));

        $this->send(2);
        $second = SalesDocument::where('from_portal', true)->latest('id')->first();
        $this->post(route('portal.orders.take-back', $second->id))->assertSessionHas('success');
        $this->assertSame(['cancelled', 0.0], [$second->fresh()->status, (float) $this->level()->qty_reserved]);

        $before = SalesDocument::count();
        $this->send(2, ['total' => 100])->assertSessionHasErrors('order'); // the price on their screen is old
        $this->send(1.5, ['total' => 138])->assertSessionHasErrors('order'); // whole pieces
        $this->customer->update(['needs_order_number' => true]);
        Auth::forgetGuards(); // the next click reads the person again
        $this->send(2)->assertSessionHasErrors('order');
        $this->customer->update(['needs_order_number' => false, 'on_hold' => true]);
        Auth::forgetGuards();
        $this->send(2)->assertSessionHasErrors('order');
        $this->assertSame($before, SalesDocument::count());
    }

    public function test_one_customer_never_reaches_anything_of_another(): void
    {
        $foreign = $this->sale($this->north, 2, 'account');
        $this->logIn($this->access($this->rival, 'Rita', 'rita@rival.test'));
        $order = app(SalesQuoteService::class)->createOrder($this->customer, $this->north->id, [['part_id' => $this->part->id, 'qty' => 1]]);
        $this->get(route('portal.paper', ['invoice', $foreign->id]))->assertNotFound();
        $this->get(route('portal.orders.show', $order->id))->assertNotFound();
        $this->post(route('portal.orders.take-back', $order->id))->assertNotFound();
        $this->get(route('portal.orders'))->assertInertia(fn (Assert $p) => $p->has('orders.data', 0));
        $this->get(route('portal.account'))->assertInertia(fn (Assert $p) => $p->where('owes', 0)->has('papers.data', 0)->has('statement', 0));
    }

    public function test_a_portal_login_opens_no_screen_of_the_shop(): void
    {
        $this->logIn($this->sipho);
        $this->assertFalse(Auth::guard('web')->check());
        $open = [];
        foreach (Route::getRoutes()->getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! in_array('web', $r->gatherMiddleware(), true) || preg_match('/^(portal|platform|login|logout|password|storage|debugbar|ignition|welcome|papers|verify|brand|offline)(\.|$)/', $name) || ! in_array('GET', $r->methods(), true)) {
                continue;
            }
            $answer = $this->get('/'.ltrim(preg_replace('/\{\w+\??\}/', '1', $r->uri()), '/'));
            if ($answer->isOk()) {
                $open[] = $name ?: $r->uri();
            }
        }
        $this->assertSame([], $open);
        $page = $this->get(route('portal.parts'))->getContent();
        $this->assertStringNotContainsString('sales.invoices', $page); // not even the names of our screens
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk(); // and both can be used side by side
        $this->get(route('portal.parts'))->assertOk();
    }

    public function test_the_lock_and_everything_that_ends_access(): void
    {
        $try = fn (string $password) => $this->post(route('portal.enter'), ['login' => $this->sipho->login, 'password' => $password]);
        $most = (int) app(\App\Services\SettingsService::class)->get('security.max_failed_attempts');
        for ($i = 0; $i < $most; $i++) {
            $try('wrong');
        }
        $try('Garage-2026')->assertSessionHasErrors('login');
        $this->assertTrue(AuditLog::where('action', 'portal.locked')->exists());
        $this->travel(2)->hours();
        $try('Garage-2026')->assertRedirect(route('portal.parts'));

        $gone = function (callable $change, callable $back) {
            $this->travel(2)->seconds();
            $change();
            Auth::forgetGuards();
            $this->get(route('portal.orders'))->assertRedirect(route('portal.login'));
            $back();
            $this->travel(2)->minutes();
            $this->logIn($this->sipho->fresh());
        };
        $gone(fn () => $this->actingAs($this->owner)->post(route('sales.online-orders.people.off', $this->sipho)), fn () => $this->sipho->fresh()->update(['is_active' => true]));
        $gone(fn () => $this->customer->update(['is_active' => false]), fn () => $this->customer->update(['is_active' => true]));
        $gone(fn () => app(PortalAccounts::class)->link($this->sipho->fresh()), fn () => app(PortalAccounts::class)->choosePassword($this->sipho->fresh(), 'Garage-2026'));

        $this->setSetting('feature.sales.portal', false);
        $this->get(route('portal.parts'))->assertNotFound();
        $this->get(route('portal.login'))->assertNotFound();
        $this->setSetting('feature.sales.portal', true);
        app(ForgetCustomer::class)->forget($this->customer->fresh(), $this->owner->id);
        Auth::forgetGuards();
        $this->get(route('portal.parts'))->assertRedirect(route('portal.login'));
        $this->assertSame(0, PortalUser::count());
    }
}

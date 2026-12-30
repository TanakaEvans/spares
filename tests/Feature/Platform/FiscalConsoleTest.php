<?php

namespace Tests\Feature\Platform;

use App\Fiscal\FiscalConnect;
use App\Fiscal\Models\FiscalDevice;
use App\Models\Branch;
use App\Models\Company;
use App\Platform\Models\BusinessException;
use App\Services\CountryService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeZimra;
use Tests\Support\ConsoleLogin;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** Our view of the shops that are connected with a tax office (docs/tasks/23, 23.4). */
class FiscalConsoleTest extends TestCase
{
    use ConsoleLogin;
    use TwoShops;

    public function test_we_see_which_shop_needs_attention_and_decide_test_or_live(): void
    {
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        Mail::fake();
        $this->makeShops(false);
        Queue::fake();
        new FakeZimra;
        $this->assertFalse($this->alpha->within(fn () => app(FiscalConnect::class)->live()));
        BusinessException::create(['business_id' => $this->alpha->id, 'kind' => 'rule', 'key' => 'fiscal_live', 'value' => '1', 'reason' => 'Approved']);
        $this->assertTrue($this->alpha->within(fn () => app(FiscalConnect::class)->live()));
        $this->assertFalse($this->beta->within(fn () => app(FiscalConnect::class)->live()), 'only that shop');

        $serials = collect([$this->alpha, $this->beta])->map(fn ($b) => $b->within(fn () => app(FiscalConnect::class)->serial(Branch::first())));
        $this->assertCount(2, $serials->unique(), 'no two shops share a serial number');

        $this->alpha->within(function () {
            Company::query()->update(['country' => 'Zimbabwe']);
            app(CountryService::class)->forget();
            app(FiscalConnect::class)->connect(Branch::first(), 187, 'ABCD1234', 'SP-1', true)->update(['starts_on' => today()]);
            FiscalDevice::query()->update(['stopped_because' => 'Books are behind', 'config_at' => now()]);
        });
        $this->artisan('fiscal:work')->assertSuccessful();

        $this->asStaff($this->staff('support'))->get($this->console('fiscal'))->assertOk()->assertInertia(fn ($p) => $p->component('Fiscal', false)->has('shops', 1)
            ->where('shops.0.name', $this->alpha->name)->where('shops.0.status', 'fail')->where('shops.0.live', true)->where('shops.0.late', false)->where('shops.0.branches.0.words', 'Books are behind')->etc());
        $this->asStaff($this->staff('billing'))->get($this->console('fiscal'))->assertForbidden();
    }
}

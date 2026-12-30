<?php

namespace Tests\Feature\Fiscal;

use App\Fiscal\FiscalChecks;
use App\Fiscal\FiscalConnect;
use App\Fiscal\FiscalException;
use App\Fiscal\FiscalSale;
use App\Fiscal\FiscalService;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Zimbabwe\FdmsException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\Till;
use App\Models\User;
use App\Services\CountryService;
use App\Services\FeatureService;
use App\Services\Health\HealthCheckRunner;
use App\Services\MyDataExport;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeZimra;
use Tests\TestCase;

class FiscalConnectTest extends TestCase
{
    use RefreshDatabase;

    private FakeZimra $zimra;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 08:00:00');
        Queue::fake();
        $this->zimra = new FakeZimra;
        $this->branch = Branch::factory()->create(['company_id' => Company::factory()]);
        $this->zimbabwe();
    }

    private function sell(string $no): void
    {
        DB::transaction(fn () => app(FiscalService::class)->seal($this->branch->id, new FiscalSale($no, 'USD', [['name' => 'Filter', 'hs' => '84212300', 'qty' => 2, 'total' => 23.1, 'vat' => 15.5]], [['type' => 'Card', 'amount' => 23.1]])));
    }

    private function health(): array
    {
        return collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->filter(fn ($c) => str_starts_with($c['key'], 'fiscal'))->values()->all();
    }

    public function test_a_branch_is_connected_with_two_numbers_and_the_every_minute_work_sends_its_sales(): void
    {
        $connect = app(FiscalConnect::class);
        $this->assertSame([], $this->health());
        try {
            $connect->whoIs(187, 'WRONG000', 'SP-1');
            $this->fail('A wrong key should be refused.');
        } catch (FdmsException $e) {
            $this->assertStringContainsString('activation key', $e->userMessage());
        }
        $this->assertSame(['Harare Spares', 'Harare, Kaguvi Street, 12'], array_values(array_intersect_key($connect->whoIs(187, 'ABCD1234', 'SP-1'), ['name' => 1, 'address' => 1])));
        $device = $connect->connect($this->branch, 187, 'ABCD1234', 'SP-1');
        $this->assertSame(['2028-01-01', 24], [$device->certificate_until->toDateString(), $device->config['taxPayerDayMaxHrs']]);

        $this->sell('A-1');
        $this->assertSame(0, $device->receipts()->count(), 'no first day chosen yet');
        $connect->startOn($device, today());
        $this->sell('A-2');
        $this->assertSame('1 receipt waits to be sent.', $this->health()[0]['message']);
        $this->artisan('fiscal:work')->assertSuccessful();
        $this->assertSame([1, []], [count($this->zimra->receipts), $this->zimra->red]);
        $this->assertSame('ok', $this->health()[0]['status']);

        Carbon::setTestNow('2026-12-23 07:45:00'); // a quiet day is closed before it is too long
        $this->artisan('fiscal:work')->assertSuccessful();
        $this->assertSame('FiscalDayClosed', $this->zimra->status);
        $this->expectException(FiscalException::class);
        $connect->startOn($device->refresh(), today()->addWeek());
    }

    public function test_the_certificate_renews_itself_with_the_same_key(): void
    {
        $device = app(FiscalConnect::class)->connect($this->branch, 187, 'ABCD1234', 'SP-1');
        app(FiscalConnect::class)->startOn($device, today());
        $old = $device->certificate;
        Carbon::setTestNow('2027-12-10 08:00:00');
        $this->sell('B-1');
        $this->artisan('fiscal:work')->assertSuccessful();
        $this->assertContains('IssueCertificate', $this->zimra->heard);
        $this->assertNotSame($old, FiscalDevice::first()->certificate);
        $this->assertSame([1, []], [count($this->zimra->receipts), $this->zimra->red]);
    }

    public function test_the_secret_key_is_not_in_my_data(): void
    {
        app(FiscalConnect::class)->connect($this->branch, 187, 'ABCD1234', 'SP-1');
        $zip = new \ZipArchive;
        $path = app(MyDataExport::class)->build();
        $zip->open($path);
        $text = $zip->getFromName('lists/fiscal_devices.csv');
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('device_no', $text);
        $this->assertStringNotContainsString('private_key', $text);
        $this->assertStringNotContainsString('CERTIFICATE', $text);
    }

    private function boss(): User
    {
        $boss = User::factory()->create(['password_changed_at' => now()]);
        $boss->roles()->attach(Role::firstOrCreate(['name' => 'Superuser'], ['description' => 'All']));

        return $boss;
    }

    private function zimbabwe(): void
    {
        Company::query()->update(['country' => 'Zimbabwe', 'tax_number' => '2000123456', 'vat_number' => '220123456']);
        app(CountryService::class)->forget();
        (new CurrencySeeder)->run();
    }

    public function test_the_owner_connects_a_branch_in_five_steps(): void
    {
        $this->actingAs($this->boss());
        $typed = ['branch_id' => $this->branch->id, 'device_no' => 187, 'activation_key' => 'abcd1234'];
        $page = fn () => $this->get(route('my-business.fiscal'))->assertOk();
        $page()->assertInertia(fn ($p) => $p->component('MyBusiness/Fiscal')->where('device', null)->where('live', false)->where('office', 'ZIMRA')->etc());
        $this->postJson(route('my-business.fiscal.who'), ['activation_key' => 'WRONG000'] + $typed)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'activation key'));
        $this->postJson(route('my-business.fiscal.who'), $typed)->assertOk()->assertJson(['name' => 'Harare Spares', 'tin' => '2000123456']);
        $this->assertSame(0, FiscalDevice::count(), 'asking stores nothing');

        $this->post(route('my-business.fiscal.connect'), $typed)->assertSessionHas('success');
        $device = FiscalDevice::first();
        $this->assertStringStartsWith('SP-', $device->serial_no);
        $this->get(route('my-business.fiscal.sample', ['branch_id' => $this->branch->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame([0, 0], [$device->receipts()->count(), $device->refresh()->last_global_no], 'a sample uses no number');

        // A till without internet is in the way; after it is stopped the day can be chosen.
        $till = Till::create(['branch_id' => $this->branch->id, 'name' => 'Counter', 'code' => 'T1', 'secret' => 'x', 'registered_by' => auth()->id()]);
        $start = ['branch_id' => $this->branch->id, 'starts_on' => '2026-12-22'];
        $this->post(route('my-business.fiscal.start'), $start)->assertSessionHas('error');
        $till->update(['is_active' => false]);
        $this->post(route('my-business.fiscal.start'), $start)->assertSessionHas('success');
        $this->sell('A-1');
        $page()->assertInertia(fn ($p) => $p->where('device.counts', true)->where('device.waiting', 1)->where('days.0.receipts', 1)->etc());
        $this->post(route('my-business.fiscal.retry'), ['branch_id' => $this->branch->id])->assertSessionHas('success');
        $this->assertCount(1, $this->zimra->receipts);
        $this->assertStringNotContainsString('PRIVATE KEY', $page()->getContent());
        $this->assertCount(1, app(FeatureService::class)->unfinished('money.fiscal'));
    }

    public function test_what_does_not_agree_with_zimra_must_be_put_right_first(): void
    {
        $this->setSetting('feature.money.vat', false);
        $device = app(FiscalConnect::class)->connect($this->branch, 187, 'ABCD1234', 'SP-1');
        $wrong = collect(app(FiscalChecks::class)->of($device))->where('ok', false)->where('must', true)->pluck('label')->all();
        $this->assertSame(['Registered for VAT'], $wrong);
        $this->expectException(FiscalException::class);
        app(FiscalConnect::class)->startOn($device, today());
    }

    public function test_books_that_are_behind_go_on_only_when_zimra_agrees(): void
    {
        $this->actingAs($this->boss());
        $device = app(FiscalConnect::class)->connect($this->branch, 187, 'ABCD1234', 'SP-1');
        $device->update(['starts_on' => today(), 'stopped_because' => 'Behind']);
        $this->zimra->receipts = [['receiptGlobalNo' => 7]];
        $this->post(route('my-business.fiscal.retry'), ['branch_id' => $this->branch->id]);
        $this->assertNotNull($device->refresh()->stopped_because);
        $this->zimra->receipts = [];
        $this->post(route('my-business.fiscal.retry'), ['branch_id' => $this->branch->id])->assertSessionHas('success');
        $this->assertNull($device->refresh()->stopped_because);
    }

    public function test_from_test_to_live_begins_again_at_one(): void
    {
        $connect = app(FiscalConnect::class);
        $connect->connect($this->branch, 187, 'ABCD1234', 'SP-1')->update(['starts_on' => today()]);
        $this->sell('T-1');
        try {
            $connect->connect($this->branch, 187, 'WRONG000', 'SP-1', true);
            $this->fail('A wrong key should be refused.');
        } catch (FdmsException) {
            $this->assertSame(1, FiscalDevice::first()->receipts()->count(), 'the test goes on until the live office says yes');
        }
        [$this->zimra->public, $this->zimra->receipts, $this->zimra->dayNo] = [null, [], 0]; // the live office
        $live = $connect->connect($this->branch, 187, 'ABCD1234', 'SP-1', true);
        $this->assertSame([1, 0, true, null], [FiscalDevice::count(), $live->receipts()->count(), $live->live, $live->starts_on]);
    }

    public function test_the_switch_is_only_for_a_country_with_fiscal_receipts(): void
    {
        $features = app(FeatureService::class);
        Company::query()->update(['country' => 'South Africa']);
        app(CountryService::class)->forget();
        $this->assertFalse($features->enabled('money.fiscal'));
        $this->zimbabwe();
        $this->assertTrue($features->enabled('money.fiscal'));
    }
}

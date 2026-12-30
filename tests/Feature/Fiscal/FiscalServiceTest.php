<?php

namespace Tests\Feature\Fiscal;

use App\Fiscal\FiscalException;
use App\Fiscal\FiscalSale;
use App\Fiscal\FiscalService;
use App\Fiscal\Models\FiscalDevice;
use App\Fiscal\Models\FiscalReceipt;
use App\Fiscal\Zimbabwe\DeviceKey;
use App\Models\Branch;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeZimra;
use Tests\TestCase;

class FiscalServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakeZimra $zimra;

    private FiscalDevice $device;

    private FiscalService $fiscal;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 08:00:00');
        Queue::fake(); // the tests say themselves when it sends
        $key = DeviceKey::make();
        $this->zimra = new FakeZimra(openssl_pkey_get_details(openssl_csr_get_public_key($key->request('SP-1', 187)))['key']);
        $branch = Branch::factory()->create(['company_id' => Company::factory()]);
        $this->device = FiscalDevice::create(['branch_id' => $branch->id, 'country' => 'ZW', 'device_no' => 187, 'serial_no' => 'SP-1', 'private_key' => $key->pem(), 'certificate' => 'CERT', 'starts_on' => '2026-12-22']);
        $this->fiscal = app(FiscalService::class);
        $this->work(); // fetches the settings
    }

    private function work(): void
    {
        $this->fiscal->work($this->device->refresh(), true);
    }

    private function sell(array $lines = [[1, 115.5, 15.5]], array $more = []): ?FiscalReceipt
    {
        $lines = array_map(fn ($l) => ['name' => 'Brake pads', 'hs' => '87083010', 'qty' => $l[0], 'total' => $l[1], 'vat' => $l[2]], $lines);
        $sale = new FiscalSale(...$more + ['invoiceNo' => 'INV-'.++$this->number, 'currency' => 'USD', 'lines' => $lines, 'payments' => [['type' => 'Cash', 'amount' => array_sum(array_column($lines, 'total'))]]]);

        return DB::transaction(fn () => $this->fiscal->seal($this->device->branch_id, $sale));
    }

    private function refuses(string $words, callable $what): void
    {
        $last = $this->device->refresh()->last_global_no;
        try {
            $what();
            $this->fail("Should be refused: {$words}");
        } catch (FiscalException $e) {
            $this->assertStringContainsString($words, $e->userMessage());
        }
        $this->assertSame($last, $this->device->refresh()->last_global_no, 'a refused sale uses no number');
    }

    public function test_a_day_of_sales_and_returns_is_taken_and_closed_by_zimra(): void
    {
        $first = $this->sell([[3, 10, 15.5], [2.5, 99.99, 15.5], [1, 5, 0], [1, 7.35, null], [1, -2, 15.5]]);
        $this->assertStringStartsWith('https://fdmstest.zimra.co.zw/000000018722122026', $first->qr_url);
        $this->sell([[1, 20, 15.5]], ['payments' => [['type' => 'Cash', 'amount' => 5], ['type' => 'MobileWallet', 'amount' => 15]], 'buyer' => ['name' => 'Farm Ltd', 'tin' => '2000999999']]);
        $back = $this->sell([[1, 33.33, 15.5]], ['original' => $first, 'note' => 'Wrong part']);
        $this->assertSame(['CreditNote', '-33.33'], [$back->type, $back->total]);
        $this->assertSame([], $this->zimra->receipts, 'nothing waited for ZIMRA');

        $this->work();
        $this->assertSame([[], 3, 0], [$this->zimra->red, count($this->zimra->receipts), FiscalReceipt::whereNull('sent_at')->count()]);
        $this->fiscal->closeDay($this->device);
        $this->work();
        $this->assertSame(['FiscalDayClosed', 1], [$this->zimra->status, $this->zimra->dayNo]);
        $this->assertNull($this->device->refresh()->problem);

        $next = $this->sell();
        $this->work();
        $this->assertSame([1, 4, 2, []], [$next->counter, $next->global_no, $this->zimra->dayNo, $this->zimra->red], 'a new day counts from one, the device goes on');
    }

    public function test_without_a_line_selling_goes_on_over_two_days_and_everything_arrives_once_in_order(): void
    {
        $this->zimra->line = false;
        $this->sell();
        $this->sell();
        $this->work();
        $this->assertNull($this->device->refresh()->problem, 'no line is not a problem for the shop');
        $this->assertTrue($this->device->next_try_at->isFuture());
        Carbon::setTestNow('2026-12-23 08:30:00'); // more than the longest day
        $this->sell();
        $this->assertSame([1, 2], $this->device->days()->pluck('day_no')->all());

        $this->zimra->line = true;
        $this->zimra->loseAnswerOf = 'OpenDay';
        $this->work();
        $this->zimra->loseAnswerOf = 'SubmitReceipt';
        $this->work();
        $this->zimra->loseAnswerOf = 'CloseDay';
        $this->work();
        $this->work();
        $this->assertSame([1, 2, 3], array_column($this->zimra->receipts, 'receiptGlobalNo'));
        $this->assertSame([[], 2, 'FiscalDayOpened'], [$this->zimra->red, $this->zimra->dayNo, $this->zimra->status]);
    }

    public function test_what_zimra_would_mark_red_is_refused_before_it_is_sold(): void
    {
        $sale = $this->sell([[1, 100, 15.5]]);
        $this->refuses('HS code', fn () => $this->sell(more: ['lines' => [['name' => 'Oil', 'hs' => '27', 'qty' => 1, 'total' => 9, 'vat' => 15.5]]]));
        $this->refuses('HS code of 8 digits', fn () => $this->sell(more: ['lines' => [['name' => 'Oil', 'hs' => '2710', 'qty' => 1, 'total' => 9, 'vat' => 0]]]));
        $this->refuses('15% is not a rate', fn () => $this->sell([[1, 10, 15]]));
        $this->refuses('paid is not the same', fn () => $this->sell(more: ['payments' => [['type' => 'Cash', 'amount' => 1]]]));
        $this->refuses('TIN of 10 digits', fn () => $this->sell(more: ['buyer' => ['name' => 'A', 'tin' => '12']]));
        $this->refuses('nothing to pay', fn () => $this->sell([[1, 0, 15.5]], ['payments' => []]));
        $this->refuses('must be in USD', fn () => $this->sell([[1, 10, 15.5]], ['original' => $sale, 'currency' => 'ZWG']));
        $this->refuses('was not on the sale', fn () => $this->sell([[1, 10, 0]], ['original' => $sale]));
        $this->sell([[1, 60, 15.5]], ['original' => $sale]);
        $this->refuses('More would be given back', fn () => $this->sell([[1, 40.01, 15.5]], ['original' => $sale]));
        $this->sell([[1, 40, 15.5]], ['original' => $sale]);
        $this->work();
        $this->assertSame([[], 3], [$this->zimra->red, count($this->zimra->receipts)]);
        Carbon::setTestNow('2027-12-23 09:00:00');
        $this->refuses('12 months', fn () => $this->sell([[1, 1, 15.5]], ['original' => $sale]));
    }

    public function test_a_return_after_a_new_rate_goes_back_at_the_old_rate(): void
    {
        $sale = $this->sell([[1, 115.5, 15.5]]);
        $this->zimra->taxes[] = ['taxID' => 5, 'taxPercent' => 17, 'taxName' => 'Standard', 'taxValidFrom' => '2027-01-01T00:00:00'];
        $this->zimra->taxes[3]['taxValidTill'] = '2026-12-31T00:00:00';
        Carbon::setTestNow('2027-01-02 09:00:00');
        $this->work();
        $this->refuses('15.5% is not a rate', fn () => $this->sell());
        $this->sell([[1, 117, 17]]);
        $this->assertSame(-15.5, $this->sell([[1, 115.5, 15.5]], ['original' => $sale])->message['receiptTaxes'][0]['taxAmount']);
        $this->work();
        $this->work();
        $this->assertSame([[], 3], [$this->zimra->red, count($this->zimra->receipts)]);
    }

    public function test_books_from_a_backup_do_not_sell_with_numbers_that_zimra_has(): void
    {
        $this->sell();
        $this->sell();
        $this->work();
        DB::table('fiscal_receipts')->where('global_no', 2)->delete();
        $this->device->update(['last_global_no' => 1, 'config_at' => null]);
        $this->work();
        $this->refuses('put back from a backup', fn () => $this->sell());
        $this->assertCount(2, $this->zimra->receipts);
    }

    public function test_a_day_that_zimra_does_not_close_is_shown_and_sent_again_and_the_next_day_waits(): void
    {
        $this->sell();
        $this->fiscal->closeDay($this->device);
        $day = $this->device->days()->first();
        $right = $day->closing;
        $day->update(['closing' => array_replace_recursive($right, ['counters' => [['fiscalCounterValue' => 1]]])]);
        $this->sell();
        $this->work();
        $this->assertStringContainsString('did not close day 1: its totals', $this->device->refresh()->problem);
        $this->assertCount(1, $this->zimra->receipts, 'the next day waits');
        $day->refresh()->update(['closing' => $right]);
        $this->work();
        $this->assertSame([null, 2, 2], [$this->device->refresh()->problem, $this->zimra->dayNo, count($this->zimra->receipts)]);
    }

    public function test_it_keeps_out_of_the_way_and_keeps_its_secrets(): void
    {
        $this->assertNull(DB::transaction(fn () => $this->fiscal->seal(999, new FiscalSale('X', 'USD', [], []))), 'a branch without a device');
        $this->device->update(['starts_on' => '2026-12-23']);
        $this->assertNull($this->sell(), 'not before its first day');
        $this->assertArrayNotHasKey('private_key', $this->device->refresh()->toArray());
        $this->assertStringNotContainsString('PRIVATE', DB::table('fiscal_devices')->value('private_key'));

        $this->device->update(['starts_on' => '2026-12-22']);
        $receipt = $this->sell();
        $this->expectException(\LogicException::class);
        $receipt->update(['total' => 1]);
    }
}

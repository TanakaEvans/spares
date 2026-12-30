<?php

namespace Tests\Feature\Fiscal;

use App\Fiscal\Zimbabwe\Counters;
use App\Fiscal\Zimbabwe\DeviceKey;
use App\Fiscal\Zimbabwe\FdmsClient;
use App\Fiscal\Zimbabwe\FdmsException;
use App\Fiscal\Zimbabwe\Seal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FdmsClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function files(): int
    {
        return count(glob(sys_get_temp_dir().'/fd*') ?: []);
    }

    public function test_connecting_sends_what_is_in_the_letter_to_the_test_environment(): void
    {
        Http::fake(['*' => Http::response(['certificate' => 'CERT', 'operationID' => '1'])]);
        $this->assertSame('CERT', (new FdmsClient(187))->register('ABCD1234', 'CSR'));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://fdmsapitest.zimra.co.zw/') && str_contains($r->url(), '/187/') && $r['activationKey'] === 'ABCD1234'
            && $r['certificateRequest'] === 'CSR' && $r->hasHeader('DeviceModelName') && $r->hasHeader('DeviceModelVersionNo'));
    }

    public function test_the_key_is_not_left_on_disk_whatever_happens(): void
    {
        $before = $this->files();
        Http::fake(['*/GetStatus' => Http::response(['fiscalDayStatus' => 'FiscalDayClosed']), '*/GetConfig' => fn () => throw new ConnectionException('no line')]);
        $client = new FdmsClient(187, true, 'CERT', DeviceKey::make());
        $this->assertSame('FiscalDayClosed', $client->status()['fiscalDayStatus']);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://fdmsapi.zimra.co.zw/'));
        try {
            $client->config();
            $this->fail('No line should be an error.');
        } catch (FdmsException $e) {
            $this->assertTrue($e->canRetry);
        }
        $this->assertSame($before, $this->files());
    }

    public function test_a_refusal_is_said_in_plain_words_and_only_a_broken_line_is_tried_again(): void
    {
        foreach ([[422, 'DEV02', false, 'activation key'], [500, null, true, 'try again'], [502, null, true, 'try again'], [422, 'RCPT01', false, 'RCPT01']] as [$status, $code, $again, $words]) {
            Http::swap(new Factory);
            Http::fake(['*' => Http::response(['title' => 'x', 'errorCode' => $code], $status)]);
            try {
                (new FdmsClient(187))->verify('ABCD1234', 'SP-1');
                $this->fail("{$status} should be an error.");
            } catch (FdmsException $e) {
                $this->assertSame([$again, $code], [$e->canRetry, $e->errorCode]);
                $this->assertStringContainsString($words, $e->userMessage());
            }
        }
    }

    public function test_the_day_is_the_sum_of_its_receipts(): void
    {
        $receipt = fn (string $type, float $tax, float $sales, string $money) => ['receiptType' => $type, 'receiptCurrency' => 'USD',
            'receiptTaxes' => [['taxID' => 3, 'taxPercent' => 15.5, 'taxAmount' => $tax, 'salesAmountWithTax' => $sales]], 'receiptPayments' => [['moneyTypeCode' => $money, 'paymentAmount' => $sales]]];
        $day = new Counters;
        $day->add($receipt('FiscalInvoice', 0.10, 0.70, 'Cash'));
        $day->add($receipt('FiscalInvoice', 0.20, 0.10, 'Cash'));
        $day->add($receipt('CreditNote', -0.10, -0.80, 'Cash'));
        $this->assertSame('1220'.'26-12-22SALEBYTAXUSD15.5080SALETAXBYTAXUSD15.5030CREDITNOTEBYTAXUSD15.50-80CREDITNOTETAXBYTAXUSD15.50-10', Seal::dayLine(1, 2, '2026-12-22', $day->rows()));
        $this->assertCount(4, $day->message(), 'cash came to nothing and is not sent');
        $this->assertSame(['fiscalCounterType' => 'SaleByTax', 'fiscalCounterCurrency' => 'USD', 'fiscalCounterTaxPercent' => 15.5, 'fiscalCounterTaxID' => 3, 'fiscalCounterValue' => 0.8], $day->message()[0]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** The business can take everything with it, and a person can ask to be forgotten. */
class MyDataTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    public function test_the_download_holds_every_list_and_no_secrets(): void
    {
        Customer::create(['customer_number' => 'C-10', 'type' => 'individual', 'name' => '=HYPERLINK("x")', 'phone' => '+27 76 472 3635', 'payment_terms_days' => 0, 'credit_limit' => 0]);
        $invoice = $this->sale($this->north, 1);
        $res = $this->actingAs($this->owner)->post(route('my-business.data.download'))->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($res->baseResponse->getFile()->getPathname()));
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
        $this->assertTrue($names->contains('READ ME.txt') && $names->contains('lists/customers.csv') && $names->contains('lists/journal_lines.csv') && $names->contains('lists/people.csv'));
        $this->assertStringContainsString($invoice->document_number, $zip->getFromName('lists/invoices_quotes_orders_credit_notes.csv'));
        $this->assertStringContainsString("'=HYPERLINK", $zip->getFromName('lists/customers.csv'));
        $this->assertStringContainsString(',"+27 76 472 3635"', $zip->getFromName('lists/customers.csv'));
        $people = $zip->getFromName('lists/people.csv');
        $this->assertStringNotContainsString('password', strtok($people, "\n") === false ? '' : preg_replace('/password_(changed|expires)_at/', '', strtok($people, "\n")));
        $this->assertStringNotContainsString($this->owner->password, $people);
        $zip->close();
        @unlink($res->baseResponse->getFile()->getPathname());
        $this->get(route('my-business.data'))->assertOk()->assertInertia(fn ($p) => $p->has('before', 1));
    }

    public function test_only_the_owner_can_download_everything(): void
    {
        $this->actingAs($this->person('Manager'))->post(route('my-business.data.download'))->assertForbidden();
    }

    public function test_a_customer_with_invoices_keeps_only_the_name(): void
    {
        $this->sale($this->north, 1);
        $this->actingAs($this->owner)->post(route('customers.forget', $this->customer))->assertSessionHas('success');
        $now = $this->customer->fresh();
        $this->assertSame('Account Customer', $now->name);
        $this->assertNull($now->phone);
        $this->assertNull($now->address);
        $this->assertSame(0, \DB::table('audit_logs')->where('after', 'like', '%Secret Street%')->orWhere('before', 'like', '%Secret Street%')->count());
    }

    public function test_a_customer_who_owes_money_stays_and_one_without_invoices_goes(): void
    {
        $this->sale($this->north, 1, 'account');
        $this->actingAs($this->owner)->post(route('customers.forget', $this->customer));
        $this->assertSame('0821112222', $this->customer->fresh()->phone);

        $new = Customer::create(['customer_number' => 'C-11', 'type' => 'individual', 'name' => 'Private Person', 'phone' => '083', 'payment_terms_days' => 0, 'credit_limit' => 0]);
        $this->post(route('customers.forget', $new));
        $this->assertStringNotContainsString('Private', $new->fresh()->name);
    }
}

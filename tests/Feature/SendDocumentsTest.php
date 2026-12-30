<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Models\CustomerNote;
use App\Models\DocumentSend;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Services\ForgetCustomer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/02-sales-pos/2.14-send-documents.md */
class SendDocumentsTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice { setUp as office; }

    protected function setUp(): void
    {
        $this->office();
        Mail::fake();
        Http::preventStrayRequests(); // nothing leaves the server by itself
        $this->setSetting('comms.links_outside', true);
        $this->customer->update(['phone' => '082 555 0101', 'email' => 'buyer@example.com']);
    }

    private function whatsapp(SalesDocument $doc, string $to = '082 555 0101', string $text = 'Here it is'): string
    {
        return $this->postJson(route('documents.send.store', ['invoice', $doc->id]), ['channel' => 'whatsapp', 'to' => $to, 'text' => $text])->assertOk()->json('whatsapp');
    }

    public function test_the_message_is_ready_and_the_link_opens_only_this_paper(): void
    {
        $sale = $this->sale($this->north, 1, 'account');
        $this->actingAs($this->owner);
        $ready = $this->getJson(route('documents.send.prepare', ['invoice', $sale->id]))->assertOk()->json();
        $this->assertStringContainsString($sale->document_number, $ready['text']);
        $this->assertStringContainsString("Good day {$this->customer->name},", $ready['text']);
        $this->assertStringContainsString('Still to pay:', $ready['text']);
        $this->assertStringNotContainsString('{', $ready['text']);
        $this->assertSame(['082 555 0101', 'buyer@example.com', true], [$ready['phone'], $ready['email'], $ready['links']]);

        $link = $this->whatsapp($sale);
        $this->assertStringStartsWith('https://wa.me/27825550101?text=Here%20it%20is', $link);
        $send = DocumentSend::sole();
        $this->assertStringContainsString(rawurlencode(route('papers.show', $send->token)), $link);
        $this->assertSame("Invoice {$sale->document_number} sent", CustomerNote::where('customer_id', $this->customer->id)->sole()->subject);
        Mail::assertNothingOutgoing();

        // The customer: no login.
        Auth::logout();
        $this->get(route('papers.show', $send->token))->assertOk()->assertSee($sale->document_number)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertNull($send->refresh()->opened_at); // WhatsApp looks at this page for its preview
        $this->get(route('papers.pdf', $send->token))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('papers.pdf', $send->token))->assertOk();
        $this->assertSame(2, $send->refresh()->times_opened);
        $this->assertNotNull($send->opened_at);

        // Any other address opens nothing.
        $other = $send->token[0] === 'a' ? 'b'.substr($send->token, 1) : 'a'.substr($send->token, 1);
        $this->get(route('papers.show', $other))->assertStatus(410)->assertDontSee($sale->document_number);
        $this->get(route('papers.pdf', $other))->assertStatus(410);
        $this->get('/paper/1')->assertNotFound();
        $this->getJson(route('documents.send.prepare', ['invoice', $sale->id]))->assertUnauthorized();
    }

    public function test_a_link_stops(): void
    {
        $sale = $this->sale($this->north, 1, 'account');
        $this->actingAs($this->owner);
        $this->whatsapp($sale);
        $first = DocumentSend::sole();
        $this->travel(31)->days();
        $this->get(route('papers.pdf', $first->token))->assertStatus(410);
        $this->travelBack();
        $token = $first->token;
        $this->deleteJson(route('documents.send.stop', $first))->assertOk();
        $this->get(route('papers.pdf', $token))->assertStatus(410);

        // A person who wants to be forgotten: what we sent goes, and so do the links.
        $this->customer->update(['credit_limit' => 0]);
        $quiet = $this->customer->replicate()->fill(['customer_number' => 'C-Q', 'name' => 'Quiet']);
        $quiet->save();
        $this->postJson(route('documents.send.store', ['statement', $quiet->id]), ['channel' => 'whatsapp', 'to' => '0825550101', 'text' => 'Yours'])->assertOk();
        $token = DocumentSend::latest('id')->value('token');
        $this->get(route('papers.pdf', $token))->assertOk();
        app(ForgetCustomer::class)->forget($quiet, $this->owner->id);
        $this->get(route('papers.pdf', $token))->assertStatus(410);
        $this->assertSame(0, DocumentSend::where('customer_id', $quiet->id)->count());
    }

    public function test_email_takes_the_paper_along(): void
    {
        $sale = $this->sale($this->north, 1, 'account');
        $to = route('documents.send.store', ['invoice', $sale->id]);
        $this->actingAs($this->owner)->postJson($to, ['channel' => 'email', 'to' => 'nobody', 'text' => 'x'])->assertUnprocessable();
        Mail::assertNothingOutgoing();
        $this->postJson($to, ['channel' => 'email', 'to' => 'buyer@example.com', 'text' => 'Here it is'])->assertOk()->assertJson(['whatsapp' => null]);
        Mail::assertQueued(DocumentMail::class, fn ($m) => $m->hasTo('buyer@example.com') && $m->pdfFilename === "{$sale->document_number}.pdf" && str_starts_with(base64_decode($m->pdfBase64), '%PDF') && $m->bodyText === 'Here it is');
        $this->assertNull(DocumentSend::sole()->token);
        $this->postJson($to, ['channel' => 'whatsapp', 'to' => '12', 'text' => 'x'])->assertUnprocessable();
        $this->postJson($to, ['channel' => 'whatsapp', 'text' => 'x'])->assertUnprocessable();
        $this->assertSame(1, DocumentSend::count());
    }

    public function test_of_a_stranger_only_the_end_of_the_number_is_kept(): void
    {
        $sale = $this->sale($this->north, 1);
        $sale->update(['customer_id' => \App\Models\Customer::where('is_walk_in', true)->value('id')]);
        $this->actingAs($this->owner);
        $ready = $this->getJson(route('documents.send.prepare', ['invoice', $sale->id]))->json();
        $this->assertStringStartsWith('Good day, here is invoice', $ready['text']);
        $this->assertNull($ready['phone']);
        $this->whatsapp($sale, '0825550199');
        $this->assertSame('…0199', DocumentSend::sole()->sent_to);
        $this->assertSame(0, CustomerNote::count());
    }

    public function test_an_order_goes_to_the_supplier_and_a_draft_does_not(): void
    {
        $supplier = Supplier::create(['supplier_number' => 'S-1', 'name' => 'Midas', 'phone' => '0115550100', 'is_active' => true]);
        $order = PurchaseOrder::create(['po_number' => 'PO-1', 'supplier_id' => $supplier->id, 'branch_id' => $this->north->id, 'status' => 'draft', 'order_date' => today(), 'currency_id' => app(\App\Services\CurrencyService::class)->base()->id, 'exchange_rate' => 1, 'created_by' => $this->owner->id]);
        $this->actingAs($this->owner)->getJson(route('documents.send.prepare', ['order', $order->id]))->assertNotFound();
        $order->update(['status' => 'sent']);
        $this->assertStringContainsString('PO-1', $this->getJson(route('documents.send.prepare', ['order', $order->id]))->assertOk()->json('text'));
        $this->postJson(route('documents.send.store', ['order', $order->id]), ['channel' => 'copy', 'text' => 'Our order'])->assertOk()->assertJson(['whatsapp' => null]);
        $this->get(route('papers.pdf', DocumentSend::sole()->token))->assertOk();
        $this->get(route('suppliers.show', $supplier))->assertInertia(fn ($p) => $p->has('sends', 1)->where('sends.0.number', 'PO-1')->missing('sends.0.token'));
        $this->getJson(route('documents.send.prepare', ['secret', 1]))->assertNotFound();
    }

    public function test_who_may_send_what(): void
    {
        $sale = $this->sale($this->north, 1, 'account');
        $south = $this->sale($this->south, 1, 'account');
        $cashier = $this->person("Cashier", $this->north);
        $this->actingAs($cashier);
        $this->getJson(route('documents.send.prepare', ['invoice', $sale->id]))->assertOk();
        $this->getJson(route('documents.send.prepare', ['invoice', $south->id]))->assertForbidden(); // another branch
        $this->getJson(route('documents.send.prepare', ['order', 1]))->assertForbidden();
        $this->getJson(route('documents.send.prepare', ['estimate', 1]))->assertForbidden();
        $this->getJson(route('documents.send.prepare', ['quote', $sale->id]))->assertNotFound(); // an invoice is not a quote

        $this->setSetting('feature.sales.send_documents', false);
        $this->getJson(route('documents.send.prepare', ['invoice', $sale->id]))->assertForbidden();
    }

    public function test_a_server_nobody_can_reach_gives_no_link(): void
    {
        if (tenant()) {
            $this->markTestSkipped('A hosted shop can always be reached.');
        }
        $this->setSetting('comms.links_outside', false);
        $sale = $this->sale($this->north, 1, 'account');
        $this->actingAs($this->owner);
        $this->assertFalse($this->getJson(route('documents.send.prepare', ['invoice', $sale->id]))->json('links'));
        $this->assertStringEndsWith('?text=Here%20it%20is', $this->whatsapp($sale));
        $this->assertNull(DocumentSend::sole()->token);
    }
}

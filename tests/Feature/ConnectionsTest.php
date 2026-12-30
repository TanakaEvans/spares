<?php

namespace Tests\Feature;

use App\Connections\FileJobs;
use App\Connections\Messages;
use App\Connections\Reach;
use App\Exceptions\ConnectionRefusedException;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\DataImport;
use App\Models\FileJob;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\SalesDocument;
use App\Models\StockLevel;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Health\HealthCheckRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Phase 18.6: keys for other programs, messages to them, and files on a schedule (10.16). */
class ConnectionsTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function key(array $scopes, array $more = []): array
    {
        [$key, $text] = ApiKey::make($more + ['name' => 'Webshop', 'scopes' => $scopes, 'user_id' => $this->owner->id, 'per_minute' => 100]);

        return [$key, ['Authorization' => "Bearer {$text}"]];
    }

    private function garage(array $more = []): Customer
    {
        return Customer::create($more + ['customer_number' => 'C-900', 'name' => 'Garage', 'type' => 'business', 'credit_limit' => 5000, 'payment_terms_days' => 30, 'is_active' => true]);
    }

    /** As another program: nobody is signed in. */
    private function api(string $method, string $path, array $head = [], array $body = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, "/api/v1/{$path}", $body, $head);
    }

    public function test_a_key_does_what_it_may_and_nothing_else(): void
    {
        $this->api('GET', 'parts')->assertStatus(401)->assertJsonPath('error.code', 'no_key');
        $this->api('GET', 'parts', ['Authorization' => 'Bearer sp_wrong'])->assertStatus(401);
        [$key, $head] = $this->key(['parts.read', 'customers.write']);
        $this->api('GET', 'parts', $head)->assertOk()->assertJsonPath('data.0.number', $this->part->part_number)->assertHeader('X-RateLimit-Remaining', '99');
        $this->assertStringNotContainsString('cost', $this->api('GET', 'parts', $head)->getContent());
        foreach (['stock', 'prices', 'customers', 'orders', 'invoices', 'payments'] as $what) {
            $this->api('GET', $what, $head)->assertStatus(403)->assertJsonPath('error.code', 'not_allowed');
        }
        $this->api('POST', 'orders', $head + ['Idempotency-Key' => 'a'])->assertStatus(403);
        $this->api('GET', 'nothing', $head)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
        $this->api('GET', 'parts/999999', $head)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
        $this->api('GET', 'me', $head)->assertJsonPath('data.may', ['parts.read', 'customers.write']);
        $this->assertDatabaseHas('api_days', ['api_key_id' => $key->id, 'calls' => 11, 'refused' => 8]);

        $key->update(['last_day' => today()->subDay()]);
        $this->api('GET', 'parts', $head)->assertStatus(401);
        $key->update(['last_day' => today()]);
        $this->api('GET', 'parts', $head)->assertOk();
        $this->owner->update(['status' => 'inactive']); // the person it works for is gone
        $this->api('GET', 'parts', $head)->assertStatus(401);
        $this->owner->update(['status' => 'active']);
        $this->setSetting('feature.business.connections', false);
        $this->api('GET', 'parts', $head)->assertStatus(401);
    }

    public function test_too_many_calls_are_refused(): void
    {
        [, $head] = $this->key(['parts.read'], ['per_minute' => 3]);
        foreach ([1, 2, 3] as $n) {
            $this->api('GET', 'parts', $head)->assertOk();
        }
        $answer = $this->api('GET', 'parts', $head)->assertStatus(429)->assertJsonPath('error.code', 'too_many_calls');
        $this->assertGreaterThan(0, (int) $answer->headers->get('Retry-After'));
        $this->travel(61)->seconds();
        $this->api('GET', 'parts', $head)->assertOk();
    }

    public function test_a_key_of_one_branch_sees_only_that_branch(): void
    {
        $here = $this->sale($this->north, 1);
        $there = $this->sale($this->south, 1);
        [, $head] = $this->key(['stock.read', 'invoices.read', 'orders.write'], ['branch_ids' => [$this->south->id]]);
        $this->assertSame([$there->document_number], $this->api('GET', 'invoices', $head)->json('data.*.number'));
        $this->api('GET', "invoices/{$here->id}", $head)->assertStatus(404);
        $this->assertSame([$this->south->code], array_values(array_unique($this->api('GET', 'stock', $head)->json('data.*.branch'))));
        $this->api('GET', "stock?branch={$this->north->code}", $head)->assertStatus(422)->assertJsonPath('error.code', 'unknown_branch');
        $body = ['customer_id' => $this->garage()->id, 'lines' => [['part_id' => $this->part->id, 'quantity' => 1]]];
        $this->api('POST', 'orders', $head + ['Idempotency-Key' => 'b1'], $body + ['branch' => $this->north->code])->assertStatus(422);
        $this->api('POST', 'orders', $head + ['Idempotency-Key' => 'b2'], $body)->assertCreated()->assertJsonPath('data.branch', $this->south->code);
    }

    public function test_lists_go_page_by_page_and_give_what_changed(): void
    {
        foreach (range(1, 5) as $n) {
            $this->garage(['customer_number' => "C-{$n}", 'name' => "Garage {$n}"]);
        }
        [, $head] = $this->key(['customers.read']);
        $seen = [];
        $after = 0;
        do {
            $page = $this->api('GET', "customers?limit=2&after={$after}", $head)->assertOk();
            $seen = [...$seen, ...$page->json('data.*.number')];
        } while ($after = $page->json('next_after'));
        $this->assertCount(count(array_unique($seen)), $seen);
        $this->assertSame(Customer::where('is_walk_in', false)->count(), count($seen));
        $this->travel(1)->hours();
        $since = urlencode(now()->toIso8601String());
        Customer::where('customer_number', 'C-3')->first()->update(['city' => 'Polokwane']);
        $this->assertSame(['C-3'], $this->api('GET', "customers?changed_since={$since}", $head)->json('data.*.number'));
        $this->api('GET', 'customers?limit=1000', $head)->assertStatus(422)->assertJsonPath('error.code', 'wrong_input');
    }

    public function test_orders_invoices_and_payments_go_through_the_books_once_and_the_system_check_stays_green(): void
    {
        [, $head] = $this->key(['orders.write', 'invoices.write', 'payments.write', 'invoices.read', 'payments.read', 'prices.read']);
        $garage = $this->garage();
        $line = ['lines' => [['part_number' => $this->part->part_number, 'quantity' => 2, 'price' => 0.01]]];
        $this->api('POST', 'orders', $head, ['customer_id' => $garage->id] + $line)->assertStatus(400)->assertJsonPath('error.code', 'no_idempotency_key');

        $once = $head + ['Idempotency-Key' => 'WEB-1'];
        $first = $this->api('POST', 'orders', $once, ['customer_id' => $garage->id, 'order_number' => 'WEB-1'] + $line)->assertCreated();
        $price = $this->api('GET', "prices?customer_id={$garage->id}&part_ids={$this->part->id}", $head)->json('data.0.price_before_vat');
        $this->assertSame($price, $first->json('data.lines.0.price_before_vat')); // our price, not theirs
        $this->assertSame('WEB-1', $first->json('data.order_number'));
        $this->assertEquals(2, StockLevel::where('part_id', $this->part->id)->sum('qty_reserved'));
        $again = $this->api('POST', 'orders', $once, ['customer_id' => $garage->id, 'order_number' => 'WEB-1'] + $line)->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($first->json(), $again->json());
        $this->assertSame(1, SalesDocument::where('document_type', 'order')->count());
        $this->api('POST', 'orders', $once, ['customer_id' => $garage->id])->assertStatus(409);

        $invoice = $this->api('POST', 'invoices', $head + ['Idempotency-Key' => 'WEB-2'], ['customer_id' => $garage->id] + $line)->assertCreated();
        $total = (float) $invoice->json('data.total');
        $this->assertEqualsWithDelta($total, $garage->fresh()->arBalance(), 0.001);
        $this->assertNotNull(SalesDocument::find($invoice->json('data.id'))->gl_journal_id);

        // Refused: nothing is left behind, and the same key may try again when it is put right.
        $garage->update(['credit_limit' => 1]);
        $third = $head + ['Idempotency-Key' => 'WEB-3'];
        $this->api('POST', 'invoices', $third, ['customer_id' => $garage->id] + $line)->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $garage->update(['credit_limit' => 5000]);
        $this->api('POST', 'invoices', $third, ['customer_id' => $garage->id] + $line)->assertCreated();
        $this->api('POST', 'invoices', $head + ['Idempotency-Key' => 'WEB-4'], ['customer_id' => $garage->id, 'payments' => [['method' => 'eft', 'amount' => 1]]] + $line)->assertStatus(422);
        $this->api('POST', 'invoices', $head + ['Idempotency-Key' => 'WEB-5'], ['customer_id' => $garage->id, 'lines' => [['part_number' => 'NOPE', 'quantity' => 1]]])->assertStatus(422)->assertJsonPath('error.code', 'unknown_part');

        $paid = $this->api('POST', 'payments', $head + ['Idempotency-Key' => 'PAY-1'], ['customer_id' => $garage->id, 'method' => 'eft', 'amount' => $total + 5, 'reference' => 'Bank 1'])->assertCreated();
        $this->assertSame([$invoice->json('data.id')], array_slice($paid->json('data.invoices.*.invoice_id'), 0, 1)); // the oldest first
        $this->assertCount(2, $paid->json('data.invoices'));
        $this->api('POST', 'payments', $head + ['Idempotency-Key' => 'PAY-2'], ['customer_id' => $garage->id, 'method' => 'cash', 'amount' => 5])->assertStatus(422);
        $other = $this->sale($this->north, 1);
        $this->api('POST', 'payments', $head + ['Idempotency-Key' => 'PAY-3'], ['customer_id' => $garage->id, 'method' => 'eft', 'amount' => 5, 'invoices' => [['invoice_id' => $other->id, 'amount' => 5]]])->assertStatus(422);
        $this->assertSame(1, CustomerReceipt::count());
        $checks = collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->map(fn ($r) => (array) $r)->whereIn('key', ['ar_control', 'ap_control', 'trial_balance', 'stock_integrity', 'journals_balanced', 'open_period']);
        $this->assertGreaterThanOrEqual(5, $checks->count());
        $this->assertSame([], $checks->where('status', '!=', 'ok')->pluck('message')->all());
    }

    public function test_customers_and_prices_can_be_changed(): void
    {
        [, $head] = $this->key(['customers.write', 'customers.read', 'prices.write']);
        $made = $this->api('POST', 'customers', $head + ['Idempotency-Key' => 'c1'], ['type' => 'business', 'name' => 'New garage', 'email' => 'new@example.com'])->assertCreated();
        $id = $made->json('data.id');
        $this->api('PATCH', "customers/{$id}", $head, ['city' => 'Bochum'])->assertOk()->assertJsonPath('data.city', 'Bochum')->assertJsonPath('data.name', 'New garage');
        $this->api('PATCH', "customers/{$id}", $head, ['email' => 'no'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['email']]]);
        $this->api('PUT', 'prices', $head, ['prices' => [['part_number' => $this->part->part_number, 'price_before_vat' => 123.456], ['part_number' => 'NOPE', 'price_before_vat' => 1]]])->assertOk()->assertJsonPath('data.saved', 1)->assertJsonPath('data.unknown_parts', ['NOPE']);
        $this->assertEquals(123.46, PriceListItem::where('part_id', $this->part->id)->where('price_list_id', PriceList::where('is_default', true)->value('id'))->value('price'));
    }

    public function test_the_key_is_shown_once_and_can_be_stopped(): void
    {
        $this->actingAs($this->owner)->post(route('my-business.connections.keys.store'), ['name' => 'Shop', 'scopes' => ['parts.read'], 'per_minute' => 60])->assertSessionHasNoErrors();
        $text = session('fresh')['text'];
        $key = ApiKey::first();
        $this->assertSame(hash('sha256', $text), $key->hash);
        $this->assertStringNotContainsString($text, AuditLog::all()->toJson().$key->toJson());
        $this->get(route('my-business.connections.index'))->assertOk()->assertInertia(fn ($p) => $p->component('MyBusiness/Connections')->where('fresh.text', $text)->has('keys', 1)->missing('keys.0.hash'));
        $this->get(route('my-business.connections.index'))->assertInertia(fn ($p) => $p->where('fresh', null));
        $this->post(route('my-business.connections.keys.store'), ['name' => 'Shop', 'scopes' => ['everything'], 'per_minute' => 60])->assertSessionHasErrors('scopes.0');
        $this->api('GET', 'parts', ['Authorization' => "Bearer {$text}"])->assertOk();
        $this->actingAs($this->owner)->post(route('my-business.connections.keys.stop', $key));
        $this->api('GET', 'parts', ['Authorization' => "Bearer {$text}"])->assertStatus(401);
        $this->actingAs($this->owner)->get(route('my-business.connections.try'))->assertOk();
    }

    public function test_messages_are_written_after_the_work_signed_and_tried_again(): void
    {
        config(['connections.only_public' => false]); // the other program is on this computer
        $hook = Webhook::create(['name' => 'Webshop', 'url' => 'http://127.0.0.1:9/in', 'events' => ['invoice.posted', 'stock.changed', 'customer.changed'], 'secret' => 'geheim']);
        $sale = $this->sale($this->north, 2);
        $this->assertSame(['invoice.posted', 'stock.changed'], WebhookDelivery::orderBy('event')->pluck('event')->all());
        $body = json_decode(WebhookDelivery::where('event', 'invoice.posted')->value('body'), true);
        $this->assertSame([$sale->document_number, $this->north->code], [$body['data']['number'], $body['branch']]);
        $this->assertStringNotContainsString('cost', json_encode($body));
        $sale->update(['notes' => 'x']); // not posted again
        $garage = $this->garage();
        $garage->update(['city' => 'A']);
        $garage->update(['city' => 'B']); // one message, with how it is now
        $this->assertSame(1, WebhookDelivery::where('event', 'customer.changed')->count());
        $this->assertSame('B', json_decode(WebhookDelivery::where('event', 'customer.changed')->value('body'), true)['data']['city']);

        Http::fake(['*' => Http::sequence()->push('ok', 200)->push('down', 503)->whenEmpty(Http::response('ok'))]);
        app(Messages::class)->send();
        Http::assertSent(function ($r) {
            sscanf($r->header('SparesPro-Signature')[0], 't=%d,v1=%s', $t, $v1);

            return hash_equals(hash_hmac('sha256', "{$t}.{$r->body()}", 'geheim'), $v1);
        });
        // After one that failed the others to that address wait too.
        $this->assertSame(['sent' => 1, 'waiting' => 2], WebhookDelivery::groupBy('status')->selectRaw('status, count(*) as n')->orderBy('status')->pluck('n', 'status')->all());
        $failed = WebhookDelivery::where('tries', 1)->where('status', 'waiting')->first();
        $this->assertSame([503, 'down'], [$failed->answer_code, $failed->answer]);
        $this->travel(2)->minutes();
        app(Messages::class)->send();
        $this->assertSame(3, WebhookDelivery::where('status', 'sent')->count());

        $this->travel(40)->days();
        app(Messages::class)->send();
        $this->assertSame(0, WebhookDelivery::count());
        $hook->update(['is_active' => false]);
        $this->sale($this->north, 1);
        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_a_message_is_given_up_after_the_last_try_and_can_be_sent_again(): void
    {
        config(['connections.only_public' => false]); // the other program is on this computer
        Webhook::create(['name' => 'Webshop', 'url' => 'http://127.0.0.1:9/in', 'events' => ['order.created'], 'secret' => 'x']);
        [, $head] = $this->key(['orders.write']);
        $this->api('POST', 'orders', $head + ['Idempotency-Key' => '1'], ['customer_id' => $this->garage()->id, 'lines' => [['part_id' => $this->part->id, 'quantity' => 1]]])->assertCreated();
        Http::fake(fn () => throw new ConnectionException('no'));
        foreach (range(1, 8) as $n) {
            $this->assertSame('waiting', WebhookDelivery::first()->status);
            app(Messages::class)->send();
            $this->travel(25)->hours();
        }
        $given = WebhookDelivery::first();
        $this->assertSame(['given_up', 8, 'No answer.'], [$given->status, $given->tries, $given->answer]);
        $this->actingAs($this->owner)->post(route('my-business.connections.messages.again', $given));
        $this->assertSame(['waiting', 0], [$given->fresh()->status, $given->fresh()->tries]);
        $this->get(route('my-business.connections.index', ['show' => 'messages', 'state' => 'failed']))->assertOk();
    }

    public function test_on_a_shared_server_only_the_public_internet_may_be_called(): void
    {
        config(['connections.only_public' => true]);
        $reach = app(Reach::class);
        foreach (['http://1.1.1.1/', 'https://127.0.0.1/', 'https://10.0.0.5/', 'https://192.168.1.1/', 'https://169.254.169.254/latest', 'https://[::1]/', 'https://[::ffff:10.0.0.1]/', 'https://localhost/', 'https://a:b@1.1.1.1/', 'ftp://1.1.1.1/', 'https:///x'] as $bad) {
            try {
                $reach->url($bad);
                $this->fail("{$bad} was allowed");
            } catch (ConnectionRefusedException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('1.1.1.1', $reach->url('https://1.1.1.1/hook')['ip']);
        $this->actingAs($this->owner)->post(route('my-business.connections.messages.store'), ['name' => 'X', 'url' => 'https://10.0.0.5/', 'events' => ['stock.changed']])->assertSessionHasErrors('url');
    }

    public function test_files_go_out_and_come_in_by_themselves(): void
    {
        if (config('tenancy.enabled')) {
            $this->markTestSkipped('No shared folder on a server with many shops.');
        }
        $root = storage_path('framework/testing/drop-'.uniqid());
        File::ensureDirectoryExists("{$root}/in");
        config(['connections.folder' => $root]);
        try {
            $base = ['place' => 'folder', 'port' => 22, 'every' => 'day', 'at' => '05:00'];
            $this->actingAs($this->owner)->post(route('my-business.connections.files.store'), $base + ['name' => 'Up', 'direction' => 'out', 'what' => 'stock', 'path' => '../x'])->assertSessionHasErrors('path');
            foreach (['stock' => 'out', 'parts' => 'out', 'invoices' => 'out', 'customers' => 'in'] as $what => $way) {
                $this->post(route('my-business.connections.files.store'), $base + ['name' => $what, 'direction' => $way, 'what' => $what, 'path' => $way])->assertSessionHasNoErrors();
            }
            $sale = $this->sale($this->north, 1);
            file_put_contents("{$root}/in/b.csv", "Customer Name,Phone,City\nHill Garage,012,Bochum\n,013,\n");
            file_put_contents("{$root}/in/half.csv.part", 'x');
            $this->assertSame(0, app(FileJobs::class)->work()); // not yet
            $this->travelTo(today()->addDay()->setTime(5, 1));
            $this->app['auth']->forgetGuards();
            $this->assertSame(4, app(FileJobs::class)->work());
            $this->assertSame(0, app(FileJobs::class)->work()); // once a day

            $out = collect(File::files("{$root}/out"))->mapWithKeys(fn ($f) => [explode('-', $f->getFilename())[0] => $f->getContents()]);
            $this->assertStringContainsString($this->part->part_number, $out['stock']);
            $this->assertStringContainsString($this->part->part_number, $out['parts']);
            $this->assertStringContainsString($sale->document_number, $out['invoices']);
            $this->assertStringNotContainsString('cost', implode($out->all()));
            $this->assertSame('Bochum', Customer::where('name', 'Hill Garage')->value('city'));
            $import = DataImport::first();
            $this->assertSame([1, 1, $this->owner->id], [$import->created_count, $import->skipped_count, $import->user_id]);
            $this->assertFileDoesNotExist("{$root}/in/b.csv");
            $this->assertCount(1, File::files("{$root}/in/done"));

            file_put_contents("{$root}/in/c.csv", "Colour,Size\nred,1\n");
            $job = FileJob::where('direction', 'in')->first();
            $run = app(FileJobs::class)->run($job);
            $this->assertSame('failed', $run->status);
            $this->assertFileExists("{$root}/in/c.csv"); // still there for whoever puts it right
            $this->owner->update(['status' => 'inactive']);
            $this->assertSame('Whoever made this may not do it any more.', app(FileJobs::class)->run($job->fresh())->words);
        } finally {
            File::deleteDirectory($root);
        }
    }
}

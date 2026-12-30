<?php

namespace Tests\Feature;

use App\Jobs\DoLongWork;
use App\Models\Customer;
use App\Models\LongWork;
use App\Services\Background;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Long work behind the screen (docs/operations/speed-and-size.md). */
class BackgroundTest extends TestCase
{
    use RefreshDatabase;
    use SetsUpAnOffice { setUp as office; }

    private string $shelf;

    private string $fault = '';

    protected function tearDown(): void
    {
        File::deleteDirectory($this->shelf);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        $this->office();
        $this->withoutVite();
        config(['queue.default' => 'database']);
        Queue::fake();
        Log::listen(function ($m) {
            $this->fault .= $m->message.json_encode($m->context);
        });
        $this->app->useStoragePath($this->shelf = sys_get_temp_dir().'/work-'.uniqid());
    }

    private function many(int $n): void
    {
        foreach (array_chunk(range(1, $n), 500) as $some) {
            DB::table('customers')->insert(array_map(fn ($i) => ['customer_number' => "X{$i}", 'name' => 'Same name', 'created_at' => now(), 'updated_at' => now()], $some));
        }
    }

    public function test_a_long_list_is_made_behind_the_screen_and_only_its_owner_gets_it(): void
    {
        $this->many(5100);
        $this->actingAs($this->owner);
        $this->get(route('customers.export', ['search' => 'X12', 'format' => 'csv']))->assertOk(); // short: at once
        Queue::assertNothingPushed();

        $answer = $this->get(route('customers.export', ['format' => 'csv', 'search' => 'Same']));
        $work = LongWork::firstOrFail();
        $answer->assertRedirect(route('work.show', $work));
        Queue::assertPushed(DoLongWork::class, fn ($job) => $job->workId === $work->id);
        $this->get(route('work.show', $work))->assertInertia(fn ($p) => $p->component('LongWork')->where('work.status', 'waiting'));
        $this->get(route('work.file', $work))->assertNotFound();

        // The queue worker: nobody is logged in there.
        Auth::logout();
        (new DoLongWork($work->id))->handle(app(Background::class));
        $this->assertGuest();
        $work->refresh();
        $this->assertSame('done', $work->status, $this->fault);
        $this->assertSame(['done' => 5100, 'of' => 5100], $work->progress());

        $this->actingAs($this->owner);
        $file = $this->get(route('work.file', $work))->assertOk()->assertDownload($work->file_name)->baseResponse->getFile()->getPathname();
        $lines = array_filter(explode("\n", file_get_contents($file)));
        $this->assertCount(5101, $lines);
        $this->assertCount(5101, array_unique($lines)); // nobody twice, nobody left out

        (new DoLongWork($work->id))->handle(app(Background::class)); // offered again: nothing happens
        $this->assertSame($work->file, $work->fresh()->file);
        $this->actingAs($this->person('Manager'))->get(route('work.file', $work))->assertNotFound();
        $this->get(route('work.show', $work))->assertNotFound();

        $this->travel(8)->days();
        app(Background::class)->clear();
        $this->assertFileDoesNotExist($file);
        $this->assertSame(0, LongWork::count());
    }

    public function test_a_large_upload_goes_on_behind_the_screen_as_the_person_who_sent_it(): void
    {
        $this->actingAs($this->owner);
        $path = 'imports/data/long.csv';
        File::ensureDirectoryExists(storage_path('app/private/imports/data'));
        File::put(storage_path("app/private/{$path}"), "Name,Phone\n".implode('', array_map(fn ($i) => "Customer with a long name {$i},08200".str_pad((string) $i, 5, '0', STR_PAD_LEFT)."\n", range(1, 6000))));
        $this->post(route('imports.store', 'customers'), ['path' => $path, 'original_name' => 'long.csv', 'map' => ['name' => 0, 'phone' => 1, 'email' => null, 'city' => null]])->assertRedirect(route('work.show', LongWork::firstOrFail()));
        $this->assertSame(0, Customer::where('name', 'like', 'Customer with%')->count());

        $this->post(route('work.here', LongWork::first()))->assertRedirect(); // no worker: do it here
        $work = LongWork::first();
        $this->assertSame('done', $work->status, $this->fault);
        $this->assertStringContainsString('6000 created', $work->words);
        $this->assertSame(6000, Customer::where('name', 'like', 'Customer with%')->count());
        $this->assertSame($this->owner->id, DB::table('data_imports')->value('user_id'));
        $this->assertAuthenticatedAs($this->owner);
        $this->get($work->link)->assertOk();
    }

    public function test_what_somebody_may_not_do_any_more_is_not_done_and_a_silent_one_is_said_to_have_stopped(): void
    {
        $this->many(5100);
        $clerk = $this->person('Manager');
        $this->actingAs($clerk)->get(route('customers.export', ['format' => 'csv']));
        $work = LongWork::firstOrFail();
        $clerk->update(['status' => 'inactive']);
        app(Background::class)->run($work);
        $this->assertSame(['failed', null], [$work->fresh()->status, $work->fresh()->file]);

        $clerk->update(['status' => 'active']);
        $work->update(['status' => 'busy', 'started_at' => now()->subHour()]);
        $this->actingAs($clerk)->getJson(route('work.now', $work))->assertOk()->assertJson(['status' => 'failed', 'words' => 'It stopped before it was finished. Try again.']);
    }
}

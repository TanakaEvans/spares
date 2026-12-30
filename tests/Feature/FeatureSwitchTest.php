<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\User;
use App\Services\DocumentIdentityService;
use App\Services\DocumentStampService;
use App\Services\FeatureService;
use App\Services\GlobalSearchService;
use App\Services\HomeService;
use App\Services\JobCardService;
use App\Services\PricingService;
use App\Services\SalesPostingService;
use App\Services\SettingsService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** "What we do" (docs/product/03-business-profile.md §3.7). */
class FeatureSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected bool $everythingOn = false;

    private User $owner;

    private FeatureService $features;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::firstOrFail();
        $this->owner->update(['password_changed_at' => now(), 'password_expires_at' => null]);
        $this->actingAs($this->owner);
        $this->features = app(FeatureService::class);
    }

    private function save(string $type, array $on, ?int $branch = null)
    {
        return $this->put(route('admin.business-profile.update'), ['type' => $type, 'on' => $on, 'branch_id' => $branch]);
    }

    private function usual(string $type): array
    {
        return array_values(array_filter(array_keys(config('features')), fn ($k) => $this->features->default($k, $type)));
    }

    public function test_the_type_of_business_decides_until_the_owner_does(): void
    {
        $settings = app(SettingsService::class);
        $this->assertTrue($this->features->enabled('workshop'));
        $this->assertFalse($this->features->enabled('sales.loyalty'));
        $this->assertFalse($this->features->enabled('stock.multi_branch'), 'one branch');
        $this->assertFalse($this->features->enabled('no.such.switch'));

        $settings->set('business.type', 'spares');
        $this->assertFalse($this->features->enabled('workshop'));
        $this->assertFalse($this->features->enabled('workshop.warranty'), 'its parent is off');
        $settings->set('business.type', 'workshop');
        $this->assertFalse($this->features->enabled('sales.counter'));
        $this->assertTrue($this->features->enabled('workshop.warranty'));

        Branch::factory()->create(['status' => 'active']);
        $this->assertTrue($this->features->enabled('stock.multi_branch'));
    }

    public function test_one_branch_may_differ_and_the_business_keeps_the_menu(): void
    {
        $branch = Branch::factory()->create(['status' => 'active']);
        $this->save('spares', $this->usual('spares'))->assertSessionHasNoErrors();
        $this->save('spares', ['sales.counter', 'workshop'], $branch->id)->assertSessionHasNoErrors();

        $this->assertTrue($this->features->enabled('workshop', $branch));
        $this->assertFalse($this->features->enabled('workshop', Branch::where('is_main_branch', true)->first()));
        $this->assertTrue($this->features->enabled('workshop'));
        // The menu follows the branch on the screen.
        $this->get(route('workshop.jobs.index'))->assertInertia(fn ($p) => $p->component('System/SwitchedOff'));
        $this->post(route('branch.switch'), ['to' => $branch->id]);
        $this->get(route('workshop.jobs.index'))->assertInertia(fn ($p) => $p->component('Workshop/Jobs/Index'));
        $this->post(route('branch.all'));
        $this->get(route('workshop.jobs.index'))->assertInertia(fn ($p) => $p->component('Workshop/Jobs/Index'));
    }

    public function test_a_switched_off_screen_explains_itself_and_leaves_every_menu(): void
    {
        $this->save('spares', $this->usual('spares'))->assertSessionHasNoErrors();

        $this->get(route('workshop.jobs.index'))->assertStatus(403)
            ->assertInertia(fn ($p) => $p->component('System/SwitchedOff')->where('label', 'We repair cars (job cards)')
                ->where('features.hidden', fn ($h) => collect($h)->contains('workshop.board') && ! collect($h)->contains('workshop.jobs.show')));
        $this->post(route('workshop.jobs.store'), [])->assertStatus(403);
        $this->getJson(route('workshop.jobs.vehicle-lookup'))->assertStatus(403)->assertJsonStructure(['message']);
        $this->get('/modules/workshop')->assertRedirect(route('dashboard'));

        $this->assertNotContains('workshop.board', collect(app(HomeService::class)->tasks($this->owner))->pluck('route'));
        $this->assertSame([], collect(app(GlobalSearchService::class)->search('> job cards', $this->owner))->pluck('items')->flatten(1)->all());
    }

    public function test_unfinished_work_must_be_finished_first_and_old_documents_stay_readable(): void
    {
        $branch = Branch::first();
        $job = app(JobCardService::class)->create($branch->id, ['customer_id' => Customer::first()->id, 'reported_fault' => 'Noise'], $this->owner->id);

        $this->save('spares', $this->usual('spares'))->assertSessionHasErrors(['on.workshop' => "Finish these first: {$job->job_number}."]);
        $this->assertTrue($this->features->enabled('workshop'));
        $this->assertSame('both', $this->features->type(), 'nothing half saved');

        JobCard::query()->update(['status' => 'closed']);
        $this->save('spares', $this->usual('spares'))->assertSessionHasNoErrors();
        $this->get(route('workshop.jobs.show', $job))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Workshop/Jobs/Show')->where('features.read_only', true));
        $this->post(route('workshop.jobs.transition', $job), [])->assertStatus(403);
    }

    public function test_changes_are_recorded_and_the_general_settings_screen_cannot_go_around_the_rules(): void
    {
        $this->save('both', [...$this->usual('both'), 'sales.loyalty'])->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::where('action', 'setting.changed')->get()->contains(fn ($l) => ($l->after['key'] ?? null) === 'feature.sales.loyalty'));
        $this->put(route('admin.settings.update'), ['values' => ['feature.workshop' => false]])->assertSessionHasErrors();
    }

    public function test_a_business_without_vat_charges_none_and_older_invoices_keep_theirs(): void
    {
        $part = Part::factory()->create();
        app(StockLedgerService::class)->post($part->id, Branch::first(), 'OPENING_BALANCE', 10, 50, 'Test', 1);
        $sell = fn (float $paid) => app(SalesPostingService::class)->postInvoice(Customer::first(), Branch::first()->id,
            [['part_id' => $part->id, 'qty' => 1, 'unit_price' => 100]], [['method' => 'cash', 'amount' => $paid]]);
        $before = $sell(115);

        $this->save('both', array_diff($this->usual('both'), ['money.vat']))->assertSessionHasNoErrors();
        $this->assertSame(0.0, app(PricingService::class)->vatRate());
        $after = $sell(100);
        $this->assertEquals(0, $after->vat_amount);
        $this->get(route('finance.vat.index'))->assertStatus(403);

        $page = fn ($invoice) => view('print.sales-invoice', ['invoice' => $invoice->load('lines.part', 'payments', 'customer', 'branch'), 'identity' => app(DocumentIdentityService::class)->for(Branch::first()), 'footerText' => '', 'vatRate' => 0,
            'stamp' => app(DocumentStampService::class)->build('invoice', $invoice->document_number, ['Total' => '1'])])->render();
        $this->assertStringContainsString('TAX INVOICE', $page($before));
        $this->assertStringNotContainsString('VAT', preg_replace('/VAT No.*?</', '<', $page($after)));
        $this->get(route('sales.invoices.receipt', $after))->assertOk();
    }

    public function test_every_switch_owns_real_routes_and_no_route_has_two_owners(): void
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());
        foreach (config('features') as $key => $feature) {
            foreach ($feature['routes'] as $pattern) {
                $this->assertNotEmpty(array_filter($names, fn ($n) => fnmatch($pattern, $n)), "{$key}: {$pattern} matches nothing.");
            }
            foreach ($feature['requires'] ?? [] as $parent) {
                $this->assertArrayHasKey($parent, config('features'));
            }
        }
        foreach ($names as $name) {
            $owners = array_filter(config('features'), fn ($f) => collect($f['routes'])->contains(fn ($p) => fnmatch($p, $name)));
            // A child inside its parent is fine; the longer pattern wins.
            $free = array_filter(array_keys($owners), fn ($k) => ! collect($owners)->contains(fn ($o) => in_array($k, $o['requires'] ?? [], true)));
            $this->assertLessThanOrEqual(1, count($free), "{$name} is owned by ".implode(' and ', $free));
        }
    }
}

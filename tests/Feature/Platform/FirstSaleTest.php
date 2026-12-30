<?php

namespace Tests\Feature\Platform;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Platform\Models\Business;
use App\Platform\Services\ProvisionBusiness;
use App\Services\Health\HealthCheckRunner;
use Illuminate\Http\UploadedFile;
use Tests\Support\TwoShops;
use Tests\TestCase;

/** A new, empty shop reaches its first sale by its six steps, with nothing but the screens. */
class FirstSaleTest extends TestCase
{
    use TwoShops;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('TENANCY_TESTS')) {
            $this->markTestSkipped('Runs in its own two-shop set-up.');
        }
        $this->makeShops(false);
        $this->withoutVite();
    }

    /** @return list<bool> which of the six steps are done */
    private function steps(Business $shop): array
    {
        return array_column($this->get($this->at($shop, 'my-business/setup'))->assertOk()->viewData('page')['props']['steps'], 'done');
    }

    public function test_from_the_first_link_to_the_first_slip(): void
    {
        ['business' => $shop, 'link' => $link] = app(ProvisionBusiness::class)->create(['name' => 'Naledi Motor Spares', 'slug' => 'naledi', 'owner_name' => 'Naledi', 'owner_email' => 'naledi@example.test', 'country' => 'ZA']);
        $this->post($link, ['password' => 'My-own-pass-9', 'password_confirmation' => 'My-own-pass-9'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([false, false, false, false, false, false, false], $this->steps($shop));

        $url = fn (string $name, mixed $with = []) => $this->at($shop, ltrim(route($name, $with, false), '/'));
        $this->post($url('admin.company.store'), ['name' => 'Naledi Motor Spares', 'address' => '12 Market Street', 'city' => 'Polokwane', 'phone' => '+27 15 000 0000', 'country' => 'South Africa', 'vat_number' => '4000000000'])->assertSessionHasNoErrors();
        // The page suggests what fits a spares shop; the owner agrees.
        $switches = $this->get($url('admin.business-profile.index'))->assertOk()->viewData('page')['props']['switches'];
        $on = collect($switches)->filter(fn ($s) => $s['defaults']['spares'] || $s['key'] === 'money.vat')->pluck('key')->values()->all();
        $this->put($url('admin.business-profile.update'), ['type' => 'spares', 'on' => $on])->assertSessionHasNoErrors();
        $this->post($url('my-business.setup.later'), ['key' => 'branches', 'later' => true])->assertSessionHasNoErrors();
        [$branch, $cashier] = $shop->within(fn () => [Branch::where('is_main_branch', true)->value('id'), Role::where('name', 'Cashier')->value('id')]);
        $this->post($url('auth.users.store'), ['name' => 'Thabo', 'email' => null, 'username' => null, 'role_id' => $cashier, 'branches' => [$branch], 'home' => $branch, 'how' => 'password'])->assertSessionHasNoErrors();
        $invite = session('invite');

        $this->load($url, 'stock', [
            'Part Number' => 'OF-100', 'Description' => 'Oil filter Hilux', 'Category' => 'Oil Filters', 'Unit' => 'Each', 'Cost Price (excl VAT)' => '80.00', 'Selling Price (incl VAT)' => '138.00', 'Qty On Hand' => '10', 'Supplier' => 'Best Filters',
        ]);
        $this->assertSame([true, true, false, true, false, true, false], $this->steps($shop));

        // The cashier signs in with the printed password, chooses their own and sells one.
        $this->post($url('logout'));
        $this->post($url('login.submit'), ['login' => $invite['username'], 'password' => $invite['password']]);
        $this->put($url('password.update'), ['current_password' => $invite['password'], 'password' => 'Counter-pass-7', 'password_confirmation' => 'Counter-pass-7'])->assertSessionHasNoErrors();
        [$part, $walkIn] = $shop->within(fn () => [Part::where('part_number', 'OF-100')->value('id'), Customer::walkIn()->id]);
        $this->get($url('sales.pos'))->assertOk();
        $this->post($url('sales.pos.store'), ['customer_id' => $walkIn, 'lines' => [['part_id' => $part, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 138]]])->assertSessionHasNoErrors()->assertSessionHas('pos_sale');

        $sale = $shop->within(fn () => SalesDocument::where('document_type', 'invoice')->sole());
        $this->assertEqualsWithDelta(138, (float) $sale->total_incl, 0.001);
        $this->assertEqualsWithDelta(18, (float) $sale->vat_amount, 0.01);

        // The owner puts the opening stock in the books; then everything agrees.
        $this->post($url('logout'));
        $this->post($url('login.submit'), ['login' => 'naledi@example.test', 'password' => 'My-own-pass-9']);
        $this->assertSame([true, true, false, true, false, true, true], $this->steps($shop));
        $this->post($url('admin.health.post-opening-stock'))->assertSessionHasNoErrors();
        $this->assertSame([], $shop->within(fn () => collect(app(HealthCheckRunner::class)->run()['groups'])->flatten(1)->where('status', 'fail')->pluck('label')->all()));
        $this->assertSame([0, 0], [$this->alpha->within(fn () => Part::count()), $this->alpha->within(fn () => SalesDocument::count())]);
    }

    /** Send one row the way the page does: upload, let it match the columns, save. */
    private function load(callable $url, string $what, array $row): void
    {
        $file = UploadedFile::fake()->createWithContent("{$what}.csv", implode(',', array_map(fn ($c) => '"'.$c.'"', array_keys($row)))."\n".implode(',', $row)."\n");
        $page = $this->post($url('imports.preview', $what), ['file' => $file])->assertOk()->viewData('page')['props']['preview'];
        $this->post($url('imports.store', $what), ['path' => $page['path'], 'original_name' => "{$what}.csv", 'map' => $page['guess']])->assertSessionHasNoErrors()->assertRedirect();
    }
}

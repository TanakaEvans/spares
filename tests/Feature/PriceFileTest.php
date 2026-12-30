<?php

namespace Tests\Feature;

use App\Models\ApprovedSupplier;
use App\Models\CustomerGroup;
use App\Models\Part;
use App\Models\PriceChange;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\PriceRule;
use App\Models\Supplier;
use App\Models\SupplierPriceList;
use App\Services\PriceFileService;
use App\Services\SellingPriceUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** docs/modules/06-supplier-management/6.6-price-file-updates.md */
class PriceFileTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function supplier(string $name = 'Midas'): Supplier
    {
        return Supplier::create(['supplier_number' => "S-{$name}", 'name' => $name, 'is_active' => true]);
    }

    private function part(string $number, ?float $price = null, array $more = []): Part
    {
        $part = Part::factory()->create(['part_number' => $number, 'description' => "Part {$number}"] + $more);
        if ($price !== null) {
            PriceListItem::create(['price_list_id' => $this->usual()->id, 'part_id' => $part->id, 'price' => $price]);
        }

        return $part;
    }

    private function usual(): PriceList
    {
        return PriceList::where('is_default', true)->firstOrFail();
    }

    /** @param array<string, string|float> $prices number => price as it is in the file */
    private function file(Supplier $from, array $prices, bool $use = false, array $about = []): SupplierPriceList
    {
        $path = tempnam(sys_get_temp_dir(), 'price');
        $out = fopen($path, 'w');
        fputcsv($out, ['Code', 'Text', 'Price'], ',', '"', '');
        foreach ($prices as $number => $price) {
            fputcsv($out, [is_int($number) ? $price[0] : $number, 'Text', is_int($number) ? $price[1] : $price], ',', '"', '');
        }
        fclose($out);
        $list = app(PriceFileService::class)->load($from, $path, ['supplier_part_number' => 0, 'description' => 1, 'cost_price' => 2], $about + ['name' => 'File'], $this->owner);
        unlink($path);

        return $use ? app(PriceFileService::class)->use($list) : $list;
    }

    private function kinds(SupplierPriceList $list): array
    {
        return app(PriceFileService::class)->compare($list)->mapWithKeys(fn ($r) => [$r['number'] => [$r['kind'], $r['old'], $r['new'], $r['pct']]])->all();
    }

    public function test_a_file_is_loaded_looked_at_and_used_from_the_screen(): void
    {
        $s = $this->supplier();
        $a = $this->part('AA-1');
        $this->file($s, ['AA-1' => 100], true);
        $this->actingAs($this->owner);
        $page = $this->post(route('suppliers.pricelists.preview', $s), ['file' => UploadedFile::fake()->createWithContent('new.csv', "Code,Name,Price\nAA-1,Pads,\"R 1 230,00\"\nZZ,Other,5\n")])->assertOk();
        $preview = $page->viewData('page')['props']['preview'];
        $this->assertSame('AA-1', $preview['matches']['0.0']['part_number']);
        $send = ['path' => $preview['path'], 'name' => 'December', 'map' => ['supplier_part_number' => 0, 'cost_price' => 2, 'description' => null, 'minimum_qty' => null]];

        // Another file of the server is never read, and never deleted.
        $secret = storage_path('app/private/secret.csv');
        @mkdir(dirname($secret), 0775, true);
        file_put_contents($secret, "Code,Name,Price\nAA-1,x,1\n");
        foreach (['imports/data/../../secret.csv', 'secret.csv', 'imports/price_lists/../../secret.csv'] as $path) {
            $this->post(route('suppliers.pricelists.store', $s), ['path' => $path] + $send)->assertNotFound();
        }
        $this->assertFileExists($secret);
        unlink($secret);

        $list = fn () => SupplierPriceList::where('name', 'December')->sole();
        $this->post(route('suppliers.pricelists.store', $s), $send + ['with_vat' => true])->assertRedirect(route('suppliers.pricelists.changes', [$s, $list()]));
        $this->assertFileDoesNotExist(storage_path('app/private/'.$preview['path']));
        $this->assertSame(['pending', 1, 1], [$list()->status, $list()->matched_count, $list()->unmatched_count]);
        $this->get(route('suppliers.pricelists.changes', [$s, $list()]))->assertInertia(fn ($p) => $p->component('Suppliers/PriceChanges')->where('jumps', 1)->has('rows.data', 1)->where('rows.data.0.part_number', 'AA-1')->where('rows.data.0.new', fn ($v) => abs($v - 1069.5652) < .0001)->where('counts.unknown', 1));

        $use = route('suppliers.pricelists.activate', [$s, $list()]);
        $this->post($use)->assertSessionHasErrors('looked');
        $this->assertSame('pending', $list()->status);
        $this->post($use, ['looked' => true])->assertSessionHasNoErrors();
        $this->post($use, ['looked' => true])->assertSessionHasErrors('file');
        $this->delete(route('suppliers.pricelists.destroy', [$s, $list()]))->assertSessionHas('error');
        $this->assertSame(1, SupplierPriceList::where('supplier_id', $s->id)->where('status', 'active')->count());
        $this->get(route('suppliers.pricelists.index'))->assertInertia(fn ($p) => $p->has('lists.data', 2)->where('lists.data.0.status', 'active'));
        $this->get(route('inventory.parts.show', $a))->assertInertia(fn ($p) => $p->has('priceChanges.supplier', 2));
        $this->assertSame([$this->owner->id, 100.0], [PriceChange::latest('id')->first()->user_id, PriceChange::latest('id')->first()->old]);
        $this->get(route('suppliers.pricelists.changes', [$this->supplier('Other'), $list()]))->assertNotFound();
    }

    public function test_what_went_up_down_came_and_went(): void
    {
        $s = $this->supplier();
        foreach (['UP', 'DOWN', 'SAME', 'GONE', 'NEW'] as $n) {
            $this->part($n);
        }
        $old = $this->file($s, ['UP' => 100, 'DOWN' => 80, 'SAME' => 5, 'GONE' => 7], true);
        $last = PriceChange::max('id');
        $new = $this->file($s, ['UP' => '120.00', 'DOWN' => '60', 'SAME' => '5.00', 'NEW' => '12', 'OTHER' => 3, '' => 4, 'NOPRICE' => 'on request']);
        $want = ['UP' => ['up', 100.0, 120.0, 20.0], 'DOWN' => ['down', 80.0, 60.0, -25.0], 'SAME' => ['same', 5.0, 5.0, 0.0], 'NEW' => ['new', null, 12.0, null], 'OTHER' => ['unknown', null, 3.0, null], 'GONE' => ['gone', 7.0, null, null]];
        $this->assertSame($want, $this->kinds($new));
        $this->assertSame(2, $new->skipped_count);

        // A file is often only a part of what they sell: the rest keeps its cost.
        app(PriceFileService::class)->use($new, everything: false);
        $this->assertSame(['superseded', $old->id], [$old->refresh()->status, $new->refresh()->replaces_id]);
        $this->assertEquals([7, true], [$new->items()->where('supplier_part_number', 'GONE')->sole()->cost_price, $new->items()->where('supplier_part_number', 'GONE')->sole()->carried]);
        $this->assertSame($want, $this->kinds($new)); // also afterwards
        $this->assertSame(['UP' => [100.0, 120.0], 'DOWN' => [80.0, 60.0], 'NEW' => [null, 12.0]], PriceChange::where('kind', 'cost')->where('id', '>', $last)->get()->mapWithKeys(fn ($c) => [Part::find($c->part_id)->part_number => [$c->old, $c->new]])->all());

        // And when it is everything, what is not in it has no cost any more.
        $last = $this->file($s, ['UP' => 120]);
        app(PriceFileService::class)->use($last);
        $this->assertSame(1, $last->items()->count());
        $this->assertNull(PriceChange::where('part_id', Part::where('part_number', 'GONE')->value('id'))->latest('id')->first()->new);
    }

    public function test_a_number_finds_its_part(): void
    {
        $s = $this->supplier();
        [$a, $b, $c, $d] = [$this->part('BP-100'), $this->part('X-2', null, ['oem_number' => '04465-0K240']), $this->part('AB-1'), $this->part('A-B1')];
        ApprovedSupplier::create(['part_id' => $c->id, 'supplier_id' => $s->id, 'supplier_part_number' => 'BP-100']); // their BP-100 is our AB-1
        $this->assertSame(['BP-100' => $c->id, '044650k240' => $b->id, 'ab-1' => $c->id], app(PriceFileService::class)->match($s, ['BP-100', '044650k240', 'ab-1', 'AB1', 'nothing'])); // AB1 fits two
        $this->assertSame($a->id, app(PriceFileService::class)->match($this->supplier('Other'), ['bp 100'])['bp 100']);
        $list = $this->file($s, [['BP-100', 5], ['ab-1', 6], ['Q', 1], ['q', 2]]);
        $this->assertSame([2, 2], [$list->items()->count(), $list->double_count]);
        $this->assertEquals(5, $list->items()->where('part_id', $c->id)->sole()->cost_price);
    }

    public function test_selling_prices_follow_the_rules_and_only_the_ticked_ones_change(): void
    {
        $s = $this->supplier();
        $a = $this->part('A', 150);
        $b = $this->part('B', 150);
        $c = $this->part('C', 900);
        $this->part('FREE');
        $this->file($s, ['A' => 100, 'B' => 100, 'C' => 100, 'FREE' => 10], true);
        PriceRule::create(['markup_pct' => 60, 'min_markup_pct' => 30, 'rounding' => 'none', 'position' => 1, 'is_active' => true]);
        $new = $this->file($s, ['A' => 120, 'B' => 110, 'C' => 120, 'FREE' => 20]);
        $rows = fn (string $way = 'rules') => app(SellingPriceUpdate::class)->rows($new->refresh(), $this->usual(), $way)->keyBy('part_id');
        $this->assertSame([192.0, 176.0, 192.0], [$rows()[$a->id]['better'], $rows()[$b->id]['better'], $rows()[$c->id]['better']]);
        $this->assertSame([true, false, false], [$rows()[$a->id]['low'], $rows()[$b->id]['low'], $rows()[$c->id]['low']]); // 150 < 120 + 30%
        $this->assertSame([true, true, false], [$rows()[$a->id]['up'], $rows()[$b->id]['up'], $rows()[$c->id]['up']]);
        $this->assertSame([180.0, 1080.0], [$rows('same')[$a->id]['better'], $rows('same')[$c->id]['better']]);

        $to = route('suppliers.pricelists.selling', [$s, $new]);
        $send = ['list_id' => $this->usual()->id, 'way' => 'rules'];
        $this->actingAs($this->owner)->put($to, $send + ['parts' => [$a->id]])->assertSessionHas('error'); // the costs are not used yet
        app(PriceFileService::class)->use($new);
        $this->get(route('suppliers.pricelists.changes', [$s, $new, 'tab' => 'prices']))->assertInertia(fn ($p) => $p->where('prices.counts', ['up' => 2, 'low' => 1, 'all' => 3])->where('prices.themselves', 1)->where('prices.way', 'rules')->has('prices.rows.data', 2));
        $this->put($to, $send)->assertSessionHasErrors('parts');
        $this->put($to, $send + ['parts' => [$a->id]])->assertSessionHasNoErrors();
        $price = fn (Part $p) => (float) PriceListItem::where('price_list_id', $this->usual()->id)->where('part_id', $p->id)->value('price');
        $this->assertSame([192.0, 150.0, 900.0], [$price($a), $price($b), $price($c)]);
        $this->put($to, $send + ['all' => true])->assertSessionHasNoErrors();
        $this->assertSame([192.0, 176.0, 900.0], [$price($a), $price($b), $price($c)]); // never down by itself
        $this->assertSame([[null, 150.0], [150.0, 192.0]], PriceChange::where('part_id', $a->id)->where('kind', 'price')->orderBy('id')->get()->map(fn ($x) => [$x->old, $x->new])->all());

        // A buyer may load costs, and not touch the prices of the shop.
        $this->actingAs($this->person('Buyer'))->put($to, $send + ['all' => true])->assertForbidden();
        $this->get(route('suppliers.pricelists.changes', [$s, $new, 'tab' => 'prices']))->assertInertia(fn ($p) => $p->where('prices', null)->where('mayPrice', false));
    }

    public function test_a_trade_list_keeps_its_own_mark_up(): void
    {
        $s = $this->supplier();
        $a = $this->part('A', 150);
        $trade = PriceList::create(['name' => 'Garages', 'type' => 'trade', 'is_active' => true]);
        $group = CustomerGroup::create(['name' => 'Garages', 'price_list_id' => $trade->id]);
        PriceListItem::create(['price_list_id' => $trade->id, 'part_id' => $a->id, 'price' => 125]);
        $this->file($s, ['A' => 100], true);
        $new = $this->file($s, ['A' => 200]);
        $selling = app(SellingPriceUpdate::class);
        $this->assertSame(['same', 250.0], [$selling->usualWay($trade), $selling->rows($new, $trade, 'same')[0]['better']]);
        PriceRule::create(['markup_pct' => 60, 'rounding' => 'none', 'position' => 1, 'is_active' => true, 'customer_group_id' => $group->id]);
        $this->assertSame(320.0, $selling->rows($new, $trade, 'rules')[0]['better']);
    }

    public function test_switched_off_a_file_is_used_at_once_as_before(): void
    {
        $this->setSetting('feature.buy.price_updates', false);
        $s = $this->supplier();
        $this->part('AA-1');
        $this->actingAs($this->owner);
        $path = $this->post(route('suppliers.pricelists.preview', $s), ['file' => UploadedFile::fake()->createWithContent('new.csv', "Code,Price\nAA-1,50\n")])->viewData('page')['props']['preview']['path'];
        $this->post(route('suppliers.pricelists.store', $s), ['path' => $path, 'name' => 'Now', 'activate' => true, 'map' => ['supplier_part_number' => 0, 'cost_price' => 1]])->assertRedirect(route('suppliers.show', $s));
        $this->assertSame('active', SupplierPriceList::sole()->status);
        $this->get(route('suppliers.pricelists.index'))->assertForbidden();
        $this->get(route('suppliers.show', $s))->assertOk();
    }

    public function test_a_long_file_takes_few_questions_to_the_database(): void
    {
        $s = $this->supplier();
        $prices = [];
        foreach (range(1, 1500) as $n) {
            $prices["N-{$n}"] = $n;
        }
        $asked = 0;
        DB::listen(function () use (&$asked) {
            $asked++;
        });
        $list = $this->file($s, $prices);
        app(PriceFileService::class)->use($list);
        $this->assertLessThan(60, $asked);
    }
}

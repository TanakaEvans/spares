<?php

namespace Tests\Feature;

use App\Http\Middleware\HideCost;
use App\Models\Role;
use App\Models\SystemRoute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Cost and profit never leave the server for somebody who may not see them. */
class CostVisibilityTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    /** @return list<string> paths of cost fields that still hold a value */
    private function leaks(mixed $data, string $path = ''): array
    {
        $found = [];
        foreach (is_array($data) ? $data : [] as $key => $value) {
            if (in_array($key, HideCost::FIELDS, true) && $value !== null && ! is_bool($value)) {
                $found[] = "{$path}.{$key}";
            }
            $found = [...$found, ...$this->leaks($value, "{$path}.{$key}")];
        }

        return $found;
    }

    public function test_no_screen_outside_buying_sends_cost_to_somebody_who_may_not_see_it(): void
    {
        $role = Role::create(['name' => 'All but cost']);
        $role->systemRoutes()->sync(SystemRoute::where('name', '!=', 'see.cost')->pluck('id'));
        $user = $this->person('All but cost');
        $this->sale($this->north, 2);
        $leaks = [];
        $seen = 0;
        foreach (Route::getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! in_array('GET', $r->methods(), true) || str_contains($r->uri(), '{') || ! preg_match('/^(sales|workshop|inventory|reports|customers|my-business\.overview|dashboard|search)/', $name) || str_starts_with($name, 'inventory.reorder') || str_contains($name, 'labels') || preg_match('/export|print/', $name)) {
                continue;
            }
            $res = $this->actingAs($user)->get(route($name, ['q' => 'OFFICE', 'branch_id' => $this->north->id]));
            if ($res->status() !== 200) {
                continue;
            }
            $page = preg_match('/data-page="([^"]*)"/', (string) $res->getContent(), $m) ? json_decode(html_entity_decode($m[1], ENT_QUOTES), true) : json_decode((string) $res->getContent(), true);
            $seen++;
            foreach ($this->leaks($page) as $l) {
                $leaks[] = "{$name}{$l}";
            }
        }
        $leaks = [...$leaks, ...array_map(fn ($l) => "part page{$l}", $this->leaks($this->get(route('inventory.parts.show', $this->part))->viewData('page')))];
        $this->assertSame([], $leaks);
        $this->assertGreaterThan(30, $seen);
    }

    public function test_the_till_still_blocks_selling_below_cost_without_saying_the_cost(): void
    {
        $cashier = $this->person('Cashier');
        $row = $this->actingAs($cashier)->getJson(route('sales.pos.part-lookup', ['q' => 'OFFICE-1']))->assertOk()->json();
        $this->assertSame([], $this->leaks($row));
        $row = $this->actingAs($this->owner)->getJson(route('sales.pos.part-lookup', ['q' => 'OFFICE-1']))->json();
        $this->assertNotSame([], $this->leaks($row));
    }

    public function test_downloads_leave_the_cost_columns_out(): void
    {
        $url = route('inventory.stock.export', ['format' => 'csv', 'branch_id' => $this->north->id]);
        $this->assertMatchesRegularExpression('/cost|value/i', $this->actingAs($this->owner)->get($url)->streamedContent());
        $role = Role::where('name', 'Cashier')->sole();
        $role->systemRoutes()->syncWithoutDetaching(SystemRoute::where('name', 'inventory.stock.export')->pluck('id'));
        $csv = $this->actingAs($this->person('Cashier'))->get($url)->assertOk()->streamedContent();
        $this->assertStringContainsString('OFFICE-1', $csv);
        $this->assertDoesNotMatchRegularExpression('/cost|value/i', strtok($csv, "\n"));
    }
}

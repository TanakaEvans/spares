<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\PartCategory;
use App\Services\PartWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Staff type the correct word; supplier lists are misspelt and shortened.
 * Both must find the part (config/search_synonyms.php).
 */
class PartSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $category = PartCategory::create(['name' => 'Brakes', 'code' => 'BRK', 'sort_order' => 1]);
        foreach (['D1' => 'BREAK PADS FRONT - FORD FIESTA/MAZDA 1997', 'D2' => 'BREAK PADS REAR - TOY 1995', 'D3' => 'CHECK VALVE FUEL', 'D4' => 'VW GOLF TIE ROD ENDS', 'D5' => 'TOYSHOP KEYRING'] as $number => $description) {
            Part::factory()->create(['part_number' => $number, 'description' => $description, 'brand_id' => null, 'category_id' => $category->id, 'is_active' => true]);
        }
    }

    private function find(string $term): array
    {
        return Part::search($term)->orderBy('part_number')->pluck('part_number')->all();
    }

    public function test_correct_spelling_finds_misspelt_parts_and_the_other_way_round(): void
    {
        $this->assertSame(['D1', 'D2'], $this->find('brake pads'));
        $this->assertSame(['D1', 'D2'], $this->find('BREAK PADS'));
        $this->assertSame(['D1'], $this->find('ford brake pad'));
    }

    public function test_full_car_names_find_short_ones(): void
    {
        $this->assertSame(['D2'], $this->find('toyota'));
        $this->assertSame(['D4'], $this->find('volkswagen golf'));
        $this->assertSame(['D4'], $this->find('tie rods end'));
    }

    public function test_short_names_match_whole_words_only(): void
    {
        $this->assertSame([], $this->find('chevrolet'), '"CHE" must not match CHECK VALVE.');
        $this->assertNotContains('D5', $this->find('toyota'), '"TOY" must not match TOYSHOP.');
    }

    public function test_parts_loaded_together_are_found_afterwards(): void
    {
        $id = Part::where('part_number', 'D3')->value('id');
        PartWords::together(function () use ($id) {
            foreach (['ONE', 'TWO CLIP'] as $text) {
                Part::find($id)->update(['description' => $text]);
            }
        });
        $this->assertSame(['D3'], $this->find('two clip'));
        Part::find($id)->update(['description' => 'THREE']);
        $this->assertSame(['D3'], $this->find('three'));
    }
}

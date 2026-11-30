<?php

namespace Tests\Feature\Catalog\Models;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MicrogreenTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_factory_creates_records_with_expected_table_mapping_and_attributes(): void
    {
        $microgreen = Microgreen::factory()->create([
            'name' => 'Broccoli',
            'slug' => 'broccoli',
            'description' => 'Crisp and vibrant.',
            'is_available' => true,
            'sort_order' => 1,
        ]);

        $this->assertModelExists($microgreen);
        $this->assertSame('microgreens', $microgreen->getTable());
        $this->assertSame('Broccoli', $microgreen->name);
        $this->assertSame('broccoli', $microgreen->slug);
        $this->assertSame('Crisp and vibrant.', $microgreen->description);
        $this->assertTrue($microgreen->is_available);
        $this->assertSame(1, $microgreen->sort_order);
        $this->assertDatabaseHas('microgreens', [
            'id' => $microgreen->id,
            'name' => 'Broccoli',
            'slug' => 'broccoli',
            'is_available' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_rejects_duplicate_slugs(): void
    {
        Microgreen::factory()->create(['slug' => 'broccoli']);

        $this->expectException(QueryException::class);

        Microgreen::factory()->create(['slug' => 'broccoli']);
    }

    public function test_available_scope_excludes_unavailable_records(): void
    {
        $available = Microgreen::factory()->available()->create(['slug' => 'available']);
        $unavailable = Microgreen::factory()->unavailable()->create(['slug' => 'unavailable']);

        $slugs = Microgreen::available()->pluck('slug')->all();

        $this->assertSame([$available->slug], $slugs);
        $this->assertFalse($unavailable->is_available);
    }

    public function test_factory_generates_unique_names_and_slugs(): void
    {
        $microgreens = Microgreen::factory()->count(5)->create();

        $this->assertSame(5, $microgreens->pluck('name')->unique()->count());
        $this->assertSame(5, $microgreens->pluck('slug')->unique()->count());
    }
}

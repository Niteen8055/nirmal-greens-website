<?php

namespace Tests\Feature\Catalog\Api;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MicrogreenEndpointTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_endpoint_is_publicly_accessible(): void
    {
        $this->getJson('/api/v1/catalog/microgreens')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_returns_available_records_only(): void
    {
        $available = Microgreen::factory()->available()->create(['slug' => 'available']);
        Microgreen::factory()->unavailable()->create(['slug' => 'unavailable']);

        $this->getJson('/api/v1/catalog/microgreens')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $available->id);
    }

    public function test_records_are_ordered_by_sort_order(): void
    {
        $second = Microgreen::factory()->create(['slug' => 'second', 'sort_order' => 2]);
        $first = Microgreen::factory()->create(['slug' => 'first', 'sort_order' => 1]);
        $third = Microgreen::factory()->create(['slug' => 'third', 'sort_order' => 3]);

        $this->getJson('/api/v1/catalog/microgreens')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id)
            ->assertJsonPath('data.2.id', $third->id);
    }

    public function test_equal_sort_order_is_ordered_by_id(): void
    {
        $first = Microgreen::factory()->create(['slug' => 'first', 'sort_order' => 5]);
        $second = Microgreen::factory()->create(['slug' => 'second', 'sort_order' => 5]);

        $this->getJson('/api/v1/catalog/microgreens')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }

    public function test_response_matches_contract_and_preserves_null_description(): void
    {
        $microgreen = Microgreen::factory()->create([
            'name' => 'Broccoli',
            'slug' => 'broccoli',
            'description' => null,
        ]);

        $this->getJson('/api/v1/catalog/microgreens')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'id' => $microgreen->id,
                        'name' => 'Broccoli',
                        'slug' => 'broccoli',
                        'description' => null,
                    ],
                ],
            ]);
    }
}

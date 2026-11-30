<?php

namespace Tests\Feature\Database\Seeders;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Database\Seeders\MicrogreenSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MicrogreenSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeds_six_approved_varieties_in_deterministic_order(): void
    {
        $this->seed(MicrogreenSeeder::class);

        $microgreens = Microgreen::orderBy('sort_order')->get();

        $this->assertCount(6, $microgreens);
        $this->assertSame(
            ['Broccoli', 'Pink Radish', 'Mustard', 'Fenugreek', 'Sunflower', 'Spinach'],
            $microgreens->pluck('name')->all(),
        );
        $this->assertSame(
            ['broccoli', 'pink-radish', 'mustard', 'fenugreek', 'sunflower', 'spinach'],
            $microgreens->pluck('slug')->all(),
        );
        $this->assertSame([1, 2, 3, 4, 5, 6], $microgreens->pluck('sort_order')->all());
        $this->assertSame([true, true, true, true, true, true], $microgreens->pluck('is_available')->all());
    }

    public function test_seeder_does_not_duplicate_records_when_run_again(): void
    {
        $this->seed(MicrogreenSeeder::class);
        $this->seed(MicrogreenSeeder::class);

        $this->assertDatabaseCount('microgreens', 6);
        $this->assertSame(1, Microgreen::where('slug', 'broccoli')->count());
        $this->assertSame(1, Microgreen::where('slug', 'spinach')->count());
    }
}

<?php

namespace Database\Seeders;

use App\Domain\Catalog\Infrastructure\Persistence\Eloquent\Microgreen;
use Illuminate\Database\Seeder;

class MicrogreenSeeder extends Seeder
{
    public function run(): void
    {
        $microgreens = [
            ['name' => 'Broccoli', 'slug' => 'broccoli'],
            ['name' => 'Pink Radish', 'slug' => 'pink-radish'],
            ['name' => 'Mustard', 'slug' => 'mustard'],
            ['name' => 'Fenugreek', 'slug' => 'fenugreek'],
            ['name' => 'Sunflower', 'slug' => 'sunflower'],
            ['name' => 'Spinach', 'slug' => 'spinach'],
        ];

        foreach ($microgreens as $index => $microgreen) {
            Microgreen::updateOrCreate(
                ['slug' => $microgreen['slug']],
                [
                    ...$microgreen,
                    'description' => null,
                    'is_available' => true,
                    'sort_order' => $index + 1,
                ],
            );
        }
    }
}

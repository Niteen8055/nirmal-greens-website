<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DeliveryWindowSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('delivery_windows')->upsert([
            [
                'code' => 'MORNING',
                'name' => 'Morning',
                'start_time' => '06:00:00',
                'end_time' => '10:00:00',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'EVENING',
                'name' => 'Evening',
                'start_time' => '17:00:00',
                'end_time' => '21:00:00',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['code'], ['name', 'start_time', 'end_time', 'is_active', 'updated_at']);
    }
}

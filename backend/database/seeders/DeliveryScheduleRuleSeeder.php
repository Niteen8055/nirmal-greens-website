<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DeliveryScheduleRuleSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rules = [
            ['booking_weekday' => 1, 'cutoff_time' => '12:00:00', 'cutoff_condition' => 'before', 'target_weekday' => 1, 'is_active' => true],
            ['booking_weekday' => 1, 'cutoff_time' => '12:00:00', 'cutoff_condition' => 'at_or_after', 'target_weekday' => 3, 'is_active' => true],
            ['booking_weekday' => 2, 'cutoff_time' => null, 'cutoff_condition' => 'any', 'target_weekday' => 3, 'is_active' => true],
            ['booking_weekday' => 3, 'cutoff_time' => null, 'cutoff_condition' => 'any', 'target_weekday' => 5, 'is_active' => true],
            ['booking_weekday' => 4, 'cutoff_time' => null, 'cutoff_condition' => 'any', 'target_weekday' => 5, 'is_active' => true],
            ['booking_weekday' => 5, 'cutoff_time' => '12:00:00', 'cutoff_condition' => 'before', 'target_weekday' => 5, 'is_active' => true],
            ['booking_weekday' => 5, 'cutoff_time' => '12:00:00', 'cutoff_condition' => 'at_or_after', 'target_weekday' => null, 'is_active' => false],
            ['booking_weekday' => 6, 'cutoff_time' => null, 'cutoff_condition' => 'any', 'target_weekday' => 6, 'is_active' => true],
            ['booking_weekday' => 7, 'cutoff_time' => null, 'cutoff_condition' => 'any', 'target_weekday' => 7, 'is_active' => true],
        ];

        DB::table('delivery_schedule_rules')->upsert(
            array_map(fn (array $rule): array => [
                ...$rule,
                'target_week_offset' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ], $rules),
            ['booking_weekday', 'cutoff_condition'],
            ['cutoff_time', 'target_week_offset', 'target_weekday', 'is_active', 'updated_at'],
        );
    }
}

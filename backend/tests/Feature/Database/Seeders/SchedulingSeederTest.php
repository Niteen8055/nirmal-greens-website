<?php

namespace Tests\Feature\Database\Seeders;

use Database\Seeders\DeliveryScheduleRuleSeeder;
use Database\Seeders\DeliveryWindowSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchedulingSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_delivery_windows_are_seeded_idempotently(): void
    {
        $this->seed(DeliveryWindowSeeder::class);
        $this->seed(DeliveryWindowSeeder::class);

        $windows = DB::table('delivery_windows')->orderBy('code')->get();

        $this->assertCount(2, $windows);
        $this->assertSame(['EVENING', 'MORNING'], $windows->pluck('code')->all());
        $this->assertSame('17:00:00', $windows->firstWhere('code', 'EVENING')->start_time);
        $this->assertSame('21:00:00', $windows->firstWhere('code', 'EVENING')->end_time);
        $this->assertSame('06:00:00', $windows->firstWhere('code', 'MORNING')->start_time);
        $this->assertSame('10:00:00', $windows->firstWhere('code', 'MORNING')->end_time);
        $this->assertSame([true, true], $windows->pluck('is_active')->map(fn ($value) => (bool) $value)->all());
    }

    public function test_schedule_rules_cover_defined_branches_and_leave_friday_afternoon_inactive(): void
    {
        $this->seed(DeliveryScheduleRuleSeeder::class);
        $this->seed(DeliveryScheduleRuleSeeder::class);

        $rules = DB::table('delivery_schedule_rules')->orderBy('id')->get();

        $this->assertCount(9, $rules);
        $this->assertSame(['before', 'at_or_after'], $rules->where('booking_weekday', 1)->pluck('cutoff_condition')->values()->all());
        $this->assertSame(1, (int) $rules->firstWhere(fn ($rule) => $rule->booking_weekday === 1 && $rule->cutoff_condition === 'before')->target_weekday);
        $this->assertSame(3, (int) $rules->firstWhere(fn ($rule) => $rule->booking_weekday === 1 && $rule->cutoff_condition === 'at_or_after')->target_weekday);
        $this->assertSame([3, 5, 5, 6, 7], $rules->whereIn('booking_weekday', [2, 3, 4, 6, 7])->pluck('target_weekday')->map(fn ($value) => (int) $value)->all());

        $fridayAfter = $rules->firstWhere(fn ($rule) => $rule->booking_weekday === 5 && $rule->cutoff_condition === 'at_or_after');

        $this->assertNull($fridayAfter->target_weekday);
        $this->assertFalse((bool) $fridayAfter->is_active);
        $this->assertSame([1], $rules->pluck('target_week_offset')->map(fn ($value) => (int) $value)->unique()->values()->all());
        $this->assertSame(8, $rules->where('is_active', true)->count());
    }
}

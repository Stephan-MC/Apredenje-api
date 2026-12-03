<?php

namespace Database\Factories;

use App\Models\AcademicPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicPeriod>
 */
class AcademicPeriodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = fake()->dateTimeBetween('2026-01-01', '2028-06-01');
        $endDate = (clone $startDate)->modify('+4 months');

        return [
            'name' => sprintf('%s Term %d (%s)', $startDate->format('Y'), fake()->numberBetween(1, 3), fake()->unique()->bothify('??-###')),
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
        ];
    }
}

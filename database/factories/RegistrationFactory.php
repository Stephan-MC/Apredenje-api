<?php

namespace Database\Factories;

use App\Models\AcademicPeriod;
use App\Models\Registration;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Registration>
 */
class RegistrationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trainee_id' => Trainee::factory(),
            'training_id' => Training::factory(),
            'academic_period_id' => AcademicPeriod::factory(),
            'registrar_id' => Staff::factory(),
            'fee' => fake()->randomElement([150, 250, 350, 500]),
            'fee_reason' => fake()->optional(0.3)->randomElement([
                'Early bird discount',
                'Scholarship reduction',
                'Group enrollment rate',
            ]),
        ];
    }

    /**
     * Indicate that the registration has no assigned registrar.
     */
    public function withoutRegistrar(): static
    {
        return $this->state(fn (array $attributes): array => [
            'registrar_id' => null,
        ]);
    }
}

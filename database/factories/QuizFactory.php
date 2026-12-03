<?php

namespace Database\Factories;

use App\Models\AcademicPeriod;
use App\Models\Quiz;
use App\Models\Training;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'training_id' => Training::factory(),
            'academic_period_id' => AcademicPeriod::factory(),
            'mark' => fake()->randomElement([20, 50, 100]),
        ];
    }
}

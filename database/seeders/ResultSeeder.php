<?php

namespace Database\Seeders;

use App\Models\Registration;
use App\Models\Result;
use Illuminate\Database\Seeder;

class ResultSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $registrations = Registration::query()->with('training.quizzes')->get();
        $created = 0;

        foreach ($registrations as $registration) {
            $quizzes = $registration->training?->quizzes
                ?->where('academic_period_id', $registration->academic_period_id)
                ?? collect();

            foreach ($quizzes as $quiz) {
                Result::factory()->create([
                    'registration_id' => $registration->id,
                    'quiz_id' => $quiz->id,
                    'mark' => fake()->numberBetween(0, $quiz->mark),
                ]);
                $created++;
            }
        }

        if ($created === 0) {
            Result::factory()->count(5)->create();
        }
    }
}

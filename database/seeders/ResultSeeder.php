<?php

namespace Database\Seeders;

use App\Models\Enrollment;
use App\Models\Result;
use Illuminate\Database\Seeder;

class ResultSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $enrollments = Enrollment::query()->with('training.quizzes')->get();
        $created = 0;

        foreach ($enrollments as $enrollment) {
            $quizzes = $enrollment->training?->quizzes
                ?->where('academic_period_id', $enrollment->academic_period_id)
                ?? collect();

            foreach ($quizzes as $quiz) {
                Result::factory()->create([
                    'enrollment_id' => $enrollment->id,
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

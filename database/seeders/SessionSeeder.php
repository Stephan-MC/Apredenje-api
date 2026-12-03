<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\Session;
use App\Models\Training;
use Illuminate\Database\Seeder;

class SessionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $trainings = Training::query()->get();

        if ($trainings->isEmpty()) {
            $trainings = Training::factory()->count(3)->create();
        }

        $periods = AcademicPeriod::query()->get();

        if ($periods->isEmpty()) {
            $periods = AcademicPeriod::factory()->count(2)->create();
        }

        foreach ($trainings as $training) {
            for ($i = 0; $i < 2; $i++) {
                Session::factory()
                    ->for($training)
                    ->for($periods->get($i % $periods->count()))
                    ->create();
            }
        }
    }
}

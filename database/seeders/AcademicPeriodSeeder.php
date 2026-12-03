<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use Illuminate\Database\Seeder;

class AcademicPeriodSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach ([
            [
                'name' => '2026-2027 Semester 1',
                'start_date' => '2026-09-01',
                'end_date' => '2027-01-31',
            ],
            [
                'name' => '2026-2027 Semester 2',
                'start_date' => '2027-02-01',
                'end_date' => '2027-06-30',
            ],
            [
                'name' => '2027-2028 Semester 1',
                'start_date' => '2027-09-01',
                'end_date' => '2028-01-31',
            ],
        ] as $period) {
            AcademicPeriod::query()->firstOrCreate(
                ['name' => $period['name']],
                [
                    'start_date' => $period['start_date'],
                    'end_date' => $period['end_date'],
                ],
            );
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Staff;
use Illuminate\Database\Seeder;

class PaymentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $enrollments = Enrollment::query()->with('training')->get();

        if ($enrollments->isEmpty()) {
            Payment::factory()->count(5)->create();

            return;
        }

        $staff = Staff::query()->get();

        foreach ($enrollments as $enrollment) {
            $registrarId = $enrollment->registrar_id
                ?? ($staff->isNotEmpty() ? $staff->random()->id : Staff::factory()->create()->id);

            Payment::factory()->forEnrollment($enrollment)->create([
                'registrar_id' => $registrarId,
                'amount' => $enrollment->fee ?? $enrollment->training?->fee ?? 250,
            ]);
        }
    }
}

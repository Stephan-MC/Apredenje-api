<?php

namespace Database\Seeders;

use App\Models\Payment;
use App\Models\Registration;
use App\Models\Staff;
use Illuminate\Database\Seeder;

class PaymentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $registrations = Registration::query()->with('training')->get();

        if ($registrations->isEmpty()) {
            Payment::factory()->count(5)->create();

            return;
        }

        $staff = Staff::query()->get();

        foreach ($registrations as $registration) {
            $registrarId = $registration->registrar_id
                ?? ($staff->isNotEmpty() ? $staff->random()->id : Staff::factory()->create()->id);

            Payment::factory()->create([
                'registration_id' => $registration->id,
                'registrar_id' => $registrarId,
                'amount' => $registration->fee ?? $registration->training?->fee ?? 250,
            ]);
        }
    }
}

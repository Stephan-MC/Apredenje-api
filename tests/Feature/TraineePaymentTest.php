<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

describe('trainee.payment nested resource', function () {
    test('lists a trainee payments grouped by training for admins, super-admins, and the trainee themselves', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();

        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        $alphaTraining = Training::factory()->for($trainer, 'trainer')->create(['title' => 'Alpha Course']);
        $betaTraining = Training::factory()->for($trainer, 'trainer')->create(['title' => 'Beta Course']);
        $unpaidTraining = Training::factory()->for($trainer, 'trainer')->create(['title' => 'Unpaid Course']);

        // Two registrations for the same training across different periods, both paid
        $alphaRegA = Registration::factory()->for($trainee, 'trainee')->for($alphaTraining)->for($periodA)->create(['fee' => 300]);
        $alphaRegB = Registration::factory()->for($trainee, 'trainee')->for($alphaTraining)->for($periodB)->create(['fee' => 300]);

        $alphaPayment1 = Payment::factory()->for($alphaRegA)->create(['amount' => 120]);
        $alphaPayment2 = Payment::factory()->for($alphaRegB)->create(['amount' => 180]);

        // Soft-deleted payment should be excluded
        $deletedPayment = Payment::factory()->for($alphaRegA)->create(['amount' => 50]);
        $deletedPayment->delete();

        // Single payment on betaTraining
        $betaReg = Registration::factory()->for($trainee, 'trainee')->for($betaTraining)->for($periodA)->create(['fee' => 250]);
        $betaPayment = Payment::factory()->for($betaReg)->create(['amount' => 250]);

        // Registration with no payments should not appear in groups
        Registration::factory()->for($trainee, 'trainee')->for($unpaidTraining)->for($periodA)->create(['fee' => 200]);

        // Another trainee's payment on alphaTraining must not leak into $trainee's groups
        $otherReg = Registration::factory()->for($otherTrainee, 'trainee')->for($alphaTraining)->for($periodA)->create(['fee' => 300]);
        Payment::factory()->for($otherReg)->create(['amount' => 300]);

        $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payments"))->assertUnauthorized();

        foreach ([$superAdmin, $admin, $trainee] as $actor) {
            Sanctum::actingAs($actor);

            $response = $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payments"))
                ->assertOk()
                ->assertJsonStructure([
                    'data' => [
                        '*' => [
                            'training' => ['id', 'title', 'code', 'trainer_id', 'fee'],
                            'total_paid',
                            'payments_count',
                            'payments' => [
                                '*' => ['id', 'registration_id', 'registrar_id', 'amount', 'registration'],
                            ],
                        ],
                    ],
                ]);

            $groups = collect($response->json('data'));

            expect($groups)->toHaveCount(2);
            expect($groups->pluck('training.id')->all())->toBe([$alphaTraining->id, $betaTraining->id]);

            $alphaGroup = $groups->firstWhere('training.id', $alphaTraining->id);
            expect($alphaGroup['total_paid'])->toEqual(300)
                ->and($alphaGroup['payments_count'])->toBe(2)
                ->and(collect($alphaGroup['payments'])->pluck('id')->all())
                ->toEqualCanonicalizing([$alphaPayment1->id, $alphaPayment2->id]);

            $betaGroup = $groups->firstWhere('training.id', $betaTraining->id);
            expect($betaGroup['total_paid'])->toEqual(250)
                ->and($betaGroup['payments_count'])->toBe(1)
                ->and(collect($betaGroup['payments'])->pluck('id')->all())
                ->toBe([$betaPayment->id]);
        }

        // Optional academic_period_id filter narrows grouped payments to that period
        Sanctum::actingAs($trainee);

        $filtered = $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payments?academic_period_id={$periodB->id}"))
            ->assertOk();

        expect($filtered->json('data'))->toHaveCount(1)
            ->and($filtered->json('data.0.training.id'))->toBe($alphaTraining->id)
            ->and($filtered->json('data.0.total_paid'))->toEqual(180)
            ->and($filtered->json('data.0.payments_count'))->toBe(1)
            ->and($filtered->json('data.0.payments.0.id'))->toBe($alphaPayment2->id);

        // Invalid academic_period_id returns 422
        $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payments?academic_period_id=not-a-ulid"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        // Trainee still cannot list global payments
        $this->getJson($this->apiUrl('/payments'))->assertForbidden();

        // Other trainee, trainer, and staff cannot view this trainee's payments
        foreach ([$otherTrainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payments"))->assertForbidden();
        }
    });

    test('shows a single payment scoped to the trainee for admins, super-admins, and the trainee themselves', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();

        $training = Training::factory()->for($trainer, 'trainer')->create();
        $registration = Registration::factory()->for($trainee, 'trainee')->for($training)->create();
        $payment = Payment::factory()->for($registration)->create(['amount' => 175]);

        $deletedPayment = Payment::factory()->for($registration)->create(['amount' => 50]);
        $deletedPayment->delete();

        $otherRegistration = Registration::factory()->for($otherTrainee, 'trainee')->for($training)->create();
        $otherPayment = Payment::factory()->for($otherRegistration)->create(['amount' => 200]);

        foreach ([$superAdmin, $admin, $trainee] as $actor) {
            Sanctum::actingAs($actor);

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$payment->id}"))
                ->assertOk()
                ->assertJsonPath('id', $payment->id)
                ->assertJsonPath('registration_id', $registration->id)
                ->assertJsonPath('training.id', $training->id);

            // Payment belonging to another trainee or soft-deleted returns 404 via scoped binding
            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$otherPayment->id}"))
                ->assertNotFound();

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$deletedPayment->id}"))
                ->assertNotFound();
        }

        foreach ([$otherTrainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$payment->id}"))
                ->assertForbidden();
        }
    });

    test('does not expose store, update, or destroy routes on trainee.payment', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $registration = Registration::factory()->for($trainee, 'trainee')->create();
        $payment = Payment::factory()->for($registration)->create();

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/payment"), [
            'registration_id' => $registration->id,
            'amount' => 100,
        ])->assertNotFound();

        $this->putJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$payment->id}"), [
            'amount' => 200,
        ])->assertMethodNotAllowed();

        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$payment->id}"), [
            'amount' => 200,
        ])->assertMethodNotAllowed();

        $this->deleteJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$payment->id}"))
            ->assertMethodNotAllowed();
    });
});

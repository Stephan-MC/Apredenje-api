<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Enrollment;
use App\Models\Payment;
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
    test('lists a trainee enrollment payments grouped by training for admins, super-admins, and the trainee themselves', function () {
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

        // Two enrollments for the same training across different periods, both paid
        $alphaEnrollA = Enrollment::factory()->for($trainee, 'trainee')->for($alphaTraining)->for($periodA)->create(['fee' => 300]);
        $alphaEnrollB = Enrollment::factory()->for($trainee, 'trainee')->for($alphaTraining)->for($periodB)->create(['fee' => 300]);

        $alphaPayment1 = Payment::factory()->forEnrollment($alphaEnrollA)->create(['amount' => 120]);
        $alphaPayment2 = Payment::factory()->forEnrollment($alphaEnrollB)->create(['amount' => 180]);

        // Soft-deleted payment should be excluded
        $deletedPayment = Payment::factory()->forEnrollment($alphaEnrollA)->create(['amount' => 50]);
        $deletedPayment->delete();

        // Direct trainee registration payment should not appear in training groups
        Payment::factory()->forTrainee($trainee)->create(['amount' => 25]);

        // Single payment on betaTraining
        $betaEnroll = Enrollment::factory()->for($trainee, 'trainee')->for($betaTraining)->for($periodA)->create(['fee' => 250]);
        $betaPayment = Payment::factory()->forEnrollment($betaEnroll)->create(['amount' => 250]);

        // Enrollment with no payments should not appear in groups
        Enrollment::factory()->for($trainee, 'trainee')->for($unpaidTraining)->for($periodA)->create(['fee' => 200]);

        // Another trainee's payment on alphaTraining must not leak into $trainee's groups
        $otherEnroll = Enrollment::factory()->for($otherTrainee, 'trainee')->for($alphaTraining)->for($periodA)->create(['fee' => 300]);
        Payment::factory()->forEnrollment($otherEnroll)->create(['amount' => 300]);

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
                                '*' => ['id', 'payable_type', 'payable_id', 'registrar_id', 'amount', 'payable'],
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

    test('shows a single enrollment or registration payment scoped to the trainee', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();

        $training = Training::factory()->for($trainer, 'trainer')->create();
        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->for($training)->create();
        $enrollmentPayment = Payment::factory()->forEnrollment($enrollment)->create(['amount' => 175]);
        $registrationPayment = Payment::factory()->forTrainee($trainee)->create(['amount' => 30]);

        $deletedPayment = Payment::factory()->forEnrollment($enrollment)->create(['amount' => 50]);
        $deletedPayment->delete();

        $otherEnrollment = Enrollment::factory()->for($otherTrainee, 'trainee')->for($training)->create();
        $otherPayment = Payment::factory()->forEnrollment($otherEnrollment)->create(['amount' => 200]);

        foreach ([$superAdmin, $admin, $trainee] as $actor) {
            Sanctum::actingAs($actor);

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$enrollmentPayment->id}"))
                ->assertOk()
                ->assertJsonPath('id', $enrollmentPayment->id)
                ->assertJsonPath('payable_type', 'enrollment')
                ->assertJsonPath('payable_id', $enrollment->id)
                ->assertJsonPath('training.id', $training->id);

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$registrationPayment->id}"))
                ->assertOk()
                ->assertJsonPath('id', $registrationPayment->id)
                ->assertJsonPath('payable_type', 'trainee')
                ->assertJsonPath('payable_id', $trainee->id);

            // Payment belonging to another trainee or soft-deleted returns 404
            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$otherPayment->id}"))
                ->assertNotFound();

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$deletedPayment->id}"))
                ->assertNotFound();
        }

        foreach ([$otherTrainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl("/trainee/{$trainee->id}/payment/{$enrollmentPayment->id}"))
                ->assertForbidden();
        }
    });

    test('does not expose store, update, or destroy routes on trainee.payment', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->create();
        $payment = Payment::factory()->forEnrollment($enrollment)->create();

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/payment"), [
            'payable_type' => 'enrollment',
            'payable_id' => $enrollment->id,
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

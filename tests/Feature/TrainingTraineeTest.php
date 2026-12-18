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

describe('training.trainee index and show endpoints', function () {
    test('lists enrolled trainees for admin, super-admin, and the training trainer with optional academic period filtering', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $ownerTrainer = Trainer::factory()->create();
        $otherTrainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();

        $training = Training::factory()->for($ownerTrainer, 'trainer')->create();
        $otherTraining = Training::factory()->for($otherTrainer, 'trainer')->create();

        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        $enrolledBothPeriods = Trainee::factory()->create();
        $enrolledPeriodBOnly = Trainee::factory()->create();
        $enrolledOtherTraining = Trainee::factory()->create();

        Registration::factory()->for($enrolledBothPeriods, 'trainee')->for($training)->for($periodA)->create();
        Registration::factory()->for($enrolledBothPeriods, 'trainee')->for($training)->for($periodB)->create();
        Registration::factory()->for($enrolledPeriodBOnly, 'trainee')->for($training)->for($periodB)->create();
        Registration::factory()->for($enrolledOtherTraining, 'trainee')->for($otherTraining)->for($periodA)->create();

        $this->getJson($this->apiUrl("/training/{$training->id}/trainees"))->assertUnauthorized();

        foreach ([$superAdmin, $admin, $ownerTrainer] as $actor) {
            Sanctum::actingAs($actor);

            $response = $this->getJson($this->apiUrl("/training/{$training->id}/trainees"))
                ->assertOk()
                ->assertJsonStructure([
                    'data' => [
                        '*' => ['id', 'first_name', 'last_name', 'email', 'created_at', 'updated_at'],
                    ],
                ]);

            expect($response->json('data'))->toHaveCount(2);
            expect(collect($response->json('data'))->pluck('id')->all())
                ->toEqualCanonicalizing([$enrolledBothPeriods->id, $enrolledPeriodBOnly->id]);

            $filtered = $this->getJson($this->apiUrl("/training/{$training->id}/trainees?academic_period_id={$periodA->id}"))
                ->assertOk();

            expect(collect($filtered->json('data'))->pluck('id')->all())
                ->toBe([$enrolledBothPeriods->id]);
        }

        Sanctum::actingAs($admin);
        $this->getJson($this->apiUrl("/training/{$training->id}/trainees?academic_period_id=not-a-ulid"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        foreach ([$otherTrainer, $staff, $enrolledBothPeriods] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl("/training/{$training->id}/trainees"))->assertForbidden();
        }
    });

    test('shows an enrolled trainee only for admins and the training trainer and scopes binding to the training', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $ownerTrainer = Trainer::factory()->create();
        $otherTrainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();

        $training = Training::factory()->for($ownerTrainer, 'trainer')->create();
        $otherTraining = Training::factory()->for($otherTrainer, 'trainer')->create();
        $period = AcademicPeriod::factory()->create();

        $enrolledTrainee = Trainee::factory()->create();
        $unenrolledTrainee = Trainee::factory()->create();

        // Enroll the same trainee in both trainings to verify otherTrainer still cannot view via $training.
        Registration::factory()->for($enrolledTrainee, 'trainee')->for($training)->for($period)->create();
        Registration::factory()->for($enrolledTrainee, 'trainee')->for($otherTraining)->for($period)->create();

        foreach ([$superAdmin, $admin, $ownerTrainer] as $actor) {
            Sanctum::actingAs($actor);

            $this->getJson($this->apiUrl("/training/{$training->id}/trainee/{$enrolledTrainee->id}"))
                ->assertOk()
                ->assertJsonPath('id', $enrolledTrainee->id)
                ->assertJsonPath('email', $enrolledTrainee->email);

            $this->getJson($this->apiUrl("/training/{$training->id}/trainee/{$unenrolledTrainee->id}"))
                ->assertNotFound();
        }

        foreach ([$otherTrainer, $staff, $enrolledTrainee] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl("/training/{$training->id}/trainee/{$enrolledTrainee->id}"))
                ->assertForbidden();
        }
    });
});

describe('training.trainee store, update, and destroy endpoints', function () {
    test('enrolls an existing trainee into a training for admins only and validates uniqueness and role', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $ownerTrainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();

        $training = Training::factory()->for($ownerTrainer, 'trainer')->create();
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();
        $trainee = Trainee::factory()->create();

        foreach ([$ownerTrainer, $staff, $trainee] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->postJson($this->apiUrl("/training/{$training->id}/trainee"), [
                'trainee_id' => $trainee->id,
                'academic_period_id' => $periodA->id,
            ])->assertForbidden();
        }

        Sanctum::actingAs($admin);

        // Non-trainee user ULID is rejected
        $this->postJson($this->apiUrl("/training/{$training->id}/trainee"), [
            'trainee_id' => $ownerTrainer->id,
            'academic_period_id' => $periodA->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['trainee_id']);

        // Valid enrollment succeeds with 201 and TraineeResource payload
        $this->postJson($this->apiUrl("/training/{$training->id}/trainee"), [
            'trainee_id' => $trainee->id,
            'academic_period_id' => $periodA->id,
            'fee' => 250.5,
            'fee_reason' => 'Early bird discount',
        ])
            ->assertCreated()
            ->assertJsonPath('id', $trainee->id)
            ->assertJsonPath('email', $trainee->email);

        $this->assertDatabaseHas('registrations', [
            'trainee_id' => $trainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $periodA->id,
            'registrar_id' => $admin->id,
            'fee' => 250.5,
            'fee_reason' => 'Early bird discount',
        ]);

        // Duplicate enrollment for the same training + academic period is rejected
        $this->postJson($this->apiUrl("/training/{$training->id}/trainee"), [
            'trainee_id' => $trainee->id,
            'academic_period_id' => $periodA->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['trainee_id']);

        // Super-admin can enroll the same trainee in a different academic period
        Sanctum::actingAs($superAdmin);

        $this->postJson($this->apiUrl("/training/{$training->id}/trainee"), [
            'trainee_id' => $trainee->id,
            'academic_period_id' => $periodB->id,
        ])
            ->assertCreated()
            ->assertJsonPath('id', $trainee->id);

        expect(Registration::query()
            ->where('trainee_id', $trainee->id)
            ->where('training_id', $training->id)
            ->count())->toBe(2);
    });

    test('updates enrollment fee, fee_reason, and academic period for admins only and handles multi-period disambiguation', function () {
        $admin = Admin::factory()->create();
        $ownerTrainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();

        $training = Training::factory()->for($ownerTrainer, 'trainer')->create();
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();
        $periodC = AcademicPeriod::factory()->create();
        $trainee = Trainee::factory()->create();
        $unenrolledTrainee = Trainee::factory()->create();

        $enrollmentA = Registration::factory()
            ->for($trainee, 'trainee')
            ->for($training)
            ->for($periodA)
            ->create(['fee' => 300, 'fee_reason' => null]);

        foreach ([$ownerTrainer, $staff, $trainee] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->patchJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}"), [
                'fee' => 150,
            ])->assertForbidden();
        }

        Sanctum::actingAs($admin);

        // Unenrolled trainee returns 404
        $this->patchJson($this->apiUrl("/training/{$training->id}/trainee/{$unenrolledTrainee->id}"), [
            'fee' => 150,
        ])->assertNotFound();

        // Single enrollment update succeeds
        $this->patchJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}"), [
            'academic_period_id' => $periodB->id,
            'fee' => 175,
            'fee_reason' => 'Scholarship',
        ])
            ->assertOk()
            ->assertJsonPath('id', $trainee->id);

        expect($enrollmentA->fresh())
            ->academic_period_id->toBe($periodB->id)
            ->fee->toEqual(175)
            ->fee_reason->toBe('Scholarship');

        // Add second enrollment in periodA to test multi-period disambiguation
        $enrollmentSecond = Registration::factory()
            ->for($trainee, 'trainee')
            ->for($training)
            ->for($periodA)
            ->create(['fee' => 400]);

        // Ambiguous update without current_academic_period_id fails with 422
        $this->patchJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}"), [
            'fee' => 200,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_academic_period_id']);

        // Colliding target academic_period_id fails with 422
        $this->patchJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}"), [
            'current_academic_period_id' => $periodA->id,
            'academic_period_id' => $periodB->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        // Targeted update with current_academic_period_id succeeds
        $this->patchJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}"), [
            'current_academic_period_id' => $periodA->id,
            'academic_period_id' => $periodC->id,
            'fee' => 225,
            'fee_reason' => 'Group rate',
        ])->assertOk();

        expect($enrollmentSecond->fresh())
            ->academic_period_id->toBe($periodC->id)
            ->fee->toEqual(225)
            ->fee_reason->toBe('Group rate');
    });

    test('unenrolls a trainee without payments, supports academic_period_id scoping, and blocks deletion with 409 when payments exist', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $ownerTrainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();

        $training = Training::factory()->for($ownerTrainer, 'trainer')->create();
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();
        $trainee = Trainee::factory()->create();

        $enrollmentA = Registration::factory()->for($trainee, 'trainee')->for($training)->for($periodA)->create();
        $enrollmentB = Registration::factory()->for($trainee, 'trainee')->for($training)->for($periodB)->create();

        foreach ([$ownerTrainer, $staff, $trainee] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->deleteJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}?academic_period_id=not-a-ulid"))
                ->assertForbidden();
        }

        // Attach a payment to enrollmentA
        Payment::factory()->for($enrollmentA)->create();

        // Both admin and super-admin are blocked with 409 when deleting all enrollments (atomic: enrollmentB is also preserved)
        foreach ([$admin, $superAdmin] as $actor) {
            Sanctum::actingAs($actor);

            $this->deleteJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}"))
                ->assertStatus(409)
                ->assertJsonPath('message', 'Cannot delete a registration that has payments');

            $this->assertModelExists($enrollmentA);
            $this->assertModelExists($enrollmentB);
        }

        // Deleting only periodB (which has no payments) succeeds while leaving periodA and the trainee intact
        Sanctum::actingAs($admin);

        $this->deleteJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}?academic_period_id={$periodB->id}"))
            ->assertNoContent();

        $this->assertModelMissing($enrollmentB);
        $this->assertModelExists($enrollmentA);
        $this->assertModelExists($trainee);

        // Deleting periodB again returns 404
        $this->deleteJson($this->apiUrl("/training/{$training->id}/trainee/{$trainee->id}?academic_period_id={$periodB->id}"))
            ->assertNotFound();

        // A trainee with no payments can be completely unenrolled without deleting the trainee user
        $cleanTrainee = Trainee::factory()->create();
        $cleanEnrollment = Registration::factory()->for($cleanTrainee, 'trainee')->for($training)->for($periodA)->create();

        $this->deleteJson($this->apiUrl("/training/{$training->id}/trainee/{$cleanTrainee->id}"))
            ->assertNoContent();

        $this->assertModelMissing($cleanEnrollment);
        $this->assertModelExists($cleanTrainee);

        $this->getJson($this->apiUrl("/training/{$training->id}/trainee/{$cleanTrainee->id}"))
            ->assertNotFound();
    });
});

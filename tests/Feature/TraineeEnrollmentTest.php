<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
    Mail::fake();
});

describe('trainee.enrollment store endpoint', function () {
    test('enrolls a trainee for admins and super-admins and defaults fee to training fee', function (Closure $createActor) {
        $actor = $createActor();
        $trainee = Trainee::factory()->create();
        $training = Training::factory()->create([
            'fee' => 500,
        ]);
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        Sanctum::actingAs($actor);

        $response = $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), [
            'training_id' => $training->id,
            'academic_period_id' => $periodA->id,
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'trainee_id',
                'training_id',
                'academic_period_id',
                'registrar_id',
                'fee',
                'fee_reason',
                'training' => ['id', 'fee'],
            ])
            ->assertJsonPath('trainee_id', $trainee->id)
            ->assertJsonPath('training_id', $training->id)
            ->assertJsonPath('academic_period_id', $periodA->id)
            ->assertJsonPath('registrar_id', $actor->id)
            ->assertJsonPath('fee', 500);

        $enrollmentId = $response->json('id');

        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollmentId,
            'trainee_id' => $trainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $periodA->id,
            'registrar_id' => $actor->id,
            'fee' => 500,
            'fee_reason' => null,
        ]);

        expect(Payment::query()->count())->toBe(0);

        // Supports overriding fee and fee_reason on a new academic period
        $overrideResponse = $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), [
            'training_id' => $training->id,
            'academic_period_id' => $periodB->id,
            'fee' => 350,
            'fee_reason' => 'Scholarship reduction',
        ]);

        $overrideResponse->assertCreated()
            ->assertJsonPath('fee', 350)
            ->assertJsonPath('fee_reason', 'Scholarship reduction');
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);

    test('validates required fields and duplicate enrollments', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $training = Training::factory()->create([
            'fee' => 500,
        ]);
        $period = AcademicPeriod::factory()->create();

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id', 'academic_period_id']);

        // First valid enrollment succeeds
        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
        ])->assertCreated();

        // Duplicate enrollment for same trainee + training + academic period fails with 422
        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id']);

        expect(Enrollment::query()->count())->toBe(1);
    });

    test('enforces authentication and restricts enrollment creation to admins and super-admins', function () {
        $trainee = Trainee::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $training = Training::factory()->for($trainer, 'trainer')->create();
        $period = AcademicPeriod::factory()->create();

        $payload = [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
        ];

        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), $payload)
            ->assertUnauthorized();

        foreach ([$trainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->postJson($this->apiUrl("/trainee/{$trainee->id}/enrollment"), $payload)
                ->assertForbidden();
        }

        expect(Enrollment::query()->count())->toBe(0);
    });
});

describe('trainee.enrollment update endpoint', function () {
    test('updates a trainee enrollment for admins and super-admins and enforces scoped binding', function (Closure $createActor) {
        $actor = $createActor();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();
        $trainingA = Training::factory()->create(['fee' => 500]);
        $trainingB = Training::factory()->create(['fee' => 600]);
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        $enrollment = Enrollment::factory()
            ->for($trainee, 'trainee')
            ->for($trainingA)
            ->for($periodA)
            ->create(['fee' => 500, 'fee_reason' => null]);

        $otherEnrollment = Enrollment::factory()
            ->for($otherTrainee, 'trainee')
            ->for($trainingA)
            ->for($periodA)
            ->create();

        Sanctum::actingAs($actor);

        // Partial update of fee and fee_reason
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollment->id}"), [
            'fee' => 350,
            'fee_reason' => 'Merit discount',
        ])
            ->assertOk()
            ->assertJsonPath('id', $enrollment->id)
            ->assertJsonPath('fee', 350)
            ->assertJsonPath('fee_reason', 'Merit discount')
            ->assertJsonPath('training_id', $trainingA->id)
            ->assertJsonPath('academic_period_id', $periodA->id);

        // Update training_id and academic_period_id (keeping same enrollment)
        $this->putJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollment->id}"), [
            'training_id' => $trainingB->id,
            'academic_period_id' => $periodB->id,
        ])
            ->assertOk()
            ->assertJsonPath('training_id', $trainingB->id)
            ->assertJsonPath('training.id', $trainingB->id)
            ->assertJsonPath('academic_period_id', $periodB->id);

        expect($enrollment->fresh())
            ->training_id->toBe($trainingB->id)
            ->academic_period_id->toBe($periodB->id)
            ->fee->toEqual(350)
            ->fee_reason->toBe('Merit discount');

        // Scoped binding returns 404 when enrollment belongs to a different trainee
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$otherEnrollment->id}"), [
            'fee' => 100,
        ])->assertNotFound();
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);

    test('validates duplicate combinations, invalid values, and prevents lowering fee below total paid', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $trainingA = Training::factory()->create(['fee' => 500]);
        $trainingB = Training::factory()->create(['fee' => 600]);
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        $enrollmentA = Enrollment::factory()
            ->for($trainee, 'trainee')
            ->for($trainingA)
            ->for($periodA)
            ->create(['fee' => 500]);

        Enrollment::factory()
            ->for($trainee, 'trainee')
            ->for($trainingB)
            ->for($periodA)
            ->create(['fee' => 600]);

        Enrollment::factory()
            ->for($trainee, 'trainee')
            ->for($trainingA)
            ->for($periodB)
            ->create(['fee' => 500]);

        Payment::factory()->forEnrollment($enrollmentA)->create(['amount' => 200]);
        Payment::factory()->forEnrollment($enrollmentA)->create(['amount' => 50]);

        Sanctum::actingAs($admin);

        // Colliding training_id within the same academic period fails with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollmentA->id}"), [
            'training_id' => $trainingB->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id']);

        // Colliding academic_period_id for the same training fails with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollmentA->id}"), [
            'academic_period_id' => $periodB->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        // Lowering fee below total paid (250) fails with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollmentA->id}"), [
            'fee' => 200,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fee']);

        // Setting fee equal to total paid (250) succeeds
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollmentA->id}"), [
            'fee' => 250,
            'fee_reason' => 'Adjusted to paid amount',
        ])
            ->assertOk()
            ->assertJsonPath('fee', 250);

        // Invalid values fail with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollmentA->id}"), [
            'training_id' => 'not-a-ulid',
            'academic_period_id' => 'not-a-ulid',
            'fee' => -10,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id', 'academic_period_id', 'fee']);
    });

    test('enforces authentication and restricts enrollment updates to admins and super-admins', function () {
        $trainee = Trainee::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $training = Training::factory()->for($trainer, 'trainer')->create();
        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->for($training)->create(['fee' => 400]);

        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollment->id}"), [
            'fee' => 300,
        ])->assertUnauthorized();

        foreach ([$trainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$enrollment->id}"), [
                'fee' => 300,
            ])->assertForbidden();
        }

        expect($enrollment->fresh()->fee)->toEqual(400);
    });
});

describe('trainee.enrollment destroy endpoint', function () {
    test('unenrolls a trainee without payments, enforces scoped binding, and blocks deletion with 409 when payments exist', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $ownerTrainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();

        $training = Training::factory()->for($ownerTrainer, 'trainer')->create();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();

        $paidEnrollment = Enrollment::factory()->for($trainee, 'trainee')->for($training)->create();
        Payment::factory()->forEnrollment($paidEnrollment)->create();

        $unpaidEnrollment = Enrollment::factory()->for($trainee, 'trainee')->for($training)->create();
        $otherEnrollment = Enrollment::factory()->for($otherTrainee, 'trainee')->for($training)->create();

        $this->deleteJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$unpaidEnrollment->id}"))
            ->assertUnauthorized();

        foreach ([$ownerTrainer, $staff, $trainee] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->deleteJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$unpaidEnrollment->id}"))
                ->assertForbidden();
        }

        // Both admin and super-admin are blocked with 409 when enrollment has payments
        foreach ([$admin, $superAdmin] as $actor) {
            Sanctum::actingAs($actor);

            $this->deleteJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$paidEnrollment->id}"))
                ->assertStatus(409)
                ->assertJsonPath('message', 'Cannot delete an enrollment that has payments');

            $this->assertModelExists($paidEnrollment);
        }

        Sanctum::actingAs($admin);

        // Scoped binding returns 404 when enrollment belongs to a different trainee
        $this->deleteJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$otherEnrollment->id}"))
            ->assertNotFound();

        // Deleting an enrollment without payments succeeds without deleting the trainee user
        $this->deleteJson($this->apiUrl("/trainee/{$trainee->id}/enrollment/{$unpaidEnrollment->id}"))
            ->assertNoContent();

        $this->assertModelMissing($unpaidEnrollment);
        $this->assertModelExists($paidEnrollment);
        $this->assertModelExists($trainee);
    });
});

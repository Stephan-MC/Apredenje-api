<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Payment;
use App\Models\Registration;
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

describe('trainee.registration store endpoint', function () {
    test('registers a trainee for admins and super-admins, defaults fee to training fee, and records initial registration payment', function (Closure $createActor) {
        $actor = $createActor();
        $trainee = Trainee::factory()->create();
        $training = Training::factory()->create([
            'fee' => 500,
            'registration_fee' => 50,
        ]);
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        Sanctum::actingAs($actor);

        $response = $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [
            'training_id' => $training->id,
            'academic_period_id' => $periodA->id,
            'registration_fee' => 50,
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
                'training' => ['id', 'fee', 'registration_fee'],
            ])
            ->assertJsonPath('trainee_id', $trainee->id)
            ->assertJsonPath('training_id', $training->id)
            ->assertJsonPath('academic_period_id', $periodA->id)
            ->assertJsonPath('registrar_id', $actor->id)
            ->assertJsonPath('fee', 500)
            ->assertJsonPath('training.registration_fee', 50);

        $registrationId = $response->json('id');

        $this->assertDatabaseHas('registrations', [
            'id' => $registrationId,
            'trainee_id' => $trainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $periodA->id,
            'registrar_id' => $actor->id,
            'fee' => 500,
            'fee_reason' => null,
        ]);

        $this->assertDatabaseHas('payments', [
            'registration_id' => $registrationId,
            'registrar_id' => $actor->id,
            'amount' => 50,
        ]);

        // Supports overriding fee and fee_reason on a new academic period
        $overrideResponse = $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [
            'training_id' => $training->id,
            'academic_period_id' => $periodB->id,
            'registration_fee' => 50,
            'fee' => 350,
            'fee_reason' => 'Scholarship reduction',
        ]);

        $overrideResponse->assertCreated()
            ->assertJsonPath('fee', 350)
            ->assertJsonPath('fee_reason', 'Scholarship reduction');

        $this->assertDatabaseHas('payments', [
            'registration_id' => $overrideResponse->json('id'),
            'amount' => 50,
        ]);
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);

    test('skips creating a zero-amount payment when training registration_fee is zero', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $training = Training::factory()->create([
            'fee' => 400,
            'registration_fee' => 0,
        ]);
        $period = AcademicPeriod::factory()->create();

        Sanctum::actingAs($admin);

        $response = $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
            'registration_fee' => 0,
        ]);

        $response->assertCreated()
            ->assertJsonPath('fee', 400);

        expect(Registration::query()->count())->toBe(1)
            ->and(Payment::query()->count())->toBe(0);
    });

    test('validates required fields, exact registration_fee match, and duplicate registrations', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $training = Training::factory()->create([
            'fee' => 500,
            'registration_fee' => 75,
        ]);
        $period = AcademicPeriod::factory()->create();

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id', 'academic_period_id', 'registration_fee']);

        // Mismatched registration_fee is rejected atomically
        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
            'registration_fee' => 50,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['registration_fee']);

        expect(Registration::query()->count())->toBe(0)
            ->and(Payment::query()->count())->toBe(0);

        // First valid registration succeeds
        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
            'registration_fee' => 75,
        ])->assertCreated();

        // Duplicate registration for same trainee + training + academic period fails with 422
        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
            'registration_fee' => 75,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id']);

        expect(Registration::query()->count())->toBe(1)
            ->and(Payment::query()->count())->toBe(1);
    });

    test('enforces authentication and restricts registration creation to admins and super-admins', function () {
        $trainee = Trainee::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $training = Training::factory()->for($trainer, 'trainer')->create(['registration_fee' => 50]);
        $period = AcademicPeriod::factory()->create();

        $payload = [
            'training_id' => $training->id,
            'academic_period_id' => $period->id,
            'registration_fee' => 50,
        ];

        $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), $payload)
            ->assertUnauthorized();

        foreach ([$trainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->postJson($this->apiUrl("/trainee/{$trainee->id}/registration"), $payload)
                ->assertForbidden();
        }

        expect(Registration::query()->count())->toBe(0)
            ->and(Payment::query()->count())->toBe(0);
    });
});

describe('trainee.registration update endpoint', function () {
    test('updates a trainee registration for admins and super-admins and enforces scoped binding', function (Closure $createActor) {
        $actor = $createActor();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();
        $trainingA = Training::factory()->create(['fee' => 500]);
        $trainingB = Training::factory()->create(['fee' => 600]);
        $periodA = AcademicPeriod::factory()->create();
        $periodB = AcademicPeriod::factory()->create();

        $registration = Registration::factory()
            ->for($trainee, 'trainee')
            ->for($trainingA)
            ->for($periodA)
            ->create(['fee' => 500, 'fee_reason' => null]);

        $otherRegistration = Registration::factory()
            ->for($otherTrainee, 'trainee')
            ->for($trainingA)
            ->for($periodA)
            ->create();

        Sanctum::actingAs($actor);

        // Partial update of fee and fee_reason
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registration->id}"), [
            'fee' => 350,
            'fee_reason' => 'Merit discount',
        ])
            ->assertOk()
            ->assertJsonPath('id', $registration->id)
            ->assertJsonPath('fee', 350)
            ->assertJsonPath('fee_reason', 'Merit discount')
            ->assertJsonPath('training_id', $trainingA->id)
            ->assertJsonPath('academic_period_id', $periodA->id);

        // Update training_id and academic_period_id (keeping same registration)
        $this->putJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registration->id}"), [
            'training_id' => $trainingB->id,
            'academic_period_id' => $periodB->id,
        ])
            ->assertOk()
            ->assertJsonPath('training_id', $trainingB->id)
            ->assertJsonPath('training.id', $trainingB->id)
            ->assertJsonPath('academic_period_id', $periodB->id);

        expect($registration->fresh())
            ->training_id->toBe($trainingB->id)
            ->academic_period_id->toBe($periodB->id)
            ->fee->toEqual(350)
            ->fee_reason->toBe('Merit discount');

        // Scoped binding returns 404 when registration belongs to a different trainee
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$otherRegistration->id}"), [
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

        $registrationA = Registration::factory()
            ->for($trainee, 'trainee')
            ->for($trainingA)
            ->for($periodA)
            ->create(['fee' => 500]);

        Registration::factory()
            ->for($trainee, 'trainee')
            ->for($trainingB)
            ->for($periodA)
            ->create(['fee' => 600]);

        Registration::factory()
            ->for($trainee, 'trainee')
            ->for($trainingA)
            ->for($periodB)
            ->create(['fee' => 500]);

        Payment::factory()->for($registrationA)->create(['amount' => 200]);
        Payment::factory()->for($registrationA)->create(['amount' => 50]);

        Sanctum::actingAs($admin);

        // Colliding training_id within the same academic period fails with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registrationA->id}"), [
            'training_id' => $trainingB->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id']);

        // Colliding academic_period_id for the same training fails with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registrationA->id}"), [
            'academic_period_id' => $periodB->id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        // Lowering fee below total paid (250) fails with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registrationA->id}"), [
            'fee' => 200,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fee']);

        // Setting fee equal to total paid (250) succeeds
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registrationA->id}"), [
            'fee' => 250,
            'fee_reason' => 'Adjusted to paid amount',
        ])
            ->assertOk()
            ->assertJsonPath('fee', 250);

        // Invalid values fail with 422
        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registrationA->id}"), [
            'training_id' => 'not-a-ulid',
            'academic_period_id' => 'not-a-ulid',
            'fee' => -10,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id', 'academic_period_id', 'fee']);
    });

    test('enforces authentication and restricts registration updates to admins and super-admins', function () {
        $trainee = Trainee::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $training = Training::factory()->for($trainer, 'trainer')->create();
        $registration = Registration::factory()->for($trainee, 'trainee')->for($training)->create(['fee' => 400]);

        $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registration->id}"), [
            'fee' => 300,
        ])->assertUnauthorized();

        foreach ([$trainee, $trainer, $staff] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->patchJson($this->apiUrl("/trainee/{$trainee->id}/registration/{$registration->id}"), [
                'fee' => 300,
            ])->assertForbidden();
        }

        expect($registration->fresh()->fee)->toEqual(400);
    });
});

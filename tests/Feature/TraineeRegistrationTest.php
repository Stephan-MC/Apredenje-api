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

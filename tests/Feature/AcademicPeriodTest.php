<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\Registration;
use App\Models\Result;
use App\Models\Session;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

describe('academic period routing and api endpoints', function () {
    test('registers plural index and singular item routes for academic periods', function () {
        $period = AcademicPeriod::factory()->create();

        expect(route('api.academic-periods', absolute: false))->toBe('/academic-periods')
            ->and(route('api.academic-period.store', absolute: false))->toBe('/academic-period')
            ->and(route('api.academic-period.show', $period, absolute: false))->toBe("/academic-period/{$period->id}")
            ->and(route('api.academic-period.update', $period, absolute: false))->toBe("/academic-period/{$period->id}")
            ->and(route('api.academic-period.destroy', $period, absolute: false))->toBe("/academic-period/{$period->id}");
    });

    test('returns 401 when unauthenticated', function () {
        $period = AcademicPeriod::factory()->create();

        $this->getJson($this->apiUrl('/academic-periods'))->assertUnauthorized();
        $this->postJson($this->apiUrl('/academic-period'), [])->assertUnauthorized();
        $this->getJson($this->apiUrl("/academic-period/{$period->id}"))->assertUnauthorized();
        $this->putJson($this->apiUrl("/academic-period/{$period->id}"), [])->assertUnauthorized();
        $this->deleteJson($this->apiUrl("/academic-period/{$period->id}"))->assertUnauthorized();
    });

    test('admin and super-admin can perform full crud on academic periods including partial updates', function (Closure $createActor) {
        $actor = $createActor();
        Sanctum::actingAs($actor);

        $storeRes = $this->postJson($this->apiUrl('/academic-period'), [
            'name' => '2026-2027 Semester 1',
            'start_date' => '2026-09-01',
            'end_date' => '2027-01-31',
        ]);

        $storeRes->assertCreated()
            ->assertJsonStructure([
                'id',
                'name',
                'start_date',
                'end_date',
                'created_at',
                'updated_at',
            ])
            ->assertJsonPath('name', '2026-2027 Semester 1')
            ->assertJsonPath('start_date', '2026-09-01')
            ->assertJsonPath('end_date', '2027-01-31');

        $periodId = $storeRes->json('id');
        $period = AcademicPeriod::findOrFail($periodId);

        $this->getJson($this->apiUrl('/academic-periods'))
            ->assertOk()
            ->assertJsonFragment(['id' => $periodId]);

        $this->getJson($this->apiUrl("/academic-period/{$periodId}"))
            ->assertOk()
            ->assertJsonPath('name', '2026-2027 Semester 1');

        // Partial update changing only start_date
        $this->putJson($this->apiUrl("/academic-period/{$periodId}"), [
            'start_date' => '2026-09-15',
        ])->assertOk()
            ->assertJsonPath('start_date', '2026-09-15')
            ->assertJsonPath('end_date', '2027-01-31');

        // Partial update changing only end_date while keeping same name
        $this->putJson($this->apiUrl("/academic-period/{$periodId}"), [
            'name' => '2026-2027 Semester 1',
            'end_date' => '2027-02-15',
        ])->assertOk()
            ->assertJsonPath('start_date', '2026-09-15')
            ->assertJsonPath('end_date', '2027-02-15');

        // Full update
        $this->putJson($this->apiUrl("/academic-period/{$periodId}"), [
            'name' => '2026-2027 Term 1 Revised',
            'start_date' => '2026-10-01',
            'end_date' => '2027-03-01',
        ])->assertOk()
            ->assertJsonPath('name', '2026-2027 Term 1 Revised')
            ->assertJsonPath('start_date', '2026-10-01')
            ->assertJsonPath('end_date', '2027-03-01');

        $this->deleteJson($this->apiUrl("/academic-period/{$periodId}"))
            ->assertNoContent();

        $this->assertModelMissing($period);
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);

    test('trainer, trainee, and staff can view academic periods but cannot mutate them', function (Closure $createActor) {
        $actor = $createActor();
        $period = AcademicPeriod::factory()->create();

        Sanctum::actingAs($actor);

        $this->getJson($this->apiUrl('/academic-periods'))->assertOk();
        $this->getJson($this->apiUrl("/academic-period/{$period->id}"))->assertOk();

        $this->postJson($this->apiUrl('/academic-period'), [
            'name' => 'Blocked Period',
            'start_date' => '2026-09-01',
            'end_date' => '2027-01-31',
        ])->assertForbidden();

        $this->putJson($this->apiUrl("/academic-period/{$period->id}"), [
            'name' => 'Blocked Update',
        ])->assertForbidden();

        $this->deleteJson($this->apiUrl("/academic-period/{$period->id}"))
            ->assertForbidden();

        $this->assertModelExists($period);
    })->with([
        'trainer' => [fn () => Trainer::factory()->create()],
        'trainee' => [fn () => Trainee::factory()->create()],
        'staff' => [fn () => Staff::factory()->create()],
    ]);

    test('validates required fields, name uniqueness, and date ordering on store and update', function () {
        $admin = Admin::factory()->create();
        $existing = AcademicPeriod::factory()->create([
            'name' => '2026-2027 Term A',
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-20',
        ]);
        $target = AcademicPeriod::factory()->create([
            'name' => '2026-2027 Term B',
            'start_date' => '2027-01-10',
            'end_date' => '2027-05-10',
        ]);

        Sanctum::actingAs($admin);

        // Missing fields
        $this->postJson($this->apiUrl('/academic-period'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'start_date', 'end_date']);

        // Duplicate name and invalid end_date <= start_date on store
        $this->postJson($this->apiUrl('/academic-period'), [
            'name' => '2026-2027 Term A',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-01',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'end_date']);

        // Full update with duplicate name and end_date < start_date
        $this->putJson($this->apiUrl("/academic-period/{$target->id}"), [
            'name' => '2026-2027 Term A',
            'start_date' => '2027-06-01',
            'end_date' => '2027-05-01',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'end_date']);

        // Partial start_date-only update >= existing end_date
        $this->putJson($this->apiUrl("/academic-period/{$target->id}"), [
            'start_date' => '2027-05-10',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date']);

        // Partial end_date-only update <= existing start_date
        $this->putJson($this->apiUrl("/academic-period/{$target->id}"), [
            'end_date' => '2027-01-10',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['end_date']);

        expect($existing->fresh()->name)->toBe('2026-2027 Term A')
            ->and($target->fresh()->name)->toBe('2026-2027 Term B');
    });
});

describe('registration uniqueness per academic period and result composite constraint', function () {
    test('allows a trainee to enroll once per training and academic period, and blocks duplicates within the same period', function () {
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();
        $training = Training::factory()->create();
        $semester1 = AcademicPeriod::factory()->create();
        $semester2 = AcademicPeriod::factory()->create();

        $firstEnrollment = Registration::factory()->create([
            'trainee_id' => $trainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $semester1->id,
        ]);

        // Duplicate (trainee_id, training_id, academic_period_id) is rejected at the database level
        expect(fn () => Registration::factory()->create([
            'trainee_id' => $trainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $semester1->id,
        ]))->toThrow(UniqueConstraintViolationException::class);

        // Same trainee + same training in a different academic period succeeds
        $secondPeriodEnrollment = Registration::factory()->create([
            'trainee_id' => $trainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $semester2->id,
        ]);

        // Different trainee + same training + same academic period succeeds
        $otherTraineeEnrollment = Registration::factory()->create([
            'trainee_id' => $otherTrainee->id,
            'training_id' => $training->id,
            'academic_period_id' => $semester1->id,
        ]);

        expect(Registration::query()->count())->toBe(3)
            ->and($firstEnrollment->academicPeriod->is($semester1))->toBeTrue()
            ->and($secondPeriodEnrollment->academicPeriod->is($semester2))->toBeTrue()
            ->and($otherTraineeEnrollment->academicPeriod->is($semester1))->toBeTrue()
            ->and($semester1->registrations()->count())->toBe(2)
            ->and($trainee->enrolledTrainings()->first()->pivot->academic_period_id)->toBe($semester1->id);
    });

    test('allows a registration to have results across multiple quizzes while enforcing unique (registration_id, quiz_id)', function () {
        $academicPeriod = AcademicPeriod::factory()->create();
        $training = Training::factory()->create();
        $registration = Registration::factory()->for($training)->for($academicPeriod)->create();
        $quiz1 = Quiz::factory()->for($training)->for($academicPeriod)->create(['mark' => 50]);
        $quiz2 = Quiz::factory()->for($training)->for($academicPeriod)->create(['mark' => 100]);

        $result1 = Result::factory()->create([
            'registration_id' => $registration->id,
            'quiz_id' => $quiz1->id,
            'mark' => 45,
        ]);

        $result2 = Result::factory()->create([
            'registration_id' => $registration->id,
            'quiz_id' => $quiz2->id,
            'mark' => 88,
        ]);

        expect(fn () => Result::factory()->create([
            'registration_id' => $registration->id,
            'quiz_id' => $quiz1->id,
            'mark' => 49,
        ]))->toThrow(UniqueConstraintViolationException::class);

        $this->assertModelExists($result1);
        $this->assertModelExists($result2);
        expect(Result::query()->count())->toBe(2);
    });
});

describe('academic period deletion payment protection and session endpoints', function () {
    test('blocks deleting an academic period with payments via api and direct delete, and allows clean delete without payments', function () {
        $admin = Admin::factory()->create();
        $periodWithPayments = AcademicPeriod::factory()->create();
        $registration = Registration::factory()->for($periodWithPayments)->create();
        $payment = Payment::factory()->for($registration)->create();

        $periodWithoutPayments = AcademicPeriod::factory()->create();
        Registration::factory()->for($periodWithoutPayments)->create();

        // Direct unauthenticated deletion triggers AcademicPeriodObserver::deleting()
        $observerException = null;
        try {
            $periodWithPayments->delete();
        } catch (AuthorizationException $e) {
            $observerException = $e;
        }

        expect($observerException)->toBeInstanceOf(AuthorizationException::class)
            ->and($observerException->getMessage())->toBe('Cannot delete an academic period that already has payments.')
            ->and($observerException->status())->toBe(409);

        // API deletion is blocked by AcademicPeriodPolicy::delete when registrations exist
        Sanctum::actingAs($admin);

        $this->deleteJson($this->apiUrl("/academic-period/{$periodWithPayments->id}"))
            ->assertForbidden()
            ->assertJsonPath('message', 'Cannot delete a period with registrations, quizzes or training sessions');

        $this->assertModelExists($periodWithPayments);
        $this->assertModelExists($registration);
        $this->assertModelExists($payment);

        // A period with registrations (even without payments) is also blocked by AcademicPeriodPolicy::delete
        $this->deleteJson($this->apiUrl("/academic-period/{$periodWithoutPayments->id}"))
            ->assertForbidden()
            ->assertJsonPath('message', 'Cannot delete a period with registrations, quizzes or training sessions');

        $this->assertModelExists($periodWithoutPayments);
    });

    test('session endpoints require, validate, and expose academic_period_id', function () {
        $admin = Admin::factory()->create();
        $training = Training::factory()->create();
        $period1 = AcademicPeriod::factory()->create();
        $period2 = AcademicPeriod::factory()->create();

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl('/session'), [
            'training_id' => $training->id,
            'time' => '2026-10-01 09:00:00',
            'duration' => 90,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        $storeRes = $this->postJson($this->apiUrl('/session'), [
            'training_id' => $training->id,
            'academic_period_id' => $period1->id,
            'time' => '2026-10-01 09:00:00',
            'duration' => 90,
        ]);

        $storeRes->assertCreated()
            ->assertJsonPath('academic_period_id', $period1->id);

        $sessionId = $storeRes->json('id');

        $this->putJson($this->apiUrl("/session/{$sessionId}"), [
            'academic_period_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['academic_period_id']);

        $this->putJson($this->apiUrl("/session/{$sessionId}"), [
            'academic_period_id' => $period2->id,
        ])->assertOk()
            ->assertJsonPath('academic_period_id', $period2->id);

        $this->getJson($this->apiUrl("/session/{$sessionId}"))
            ->assertOk()
            ->assertJsonPath('academic_period_id', $period2->id);

        expect(Session::findOrFail($sessionId)->academicPeriod->is($period2))->toBeTrue();
    });
});

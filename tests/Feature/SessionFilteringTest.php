<?php

use App\Models\AcademicPeriod;
use App\Models\Batch;
use App\Models\BatchType;
use App\Models\Registration;
use App\Models\Session;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

describe('session index filtering', function () {
    test('returns all sessions ordered chronologically when no filters or mine=false/0 are provided', function () {
        $user = User::factory()->create();

        $late = Session::factory()->create(['time' => '2026-10-20 14:00:00']);
        $early = Session::factory()->create(['time' => '2026-10-05 09:00:00']);
        $middle = Session::factory()->create(['time' => '2026-10-12 11:00:00']);

        Sanctum::actingAs($user);

        foreach (['/sessions', '/sessions?mine=false', '/sessions?mine=0'] as $url) {
            $response = $this->getJson($this->apiUrl($url))->assertOk();

            expect($response->json('data.*.id'))->toBe([
                $early->id,
                $middle->id,
                $late->id,
            ]);
        }
    });

    test('mine filter returns only sessions matching trainee training and academic period enrollments', function () {
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();

        $period1 = AcademicPeriod::factory()->create();
        $period2 = AcademicPeriod::factory()->create();

        $enrolledTraining = Training::factory()->create();
        $unenrolledTraining = Training::factory()->create();

        Registration::factory()->create([
            'trainee_id' => $trainee->id,
            'training_id' => $enrolledTraining->id,
            'academic_period_id' => $period1->id,
        ]);

        Registration::factory()->create([
            'trainee_id' => $otherTrainee->id,
            'training_id' => $unenrolledTraining->id,
            'academic_period_id' => $period1->id,
        ]);

        $matchingEarly = Session::factory()->create([
            'training_id' => $enrolledTraining->id,
            'academic_period_id' => $period1->id,
            'time' => '2026-10-01 09:00:00',
        ]);
        $matchingLate = Session::factory()->create([
            'training_id' => $enrolledTraining->id,
            'academic_period_id' => $period1->id,
            'time' => '2026-10-10 09:00:00',
        ]);
        $differentPeriodSameTraining = Session::factory()->create([
            'training_id' => $enrolledTraining->id,
            'academic_period_id' => $period2->id,
            'time' => '2026-10-05 09:00:00',
        ]);
        $otherTrainingSamePeriod = Session::factory()->create([
            'training_id' => $unenrolledTraining->id,
            'academic_period_id' => $period1->id,
            'time' => '2026-10-06 09:00:00',
        ]);

        Sanctum::actingAs($trainee);

        foreach (['/sessions?mine', '/sessions?mine=true', '/sessions?mine=1'] as $url) {
            $response = $this->getJson($this->apiUrl($url))->assertOk();

            expect($response->json('data.*.id'))
                ->toBe([$matchingEarly->id, $matchingLate->id])
                ->not->toContain($differentPeriodSameTraining->id)
                ->not->toContain($otherTrainingSamePeriod->id);
        }
    });

    test('mine filter returns deduplicated sessions where user is assigned via training or batch', function () {
        $trainer = Trainer::factory()->create();
        $otherTrainer = Trainer::factory()->create();

        $ownTraining = Training::factory()->create(['trainer_id' => $trainer->id]);
        $otherTraining = Training::factory()->create(['trainer_id' => $otherTrainer->id]);

        $batchTypeA = BatchType::factory()->create();
        $batchTypeB = BatchType::factory()->create();

        // Session via training AND multiple batches taught by same trainer should appear once
        $viaTrainingAndBatch = Session::factory()->for($ownTraining)->create(['time' => '2026-10-02 10:00:00']);
        Batch::factory()->for($viaTrainingAndBatch)->for($batchTypeA)->create(['trainer_id' => $trainer->id]);
        Batch::factory()->for($viaTrainingAndBatch)->for($batchTypeB)->create(['trainer_id' => $trainer->id]);

        // Session on another trainer's training where this trainer teaches a batch
        $viaBatchOnly = Session::factory()->for($otherTraining)->create(['time' => '2026-10-04 10:00:00']);
        Batch::factory()->for($viaBatchOnly)->for($batchTypeA)->create(['trainer_id' => $trainer->id]);

        // Unrelated session taught solely by otherTrainer
        $unrelated = Session::factory()->for($otherTraining)->create(['time' => '2026-10-03 10:00:00']);
        Batch::factory()->for($unrelated)->for($batchTypeA)->create(['trainer_id' => $otherTrainer->id]);

        Sanctum::actingAs($trainer);

        $response = $this->getJson($this->apiUrl('/sessions?mine=true'))->assertOk();

        expect($response->json('data.*.id'))
            ->toBe([$viaTrainingAndBatch->id, $viaBatchOnly->id])
            ->not->toContain($unrelated->id);
    });

    test('mine filter returns empty collection for users without enrollments or trainer assignments', function (Closure $createActor) {
        Session::factory()->count(2)->create();
        $actor = $createActor();

        Sanctum::actingAs($actor);

        $this->getJson($this->apiUrl('/sessions?mine=true'))
            ->assertOk()
            ->assertJsonPath('data', []);
    })->with([
        'plain user' => [fn () => User::factory()->create()],
        'staff' => [fn () => Staff::factory()->create()],
    ]);

    test('filters sessions by training, academic period, trainer, batch type, date range, and combined mine query', function () {
        $trainee = Trainee::factory()->create();
        $trainer = Trainer::factory()->create();
        $otherTrainer = Trainer::factory()->create();

        $period1 = AcademicPeriod::factory()->create();
        $period2 = AcademicPeriod::factory()->create();

        $trainingA = Training::factory()->create(['trainer_id' => $trainer->id]);
        $trainingB = Training::factory()->create(['trainer_id' => $otherTrainer->id]);

        $batchTypeMorning = BatchType::factory()->create();
        $batchTypeEvening = BatchType::factory()->create();

        Registration::factory()->create([
            'trainee_id' => $trainee->id,
            'training_id' => $trainingA->id,
            'academic_period_id' => $period1->id,
        ]);
        Registration::factory()->create([
            'trainee_id' => $trainee->id,
            'training_id' => $trainingB->id,
            'academic_period_id' => $period2->id,
        ]);

        $target = Session::factory()->create([
            'training_id' => $trainingA->id,
            'academic_period_id' => $period1->id,
            'time' => '2026-10-15 14:30:00',
        ]);
        Batch::factory()->for($target)->for($batchTypeMorning)->create(['trainer_id' => $trainer->id]);

        $wrongDay = Session::factory()->create([
            'training_id' => $trainingA->id,
            'academic_period_id' => $period1->id,
            'time' => '2026-10-16 09:00:00',
        ]);
        Batch::factory()->for($wrongDay)->for($batchTypeEvening)->create(['trainer_id' => $trainer->id]);

        $period2Session = Session::factory()->create([
            'training_id' => $trainingB->id,
            'academic_period_id' => $period2->id,
            'time' => '2026-10-15 18:00:00',
        ]);
        Batch::factory()->for($period2Session)->for($batchTypeMorning)->create(['trainer_id' => $otherTrainer->id]);

        Sanctum::actingAs($trainee);

        // Date-only bounds match midday sessions on that day
        $this->getJson($this->apiUrl('/sessions?from=2026-10-15&to=2026-10-15&training_id='.$trainingA->id))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$target->id]);

        // Filter by academic_period_id and batch_type_id
        $this->getJson($this->apiUrl("/sessions?academic_period_id={$period1->id}&batch_type_id={$batchTypeMorning->id}"))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$target->id]);

        // Filter by trainer_id and explicit datetime bounds
        $this->getJson($this->apiUrl("/sessions?trainer_id={$otherTrainer->id}&from=2026-10-15 17:00:00&to=2026-10-15 19:00:00"))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$period2Session->id]);

        // Combine mine=true with academic_period_id
        $this->getJson($this->apiUrl("/sessions?mine=true&academic_period_id={$period2->id}"))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$period2Session->id]);
    });

    test('validates session index query parameters', function () {
        $user = User::factory()->create();
        $trainee = Trainee::factory()->create();
        $nonExistentUlid = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

        Sanctum::actingAs($user);

        $this->getJson($this->apiUrl('/sessions?mine=invalid'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mine']);

        $this->getJson($this->apiUrl('/sessions?training_id=not-a-ulid&academic_period_id=not-a-ulid&batch_type_id=not-a-ulid&trainer_id=not-a-ulid'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id', 'academic_period_id', 'batch_type_id', 'trainer_id']);

        $this->getJson($this->apiUrl("/sessions?training_id={$nonExistentUlid}&academic_period_id={$nonExistentUlid}&batch_type_id={$nonExistentUlid}&trainer_id={$nonExistentUlid}"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['training_id', 'academic_period_id', 'batch_type_id', 'trainer_id']);

        $this->getJson($this->apiUrl("/sessions?trainer_id={$trainee->id}"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['trainer_id']);

        $this->getJson($this->apiUrl('/sessions?from=not-a-date&to=not-a-date'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from', 'to']);

        $this->getJson($this->apiUrl('/sessions?from=2026-10-20&to=2026-10-10'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);

        $this->getJson($this->apiUrl('/sessions?to=2026-10-10'))
            ->assertOk();
    });
});

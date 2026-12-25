<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Quiz;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function () {
    BouncerFacade::dontCache();
});

describe('routing registrar', function () {
    test('resolves plural index routes without .index suffix and singular item routes', function () {
        $training = Training::factory()->create();
        $quiz = Quiz::factory()->for($training)->create();

        expect(route('api.trainings', absolute: false))->toBe('/trainings')
            ->and(route('api.training.store', absolute: false))->toBe('/training')
            ->and(route('api.training.show', $training, absolute: false))->toBe("/training/{$training->id}")
            ->and(route('api.training.quizzes', $training, absolute: false))->toBe("/training/{$training->id}/quizzes")
            ->and(route('api.training.quiz.store', $training, absolute: false))->toBe("/training/{$training->id}/quiz")
            ->and(route('api.training.quiz.show', [$training, $quiz], absolute: false))->toBe("/training/{$training->id}/quiz/{$quiz->id}");
    });

    test('legacy flat quiz endpoint returns 404', function () {
        $admin = Admin::factory()->create();
        Sanctum::actingAs($admin);

        $this->getJson($this->apiUrl('/quiz'))->assertNotFound();
        $this->getJson($this->apiUrl('/quizzes'))->assertNotFound();
    });
});

describe('training endpoints and trainer_id validation', function () {
    test('returns 401 when unauthenticated', function () {
        $training = Training::factory()->create();

        $this->getJson($this->apiUrl('/trainings'))->assertUnauthorized();
        $this->postJson($this->apiUrl('/training'), [])->assertUnauthorized();
        $this->getJson($this->apiUrl("/training/{$training->id}"))->assertUnauthorized();
        $this->putJson($this->apiUrl("/training/{$training->id}"), [])->assertUnauthorized();
        $this->deleteJson($this->apiUrl("/training/{$training->id}"))->assertUnauthorized();
    });

    test('admin can perform full crud on trainings with valid trainer or null trainer_id', function () {
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();

        Sanctum::actingAs($admin);

        $storeWithTrainer = $this->postJson($this->apiUrl('/training'), [
            'title' => 'Laravel Architecture',
            'code' => 'LAR-101',
            'trainer_id' => $trainer->id,
            'fee' => 450,
        ]);

        $storeWithTrainer->assertCreated()
            ->assertJsonStructure([
                'id',
                'title',
                'code',
                'trainer_id',
                'fee',
                'created_at',
                'updated_at',
            ])
            ->assertJsonPath('title', 'Laravel Architecture')
            ->assertJsonPath('code', 'LAR-101')
            ->assertJsonPath('trainer_id', $trainer->id)
            ->assertJsonPath('fee', 450);

        $trainingId = $storeWithTrainer->json('id');
        $training = Training::find($trainingId);

        $this->assertModelExists($training);

        $storeWithoutTrainer = $this->postJson($this->apiUrl('/training'), [
            'title' => 'Unassigned Training',
            'code' => 'UN-100',
            'trainer_id' => null,
            'fee' => 199.50,
        ]);

        $storeWithoutTrainer->assertCreated()
            ->assertJsonPath('trainer_id', null);

        $this->getJson($this->apiUrl('/trainings'))
            ->assertOk()
            ->assertJsonFragment(['id' => $trainingId])
            ->assertJsonFragment(['code' => 'UN-100']);

        $this->getJson($this->apiUrl("/training/{$trainingId}"))
            ->assertOk()
            ->assertJsonPath('id', $trainingId);

        $this->putJson($this->apiUrl("/training/{$trainingId}"), [
            'title' => 'Laravel Architecture v2',
            'code' => 'LAR-101',
        ])->assertOk()
            ->assertJsonPath('title', 'Laravel Architecture v2');

        $this->assertDatabaseHas('trainings', [
            'id' => $trainingId,
            'title' => 'Laravel Architecture v2',
        ]);

        $this->deleteJson($this->apiUrl("/training/{$trainingId}"))
            ->assertNoContent();

        $this->assertModelMissing($training);
    });

    test('trainer_id rejects non-trainer users and nonexistent ids on store and update', function (Closure $resolveTrainerId) {
        $admin = Admin::factory()->create();
        $validTrainer = Trainer::factory()->create();
        $training = Training::factory()->create(['trainer_id' => $validTrainer->id]);
        $invalidTrainerId = $resolveTrainerId();

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl('/training'), [
            'title' => 'Invalid Trainer Training',
            'code' => 'INV-001',
            'trainer_id' => $invalidTrainerId,
            'fee' => 250,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['trainer_id']);

        $this->putJson($this->apiUrl("/training/{$training->id}"), [
            'trainer_id' => $invalidTrainerId,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['trainer_id']);

        expect(Training::count())->toBe(1)
            ->and($training->fresh()->trainer_id)->toBe($validTrainer->id);
    })->with([
        'plain user' => [fn (): string => User::factory()->create()->id],
        'trainee' => [fn (): string => Trainee::factory()->create()->id],
        'staff' => [fn (): string => Staff::factory()->create()->id],
        'admin' => [fn (): string => Admin::factory()->create()->id],
        'non-existent id' => [fn (): string => '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
    ]);

    test('validates required fields, code uniqueness, and non-negative numeric fee', function () {
        $admin = Admin::factory()->create();
        $existing = Training::factory()->create(['code' => 'DUP-100']);
        $other = Training::factory()->create(['code' => 'OTH-200']);

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl('/training'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'code', 'fee']);

        $this->postJson($this->apiUrl('/training'), [
            'title' => 'Duplicate Code',
            'code' => 'DUP-100',
            'fee' => 100,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->putJson($this->apiUrl("/training/{$other->id}"), [
            'code' => 'DUP-100',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->postJson($this->apiUrl('/training'), [
            'title' => 'Negative Fee',
            'code' => 'NEG-100',
            'fee' => -1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['fee']);

        expect($existing->fresh()->code)->toBe('DUP-100')
            ->and($other->fresh()->code)->toBe('OTH-200');
    });

    test('enforces authorization for trainee and trainers on training endpoints', function () {
        $trainer1 = Trainer::factory()->create();
        $trainer2 = Trainer::factory()->create();
        $trainee = Trainee::factory()->create();
        $training = Training::factory()->create(['trainer_id' => $trainer1->id]);

        Sanctum::actingAs($trainee);
        $this->getJson($this->apiUrl('/trainings'))->assertOk();
        $this->getJson($this->apiUrl("/training/{$training->id}"))->assertOk();
        $this->postJson($this->apiUrl('/training'), [
            'title' => 'Blocked',
            'code' => 'BLK-1',
            'fee' => 100,
        ])->assertForbidden();
        $this->putJson($this->apiUrl("/training/{$training->id}"), ['title' => 'Blocked'])->assertForbidden();
        $this->deleteJson($this->apiUrl("/training/{$training->id}"))->assertForbidden();

        Sanctum::actingAs($trainer1);
        $this->postJson($this->apiUrl('/training'), [
            'title' => 'Trainer Blocked',
            'code' => 'TRN-BLK',
            'fee' => 100,
        ])->assertForbidden();
        $this->putJson($this->apiUrl("/training/{$training->id}"), ['title' => 'Trainer Updated'])
            ->assertForbidden();
        $this->deleteJson($this->apiUrl("/training/{$training->id}"))->assertForbidden();

        Sanctum::actingAs($trainer2);
        $this->putJson($this->apiUrl("/training/{$training->id}"), ['title' => 'Other Trainer Tamper'])->assertForbidden();
    });
});

describe('nested training.quiz endpoints', function () {
    test('returns 401 when unauthenticated', function () {
        $training = Training::factory()->create();
        $quiz = Quiz::factory()->for($training)->create();

        $this->getJson($this->apiUrl("/training/{$training->id}/quizzes"))->assertUnauthorized();
        $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), [])->assertUnauthorized();
        $this->getJson($this->apiUrl("/training/{$training->id}/quiz/{$quiz->id}"))->assertUnauthorized();
        $this->putJson($this->apiUrl("/training/{$training->id}/quiz/{$quiz->id}"), [])->assertUnauthorized();
        $this->deleteJson($this->apiUrl("/training/{$training->id}/quiz/{$quiz->id}"))->assertUnauthorized();
    });

    test('admin can perform full nested crud and index only lists quizzes for the parent training', function () {
        $admin = Admin::factory()->create();
        $academicPeriod = AcademicPeriod::factory()->create();
        $otherAcademicPeriod = AcademicPeriod::factory()->create();
        $training = Training::factory()->create();
        $otherTraining = Training::factory()->create();
        $otherQuiz = Quiz::factory()->for($otherTraining)->create(['mark' => 80]);

        Sanctum::actingAs($admin);

        $storeResponse = $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), [
            'academic_period_id' => $academicPeriod->id,
            'mark' => 100,
        ]);

        $storeResponse->assertCreated()
            ->assertJsonStructure([
                'id',
                'training_id',
                'academic_period_id',
                'mark',
            ])
            ->assertJsonPath('training_id', $training->id)
            ->assertJsonPath('academic_period_id', $academicPeriod->id)
            ->assertJsonPath('mark', 100);

        $quizId = $storeResponse->json('id');
        $quiz = Quiz::find($quizId);

        $this->assertModelExists($quiz);

        $this->getJson($this->apiUrl("/training/{$training->id}/quizzes"))
            ->assertOk()
            ->assertJsonFragment(['id' => $quizId])
            ->assertJsonMissing(['id' => $otherQuiz->id]);

        $this->getJson($this->apiUrl("/training/{$training->id}/quiz/{$quizId}"))
            ->assertOk()
            ->assertJsonPath('id', $quizId)
            ->assertJsonPath('training_id', $training->id)
            ->assertJsonPath('academic_period_id', $academicPeriod->id)
            ->assertJsonPath('mark', 100);

        $this->putJson($this->apiUrl("/training/{$training->id}/quiz/{$quizId}"), [
            'academic_period_id' => $otherAcademicPeriod->id,
            'mark' => 50,
        ])->assertOk()
            ->assertJsonPath('academic_period_id', $otherAcademicPeriod->id)
            ->assertJsonPath('mark', 50);

        $this->assertDatabaseHas('quizzes', [
            'id' => $quizId,
            'training_id' => $training->id,
            'academic_period_id' => $otherAcademicPeriod->id,
            'mark' => 50,
        ]);

        $this->deleteJson($this->apiUrl("/training/{$training->id}/quiz/{$quizId}"))
            ->assertNoContent();

        $this->assertModelMissing($quiz);
    });

    test('scoped route binding returns 404 when quiz does not belong to training', function () {
        $admin = Admin::factory()->create();
        $trainingA = Training::factory()->create();
        $trainingB = Training::factory()->create();
        $quizOfB = Quiz::factory()->for($trainingB)->create(['mark' => 75]);

        Sanctum::actingAs($admin);

        $this->getJson($this->apiUrl("/training/{$trainingA->id}/quiz/{$quizOfB->id}"))->assertNotFound();
        $this->putJson($this->apiUrl("/training/{$trainingA->id}/quiz/{$quizOfB->id}"), ['mark' => 10])->assertNotFound();
        $this->deleteJson($this->apiUrl("/training/{$trainingA->id}/quiz/{$quizOfB->id}"))->assertNotFound();

        $this->assertModelExists($quizOfB);
        expect($quizOfB->fresh()->mark)->toBe(75);
    });

    test('assigned trainer manages own training quizzes while other trainer and trainee are restricted', function () {
        $assignedTrainer = Trainer::factory()->create();
        $otherTrainer = Trainer::factory()->create();
        $trainee = Trainee::factory()->create();
        $academicPeriod = AcademicPeriod::factory()->create();
        $training = Training::factory()->create(['trainer_id' => $assignedTrainer->id]);
        $existingQuiz = Quiz::factory()->for($training)->create(['mark' => 40]);

        // Assigned trainer can view, create, update, and delete quizzes on own training
        Sanctum::actingAs($assignedTrainer);
        $this->getJson($this->apiUrl("/training/{$training->id}/quizzes"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $existingQuiz->id);
        $this->getJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"))->assertOk();
        $created = $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), [
            'academic_period_id' => $academicPeriod->id,
            'mark' => 60,
        ]);
        $created->assertCreated()
            ->assertJsonPath('training_id', $training->id)
            ->assertJsonPath('academic_period_id', $academicPeriod->id);
        $createdQuizId = $created->json('id');

        $this->putJson($this->apiUrl("/training/{$training->id}/quiz/{$createdQuizId}"), ['mark' => 70])
            ->assertOk()
            ->assertJsonPath('mark', 70);

        $this->deleteJson($this->apiUrl("/training/{$training->id}/quiz/{$createdQuizId}"))
            ->assertNoContent();

        // Other trainer can list quizzes but cannot view a quiz from another trainer's training, create, update, or delete
        Sanctum::actingAs($otherTrainer);
        $this->getJson($this->apiUrl("/training/{$training->id}/quizzes"))
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"))->assertForbidden();
        $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), ['academic_period_id' => $academicPeriod->id, 'mark' => 90])->assertForbidden();
        $this->putJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"), ['mark' => 90])->assertForbidden();
        $this->deleteJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"))->assertForbidden();

        // Trainee cannot list, view, create, update, or delete quizzes
        Sanctum::actingAs($trainee);
        $this->getJson($this->apiUrl("/training/{$training->id}/quizzes"))->assertForbidden();
        $this->getJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"))->assertForbidden();
        $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), ['academic_period_id' => $academicPeriod->id, 'mark' => 90])->assertForbidden();
        $this->putJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"), ['mark' => 90])->assertForbidden();
        $this->deleteJson($this->apiUrl("/training/{$training->id}/quiz/{$existingQuiz->id}"))->assertForbidden();

        expect($existingQuiz->fresh()->mark)->toBe(40);
    });

    test('validates quiz mark and academic_period_id on store and update', function (array $payload, array $errorKeys) {
        $admin = Admin::factory()->create();
        $training = Training::factory()->create();
        $academicPeriod = AcademicPeriod::factory()->create();
        $quiz = Quiz::factory()->for($training)->create(['mark' => 50, 'academic_period_id' => $academicPeriod->id]);

        Sanctum::actingAs($admin);

        $storePayload = $payload === [] ? [] : array_merge(['academic_period_id' => $academicPeriod->id, 'mark' => 50], $payload);

        $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), $storePayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKeys);

        if ($payload !== []) {
            $this->putJson($this->apiUrl("/training/{$training->id}/quiz/{$quiz->id}"), $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($errorKeys);
        }

        expect(Quiz::count())->toBe(1)
            ->and($quiz->fresh()->mark)->toBe(50);
    })->with([
        'missing required fields' => [[], ['mark', 'academic_period_id']],
        'zero mark' => [['mark' => 0], ['mark']],
        'negative mark' => [['mark' => -10], ['mark']],
        'non-integer mark' => [['mark' => 'hundred'], ['mark']],
        'non-existent academic_period_id' => [['academic_period_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'], ['academic_period_id']],
    ]);
});

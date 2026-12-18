<?php

use App\Models\Admin;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\User;
use App\Policies\EnrollmentPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

describe('enrollment policy registration and permissions', function () {
    test('registers EnrollmentPolicy for the Enrollment model via #[UsePolicy]', function () {
        expect(Gate::getPolicyFor(Enrollment::class))->toBeInstanceOf(EnrollmentPolicy::class);
    });

    test('enforces viewAny, view, create, update, and restore permissions by role', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $ownerTrainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();
        $enrollment = Enrollment::factory()->for($ownerTrainee, 'trainee')->create();

        foreach ([$superAdmin, $admin] as $privilegedUser) {
            expect($privilegedUser->can('viewAny', Enrollment::class))->toBeTrue()
                ->and($privilegedUser->can('view', $enrollment))->toBeTrue()
                ->and($privilegedUser->can('create', Enrollment::class))->toBeTrue()
                ->and($privilegedUser->can('update', $enrollment))->toBeTrue()
                ->and($privilegedUser->can('restore', $enrollment))->toBeTrue();
        }

        expect($trainer->can('viewAny', Enrollment::class))->toBeTrue()
            ->and($trainer->can('view', $enrollment))->toBeTrue()
            ->and($trainer->can('create', Enrollment::class))->toBeFalse()
            ->and($trainer->can('update', $enrollment))->toBeFalse()
            ->and($trainer->can('restore', $enrollment))->toBeFalse();

        expect($ownerTrainee->can('viewAny', Enrollment::class))->toBeFalse()
            ->and($ownerTrainee->can('view', $enrollment))->toBeTrue()
            ->and($ownerTrainee->can('create', Enrollment::class))->toBeFalse()
            ->and($ownerTrainee->can('update', $enrollment))->toBeFalse()
            ->and($ownerTrainee->can('restore', $enrollment))->toBeFalse();

        expect($otherTrainee->can('viewAny', Enrollment::class))->toBeFalse()
            ->and($otherTrainee->can('view', $enrollment))->toBeFalse()
            ->and($otherTrainee->can('create', Enrollment::class))->toBeFalse()
            ->and($otherTrainee->can('update', $enrollment))->toBeFalse()
            ->and($otherTrainee->can('restore', $enrollment))->toBeFalse();

        expect($staff->can('viewAny', Enrollment::class))->toBeFalse()
            ->and($staff->can('view', $enrollment))->toBeFalse()
            ->and($staff->can('create', Enrollment::class))->toBeFalse()
            ->and($staff->can('update', $enrollment))->toBeFalse()
            ->and($staff->can('restore', $enrollment))->toBeFalse();
    });

    test('allows admin and super-admin to delete and forceDelete an enrollment without payments and denies other roles', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();
        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->create();

        foreach ([$superAdmin, $admin] as $privilegedUser) {
            expect(Gate::forUser($privilegedUser)->inspect('delete', $enrollment)->allowed())->toBeTrue()
                ->and(Gate::forUser($privilegedUser)->inspect('forceDelete', $enrollment)->allowed())->toBeTrue();
        }

        foreach ([$trainer, $trainee, $staff] as $unprivilegedUser) {
            expect(Gate::forUser($unprivilegedUser)->inspect('delete', $enrollment)->denied())->toBeTrue()
                ->and(Gate::forUser($unprivilegedUser)->inspect('forceDelete', $enrollment)->denied())->toBeTrue();
        }
    });

    test('denies delete and forceDelete with 409 for admin and super-admin when enrollment has payments', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $onlySuperAdmin = User::factory()->create();
        $onlySuperAdmin->assign('super-admin');
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();

        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->create();
        Payment::factory()->forEnrollment($enrollment)->create();

        $freshEnrollment = Enrollment::findOrFail($enrollment->id);
        $eagerLoadedEnrollment = Enrollment::query()->withExists('payments')->findOrFail($enrollment->id);

        foreach ([$freshEnrollment, $eagerLoadedEnrollment] as $target) {
            foreach ([$superAdmin, $onlySuperAdmin, $admin] as $privilegedUser) {
                $deleteResponse = Gate::forUser($privilegedUser)->inspect('delete', $target);
                $forceDeleteResponse = Gate::forUser($privilegedUser)->inspect('forceDelete', $target);

                expect($deleteResponse->denied())->toBeTrue()
                    ->and($deleteResponse->message())->toBe('Cannot delete an enrollment that has payments')
                    ->and($deleteResponse->status())->toBe(409);

                expect($forceDeleteResponse->denied())->toBeTrue()
                    ->and($forceDeleteResponse->message())->toBe('Cannot delete an enrollment that has payments')
                    ->and($forceDeleteResponse->status())->toBe(409);
            }

            foreach ([$trainer, $trainee, $staff] as $unprivilegedUser) {
                $deleteResponse = Gate::forUser($unprivilegedUser)->inspect('delete', $target);
                $forceDeleteResponse = Gate::forUser($unprivilegedUser)->inspect('forceDelete', $target);

                expect($deleteResponse->denied())->toBeTrue()
                    ->and($deleteResponse->status())->toBeNull();

                expect($forceDeleteResponse->denied())->toBeTrue()
                    ->and($forceDeleteResponse->status())->toBeNull();
            }
        }
    });
});

describe('enrollment observer policy enforcement during authenticated deletes', function () {
    test('denies non-admin user deleting an enrollment without payments through EnrollmentPolicy', function () {
        $trainee = Trainee::factory()->create();
        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->create();

        Sanctum::actingAs($trainee);

        expect(fn () => $enrollment->delete())
            ->toThrow(AuthorizationException::class);

        $this->assertModelExists($enrollment);
    });

    test('denies admin and super-admin deleting an enrollment with payments through EnrollmentObserver and EnrollmentPolicy with 409', function (Closure $createActor) {
        $actor = $createActor();
        $enrollment = Enrollment::factory()->create();
        $payment = Payment::factory()->forEnrollment($enrollment)->create();

        Sanctum::actingAs($actor);

        $exception = null;
        try {
            $enrollment->delete();
        } catch (AuthorizationException $e) {
            $exception = $e;
        }

        expect($exception)->toBeInstanceOf(AuthorizationException::class)
            ->and($exception->getMessage())->toBe('Cannot delete an enrollment that has payments')
            ->and($exception->status())->toBe(409);

        $this->assertModelExists($enrollment);
        $this->assertModelExists($payment);
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);

    test('allows admin and super-admin to delete an enrollment without payments', function (Closure $createActor) {
        $actor = $createActor();
        $enrollment = Enrollment::factory()->create();

        Sanctum::actingAs($actor);

        $enrollment->delete();

        $this->assertModelMissing($enrollment);
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);
});

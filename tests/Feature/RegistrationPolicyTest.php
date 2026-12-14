<?php

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\User;
use App\Policies\RegistrationPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

describe('registration policy registration and permissions', function () {
    test('registers RegistrationPolicy for the Registration model via #[UsePolicy]', function () {
        expect(Gate::getPolicyFor(Registration::class))->toBeInstanceOf(RegistrationPolicy::class);
    });

    test('enforces viewAny, view, create, update, and restore permissions by role', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $ownerTrainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();
        $registration = Registration::factory()->for($ownerTrainee, 'trainee')->create();

        foreach ([$superAdmin, $admin] as $privilegedUser) {
            expect($privilegedUser->can('viewAny', Registration::class))->toBeTrue()
                ->and($privilegedUser->can('view', $registration))->toBeTrue()
                ->and($privilegedUser->can('create', Registration::class))->toBeTrue()
                ->and($privilegedUser->can('update', $registration))->toBeTrue()
                ->and($privilegedUser->can('restore', $registration))->toBeTrue();
        }

        expect($trainer->can('viewAny', Registration::class))->toBeTrue()
            ->and($trainer->can('view', $registration))->toBeTrue()
            ->and($trainer->can('create', Registration::class))->toBeFalse()
            ->and($trainer->can('update', $registration))->toBeFalse()
            ->and($trainer->can('restore', $registration))->toBeFalse();

        expect($ownerTrainee->can('viewAny', Registration::class))->toBeFalse()
            ->and($ownerTrainee->can('view', $registration))->toBeTrue()
            ->and($ownerTrainee->can('create', Registration::class))->toBeFalse()
            ->and($ownerTrainee->can('update', $registration))->toBeFalse()
            ->and($ownerTrainee->can('restore', $registration))->toBeFalse();

        expect($otherTrainee->can('viewAny', Registration::class))->toBeFalse()
            ->and($otherTrainee->can('view', $registration))->toBeFalse()
            ->and($otherTrainee->can('create', Registration::class))->toBeFalse()
            ->and($otherTrainee->can('update', $registration))->toBeFalse()
            ->and($otherTrainee->can('restore', $registration))->toBeFalse();

        expect($staff->can('viewAny', Registration::class))->toBeFalse()
            ->and($staff->can('view', $registration))->toBeFalse()
            ->and($staff->can('create', Registration::class))->toBeFalse()
            ->and($staff->can('update', $registration))->toBeFalse()
            ->and($staff->can('restore', $registration))->toBeFalse();
    });

    test('allows admin and super-admin to delete and forceDelete a registration without payments and denies other roles', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();
        $registration = Registration::factory()->for($trainee, 'trainee')->create();

        foreach ([$superAdmin, $admin] as $privilegedUser) {
            expect(Gate::forUser($privilegedUser)->inspect('delete', $registration)->allowed())->toBeTrue()
                ->and(Gate::forUser($privilegedUser)->inspect('forceDelete', $registration)->allowed())->toBeTrue();
        }

        foreach ([$trainer, $trainee, $staff] as $unprivilegedUser) {
            expect(Gate::forUser($unprivilegedUser)->inspect('delete', $registration)->denied())->toBeTrue()
                ->and(Gate::forUser($unprivilegedUser)->inspect('forceDelete', $registration)->denied())->toBeTrue();
        }
    });

    test('denies delete and forceDelete with 409 for admin and super-admin when registration has payments', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $onlySuperAdmin = User::factory()->create();
        $onlySuperAdmin->assign('super-admin');
        $admin = Admin::factory()->create();
        $trainer = Trainer::factory()->create();
        $staff = Staff::factory()->create();
        $trainee = Trainee::factory()->create();

        $registration = Registration::factory()->for($trainee, 'trainee')->create();
        Payment::factory()->for($registration)->create();

        $freshRegistration = Registration::findOrFail($registration->id);
        $eagerLoadedRegistration = Registration::query()->withExists('payments')->findOrFail($registration->id);

        foreach ([$freshRegistration, $eagerLoadedRegistration] as $target) {
            foreach ([$superAdmin, $onlySuperAdmin, $admin] as $privilegedUser) {
                $deleteResponse = Gate::forUser($privilegedUser)->inspect('delete', $target);
                $forceDeleteResponse = Gate::forUser($privilegedUser)->inspect('forceDelete', $target);

                expect($deleteResponse->denied())->toBeTrue()
                    ->and($deleteResponse->message())->toBe('Cannot delete a registration that has payments')
                    ->and($deleteResponse->status())->toBe(409);

                expect($forceDeleteResponse->denied())->toBeTrue()
                    ->and($forceDeleteResponse->message())->toBe('Cannot delete a registration that has payments')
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

describe('registration observer policy enforcement during authenticated deletes', function () {
    test('denies non-admin user deleting a registration without payments through RegistrationPolicy', function () {
        $trainee = Trainee::factory()->create();
        $registration = Registration::factory()->for($trainee, 'trainee')->create();

        Sanctum::actingAs($trainee);

        expect(fn () => $registration->delete())
            ->toThrow(AuthorizationException::class);

        $this->assertModelExists($registration);
    });

    test('denies admin and super-admin deleting a registration with payments through RegistrationObserver and RegistrationPolicy with 409', function (Closure $createActor) {
        $actor = $createActor();
        $payment = Payment::factory()->create();
        $registration = $payment->registration;

        Sanctum::actingAs($actor);

        $exception = null;
        try {
            $registration->delete();
        } catch (AuthorizationException $e) {
            $exception = $e;
        }

        expect($exception)->toBeInstanceOf(AuthorizationException::class)
            ->and($exception->getMessage())->toBe('Cannot delete a registration that has payments')
            ->and($exception->status())->toBe(409);

        $this->assertModelExists($registration);
        $this->assertModelExists($payment);
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);

    test('allows admin and super-admin to delete a registration without payments', function (Closure $createActor) {
        $actor = $createActor();
        $registration = Registration::factory()->create();

        Sanctum::actingAs($actor);

        $registration->delete();

        $this->assertModelMissing($registration);
    })->with([
        'admin' => [fn () => Admin::factory()->create()],
        'super-admin' => [fn () => Admin::factory()->superAdmin()->create()],
    ]);
});

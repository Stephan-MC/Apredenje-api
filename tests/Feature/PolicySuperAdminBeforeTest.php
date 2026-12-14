<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\BatchType;
use App\Models\Internship;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\Registration;
use App\Models\Session;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

test('grants super-admin pre-authorization across all standard policies while falling through for non-super-admins', function (string $modelClass, Closure $createModel) {
    $superAdmin = User::factory()->create();
    $superAdmin->assign('super-admin');

    $plainUser = User::factory()->create();
    $instance = $createModel();

    expect($superAdmin->isA('super-admin'))->toBeTrue()
        ->and($superAdmin->isAn('admin'))->toBeFalse();

    $superAdminGate = Gate::forUser($superAdmin);
    $plainUserGate = Gate::forUser($plainUser);

    expect($superAdminGate->allows('viewAny', $modelClass))->toBeTrue()
        ->and($superAdminGate->allows('create', $modelClass))->toBeTrue()
        ->and($plainUserGate->allows('create', $modelClass))->toBeFalse();

    foreach (['view', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
        expect($superAdminGate->allows($ability, $instance))->toBeTrue();
    }

    foreach (['update', 'delete', 'restore', 'forceDelete'] as $restrictedAbility) {
        expect($plainUserGate->allows($restrictedAbility, $instance))->toBeFalse();
    }
})->with([
    'AcademicPeriod' => [AcademicPeriod::class, fn () => AcademicPeriod::factory()->create()],
    'Admin' => [Admin::class, fn () => Admin::factory()->create()],
    'Batch' => [Batch::class, fn () => Batch::factory()->create()],
    'BatchType' => [BatchType::class, fn () => BatchType::factory()->create()],
    'Internship' => [Internship::class, fn () => Internship::factory()->create()],
    'Payment' => [Payment::class, fn () => Payment::factory()->create()],
    'Quiz' => [Quiz::class, fn () => Quiz::factory()->create()],
    'Session' => [Session::class, fn () => Session::factory()->create()],
    'Staff' => [Staff::class, fn () => Staff::factory()->create()],
    'Trainee' => [Trainee::class, fn () => Trainee::factory()->create()],
    'Trainer' => [Trainer::class, fn () => Trainer::factory()->create()],
    'Training' => [Training::class, fn () => Training::factory()->create()],
]);

test('preserves RegistrationPolicy payment deletion guard while granting super-admin pre-authorization for other abilities', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->assign('super-admin');

    $registrationWithoutPayments = Registration::factory()->create();
    $registrationWithPayments = Registration::factory()->create();
    Payment::factory()->for($registrationWithPayments)->create();

    $gate = Gate::forUser($superAdmin);

    expect($gate->allows('viewAny', Registration::class))->toBeTrue()
        ->and($gate->allows('view', $registrationWithPayments))->toBeTrue()
        ->and($gate->allows('create', Registration::class))->toBeTrue()
        ->and($gate->allows('update', $registrationWithPayments))->toBeTrue()
        ->and($gate->allows('restore', $registrationWithPayments))->toBeTrue()
        ->and($gate->allows('delete', $registrationWithoutPayments))->toBeTrue()
        ->and($gate->allows('forceDelete', $registrationWithoutPayments))->toBeTrue();

    foreach (['delete', 'forceDelete'] as $ability) {
        $response = $gate->inspect($ability, $registrationWithPayments);

        expect($response->denied())->toBeTrue()
            ->and($response->message())->toBe('Cannot delete a registration that has payments')
            ->and($response->status())->toBe(409);
    }
});

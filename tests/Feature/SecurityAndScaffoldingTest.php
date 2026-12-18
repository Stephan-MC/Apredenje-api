<?php

use App\Models\AcademicPeriod;
use App\Models\Admin;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\Training;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use App\Notifications\WelcomeUserNotification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function () {
    BouncerFacade::dontCache();
});

test('submodels filter correctly by role via newQuery and assign role on creation', function () {
    $staff = Staff::create([
        'first_name' => 'Staff',
        'last_name' => 'User',
        'email' => 'staff@test.com',
        'password' => 'password123',
    ]);

    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'admin@test.com',
        'password' => 'password123',
    ]);

    $trainer = Trainer::create([
        'first_name' => 'Trainer',
        'last_name' => 'User',
        'email' => 'trainer@test.com',
        'password' => 'password123',
    ]);

    $trainee = Trainee::create([
        'first_name' => 'Trainee',
        'last_name' => 'User',
        'email' => 'trainee@test.com',
        'password' => 'password123',
    ]);

    expect($admin)->toBeInstanceOf(Staff::class)
        ->and(Staff::count())->toBe(2)
        ->and(Admin::count())->toBe(1)
        ->and(Trainer::count())->toBe(1)
        ->and(Trainee::count())->toBe(1)
        ->and(Staff::pluck('id')->all())->toEqualCanonicalizing([$staff->id, $admin->id])
        ->and(Admin::first()->id)->toBe($admin->id)
        ->and(Trainer::first()->id)->toBe($trainer->id)
        ->and(Trainee::first()->id)->toBe($trainee->id);
});

test('unauthenticated users cannot access API endpoints', function () {
    $training = Training::factory()->create();

    $this->getJson($this->apiUrl('/trainings'))->assertUnauthorized();
    $this->getJson($this->apiUrl('/admins'))->assertUnauthorized();
    $this->getJson($this->apiUrl('/staff'))->assertUnauthorized();
    $this->getJson($this->apiUrl('/trainers'))->assertUnauthorized();
    $this->getJson($this->apiUrl('/trainees'))->assertUnauthorized();
    $this->getJson($this->apiUrl('/internships'))->assertUnauthorized();
    $this->getJson($this->apiUrl('/batches'))->assertUnauthorized();
    $this->getJson($this->apiUrl("/training/{$training->id}/quizzes"))->assertUnauthorized();
    $this->getJson($this->apiUrl('/payments'))->assertUnauthorized();
});

test('admin can perform full CRUD on staff while non-admins are forbidden', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'Boss',
        'email' => 'admin-boss@test.com',
        'password' => 'password123',
    ]);

    $trainer = Trainer::create([
        'first_name' => 'Trainer',
        'last_name' => 'Guy',
        'email' => 'trainer-guy@test.com',
        'password' => 'password123',
    ]);

    // Non-admin trainer cannot view staff
    Sanctum::actingAs($trainer);
    $this->getJson($this->apiUrl('/staff'))->assertForbidden();
    $this->postJson($this->apiUrl('/staff'), [
        'first_name' => 'New',
        'last_name' => 'Staff',
        'email' => 'staff-guy@test.com',
        'password' => 'password123',
    ])->assertForbidden();

    // Admin can perform full CRUD on staff
    Sanctum::actingAs($admin);

    $postRes = $this->postJson($this->apiUrl('/staff'), [
        'first_name' => 'Office',
        'last_name' => 'Staff',
        'email' => 'office-staff@test.com',
        'password' => 'password123',
    ]);
    $postRes->assertCreated();
    $staffId = $postRes->json('id');

    $this->getJson($this->apiUrl('/staff'))
        ->assertOk()
        ->assertJsonFragment(['email' => 'office-staff@test.com']);

    $this->getJson($this->apiUrl("/staff/{$staffId}"))
        ->assertOk()
        ->assertJsonPath('first_name', 'Office');

    $this->putJson($this->apiUrl("/staff/{$staffId}"), [
        'first_name' => 'Senior Office',
    ])->assertOk()
        ->assertJsonPath('first_name', 'Senior Office');

    $this->deleteJson($this->apiUrl("/staff/{$staffId}"))
        ->assertNoContent();

    expect(Staff::find($staffId))->toBeNull();
});

test('admin can perform full CRUD on training', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'Boss',
        'email' => 'admin-boss@test.com',
        'password' => 'password123',
    ]);

    Sanctum::actingAs($admin);

    $postResponse = $this->postJson($this->apiUrl('/training'), [
        'title' => 'Web Security Masterclass',
        'code' => 'SEC-101',
        'fee' => 500,
    ]);
    $postResponse->assertCreated()
        ->assertJsonPath('title', 'Web Security Masterclass');

    $trainingId = $postResponse->json('id');

    $this->getJson($this->apiUrl('/trainings'))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Web Security Masterclass']);

    $this->getJson($this->apiUrl("/training/{$trainingId}"))
        ->assertOk()
        ->assertJsonPath('id', $trainingId);

    $this->putJson($this->apiUrl("/training/{$trainingId}"), [
        'title' => 'Advanced Web Security',
    ])->assertOk()
        ->assertJsonPath('title', 'Advanced Web Security');

    $this->deleteJson($this->apiUrl("/training/{$trainingId}"))
        ->assertNoContent();

    expect(Training::find($trainingId))->toBeNull();
});

test('non-admin trainee cannot create training', function () {
    $trainee = Trainee::create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'trainee-jane@test.com',
        'password' => 'password123',
    ]);

    Sanctum::actingAs($trainee);

    $this->postJson($this->apiUrl('/training'), [
        'title' => 'Unauthorized Course',
        'code' => 'UNAUTH-1',
        'fee' => 100,
    ])->assertForbidden();
});

test('trainers cannot update trainings even when assigned to them', function () {
    $trainer1 = Trainer::create([
        'first_name' => 'Trainer',
        'last_name' => 'One',
        'email' => 'trainer1@test.com',
        'password' => 'password123',
    ]);

    $trainer2 = Trainer::create([
        'first_name' => 'Trainer',
        'last_name' => 'Two',
        'email' => 'trainer2@test.com',
        'password' => 'password123',
    ]);

    $training = Training::create([
        'title' => 'Trainer 1 Training',
        'code' => 'TR1',
        'fee' => 200,
        'trainer_id' => $trainer1->id,
    ]);

    Sanctum::actingAs($trainer1);
    $this->putJson($this->apiUrl("/training/{$training->id}"), [
        'title' => 'Trainer 1 Updated',
    ])->assertForbidden();

    Sanctum::actingAs($trainer2);
    $this->putJson($this->apiUrl("/training/{$training->id}"), [
        'title' => 'Trainer 2 Tampering',
    ])->assertForbidden();
});

test('admin can manage user models and observers assign appropriate role', function () {
    $superAdmin = Admin::factory()->superAdmin()->create([
        'first_name' => 'Super',
        'last_name' => 'Admin',
        'email' => 'super@test.com',
        'password' => 'password123',
    ]);
    Sanctum::actingAs($superAdmin);

    $adminRes = $this->postJson($this->apiUrl('/admin'), [
        'first_name' => 'New',
        'last_name' => 'Admin',
        'email' => 'newadmin@test.com',
        'password' => 'secret1234',
    ]);
    $adminRes->assertCreated();
    expect(Admin::where('email', 'newadmin@test.com')->first()->isAn('admin'))->toBeTrue();

    $trainerRes = $this->postJson($this->apiUrl('/trainer'), [
        'first_name' => 'New',
        'last_name' => 'Trainer',
        'email' => 'newtrainer@test.com',
        'password' => 'secret1234',
    ]);
    $trainerRes->assertCreated();
    expect(Trainer::where('email', 'newtrainer@test.com')->first()->isA('trainer'))->toBeTrue();

    $traineeRes = $this->postJson($this->apiUrl('/trainee'), [
        'first_name' => 'New',
        'last_name' => 'Trainee',
        'email' => 'newtrainee@test.com',
        'password' => 'secret1234',
    ]);
    $traineeRes->assertCreated();
    expect(Trainee::where('email', 'newtrainee@test.com')->first()->isA('trainee'))->toBeTrue();
});

test('quizzes and payments security policies work as expected', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'Root',
        'email' => 'root@test.com',
        'password' => 'password123',
    ]);

    $trainer = Trainer::create([
        'first_name' => 'Trainer',
        'last_name' => 'Bob',
        'email' => 'bob@test.com',
        'password' => 'password123',
    ]);

    $trainee = Trainee::create([
        'first_name' => 'Trainee',
        'last_name' => 'Alice',
        'email' => 'alice@test.com',
        'password' => 'password123',
    ]);

    $training = Training::create([
        'title' => 'Database Design',
        'code' => 'DB-201',
        'fee' => 350,
        'trainer_id' => $trainer->id,
    ]);

    $academicPeriod = AcademicPeriod::factory()->create();

    $enrollment = Enrollment::create([
        'trainee_id' => $trainee->id,
        'training_id' => $training->id,
        'academic_period_id' => $academicPeriod->id,
        'registrar_id' => $admin->id,
        'fee' => 350,
    ]);

    // Admin creates payment
    Sanctum::actingAs($admin);
    $paymentRes = $this->postJson($this->apiUrl('/payment'), [
        'payable_type' => 'enrollment',
        'payable_id' => $enrollment->id,
        'amount' => 350,
    ]);
    $paymentRes->assertCreated();
    $paymentId = $paymentRes->json('id');

    // Trainee cannot view all payments
    Sanctum::actingAs($trainee);
    $this->getJson($this->apiUrl('/payments'))->assertForbidden();

    // Trainee can view own payment
    $this->getJson($this->apiUrl("/payment/{$paymentId}"))->assertOk();

    // Trainee cannot create quiz
    $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), [
        'academic_period_id' => $academicPeriod->id,
        'mark' => 100,
    ])->assertForbidden();

    // Trainer can create quiz
    Sanctum::actingAs($trainer);
    $quizRes = $this->postJson($this->apiUrl("/training/{$training->id}/quiz"), [
        'academic_period_id' => $academicPeriod->id,
        'mark' => 100,
    ]);
    $quizRes->assertCreated();
});

test('admin authenticated via api login retains bouncer roles across protected endpoints', function () {
    $admin = Admin::factory()->create([
        'email' => 'login-admin@test.com',
        'password' => 'password123',
    ]);

    $this->from('http://localhost')->postJson($this->apiUrl('/login'), [
        'email' => 'login-admin@test.com',
        'password' => 'password123',
    ])->assertOk();

    expect(Auth::guard('web')->user())
        ->toBeInstanceOf(User::class)
        ->and(Auth::guard('web')->user()->id)->toBe($admin->id)
        ->and(Auth::guard('web')->user()->isAn('admin'))->toBeTrue();

    $this->app->make('auth')->forgetGuards();

    $this->from('http://localhost')->getJson($this->apiUrl('/staff'))->assertOk();

    $this->from('http://localhost')->postJson($this->apiUrl('/staff'), [
        'first_name' => 'Logged',
        'last_name' => 'Staff',
        'email' => 'logged-staff@test.com',
        'password' => 'password123',
    ])->assertCreated();
});

test('trainer authenticated via api login retains bouncer role for assigned training', function () {
    $trainer = Trainer::factory()->create([
        'email' => 'login-trainer@test.com',
        'password' => 'password123',
    ]);

    $training = Training::create([
        'title' => 'Auth Roles Course',
        'code' => 'ROLE-101',
        'fee' => 150,
        'trainer_id' => $trainer->id,
    ]);

    $academicPeriod = AcademicPeriod::factory()->create();

    $this->from('http://localhost')->postJson($this->apiUrl('/login'), [
        'email' => 'login-trainer@test.com',
        'password' => 'password123',
    ])->assertOk();

    $this->app->make('auth')->forgetGuards();

    $this->from('http://localhost')->postJson($this->apiUrl("/training/{$training->id}/quiz"), [
        'academic_period_id' => $academicPeriod->id,
        'mark' => 100,
    ])->assertCreated()
        ->assertJsonPath('training_id', $training->id);

    $this->from('http://localhost')->getJson($this->apiUrl('/staff'))->assertForbidden();
});

test('regular admin can only view and update themselves while super-admin manages all admins', function () {
    $admin1 = Admin::factory()->create(['first_name' => 'AdminOne']);
    $admin2 = Admin::factory()->create(['first_name' => 'AdminTwo']);
    $superAdmin = Admin::factory()->superAdmin()->create();

    Sanctum::actingAs($admin1);

    $this->getJson($this->apiUrl('/admins'))->assertForbidden();
    $this->postJson($this->apiUrl('/admin'), [
        'first_name' => 'Blocked',
        'last_name' => 'Admin',
        'email' => 'blocked-admin@test.com',
        'password' => 'secret1234',
    ])->assertForbidden();
    $this->getJson($this->apiUrl("/admin/{$admin2->id}"))->assertForbidden();
    $this->putJson($this->apiUrl("/admin/{$admin2->id}"), ['first_name' => 'Tampered'])->assertForbidden();
    $this->deleteJson($this->apiUrl("/admin/{$admin2->id}"))->assertForbidden();

    $this->getJson($this->apiUrl("/admin/{$admin1->id}"))
        ->assertOk()
        ->assertJsonPath('id', $admin1->id);

    $this->putJson($this->apiUrl("/admin/{$admin1->id}"), ['first_name' => 'SelfUpdated'])
        ->assertOk()
        ->assertJsonPath('first_name', 'SelfUpdated');

    Sanctum::actingAs($superAdmin);

    $this->getJson($this->apiUrl('/admins'))->assertOk();
    $this->getJson($this->apiUrl("/admin/{$admin2->id}"))->assertOk();
    $this->putJson($this->apiUrl("/admin/{$admin2->id}"), ['first_name' => 'SuperUpdated'])
        ->assertOk()
        ->assertJsonPath('first_name', 'SuperUpdated');
    $this->deleteJson($this->apiUrl("/admin/{$admin2->id}"))->assertNoContent();

    expect(Admin::find($admin2->id))->toBeNull();
});

test('create super admin command creates a new super-admin and promotes an existing user', function () {
    $this->artisan('app:create-super-admin', [
        '--first-name' => 'Cli',
        '--last-name' => 'SuperAdmin',
        '--email' => 'cli-super@test.com',
        '--password' => 'secret1234',
    ])->assertSuccessful();

    $created = Admin::where('email', 'cli-super@test.com')->first();

    expect($created)->not->toBeNull()
        ->and($created->isA('staff'))->toBeTrue()
        ->and($created->isAn('admin'))->toBeTrue()
        ->and($created->isA('super-admin'))->toBeTrue();

    $existingAdmin = Admin::factory()->create(['email' => 'promote-me@test.com']);
    $plainUser = User::factory()->create(['email' => 'promote-plain@test.com']);

    $this->artisan('app:create-super-admin', [
        '--email' => 'promote-me@test.com',
    ])->assertSuccessful();

    $this->artisan('app:create-super-admin', [
        '--email' => 'promote-plain@test.com',
    ])->assertSuccessful();

    $promotedPlainUser = Admin::where('email', 'promote-plain@test.com')->first();

    expect($existingAdmin->fresh()->isA('super-admin'))->toBeTrue()
        ->and($promotedPlainUser)->not->toBeNull()
        ->and($promotedPlainUser->id)->toBe($plainUser->id)
        ->and($promotedPlainUser->isA('staff'))->toBeTrue()
        ->and($promotedPlainUser->isAn('admin'))->toBeTrue()
        ->and($promotedPlainUser->isA('super-admin'))->toBeTrue();
});

test('welcome and payment notifications are queued instead of sent synchronously during requests', function () {
    $admin = Admin::factory()->create();
    $trainer = Trainer::factory()->create();
    $trainee = Trainee::factory()->create();
    $training = Training::create([
        'title' => 'Queued Mails',
        'code' => 'QUEUE-101',
        'fee' => 250,
        'trainer_id' => $trainer->id,
    ]);
    $academicPeriod = AcademicPeriod::factory()->create();
    $enrollment = Enrollment::create([
        'trainee_id' => $trainee->id,
        'training_id' => $training->id,
        'academic_period_id' => $academicPeriod->id,
        'registrar_id' => $admin->id,
        'fee' => 250,
    ]);

    Queue::fake([SendQueuedNotifications::class]);
    Mail::fake();
    Sanctum::actingAs($admin);

    $this->postJson($this->apiUrl('/staff'), [
        'first_name' => 'Queued',
        'last_name' => 'Staff',
        'email' => 'queued-staff@test.com',
        'password' => 'password123',
    ])->assertCreated();

    $this->postJson($this->apiUrl('/payment'), [
        'payable_type' => 'enrollment',
        'payable_id' => $enrollment->id,
        'amount' => 250,
    ])->assertCreated();

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof WelcomeUserNotification
        && $job->afterCommit === true);

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof PaymentReceivedNotification
        && $job->afterCommit === true);

    Mail::assertNothingSent();
});

test('deleting a staff member preserves enrollments and linked payments', function () {
    $admin = Admin::factory()->create();
    $staff = Staff::factory()->create();
    $trainer = Trainer::factory()->create();
    $trainee = Trainee::factory()->create();
    $training = Training::create([
        'title' => 'Data Integrity',
        'code' => 'INT-101',
        'fee' => 400,
        'trainer_id' => $trainer->id,
    ]);

    $academicPeriod = AcademicPeriod::factory()->create();
    $enrollment = Enrollment::create([
        'trainee_id' => $trainee->id,
        'training_id' => $training->id,
        'academic_period_id' => $academicPeriod->id,
        'registrar_id' => $staff->id,
        'fee' => 400,
    ]);

    $payment = Payment::create([
        'payable_type' => 'enrollment',
        'payable_id' => $enrollment->id,
        'registrar_id' => $staff->id,
        'amount' => 400,
    ]);

    Sanctum::actingAs($admin);

    $this->deleteJson($this->apiUrl("/staff/{$staff->id}"))
        ->assertNoContent();

    $this->assertSoftDeleted($staff);

    expect(Staff::find($staff->id))->toBeNull()
        ->and($enrollment->fresh())->not->toBeNull()
        ->and($enrollment->fresh()->registrar_id)->toBe($staff->id)
        ->and($payment->fresh())->not->toBeNull()
        ->and($payment->fresh()->payable_type)->toBe('enrollment')
        ->and($payment->fresh()->payable_id)->toBe($enrollment->id)
        ->and($payment->fresh()->registrar_id)->toBe($staff->id);

    $staff->forceDelete();

    $this->assertModelMissing($staff);

    expect($enrollment->fresh())->not->toBeNull()
        ->and($enrollment->fresh()->registrar_id)->toBeNull()
        ->and($payment->fresh())->not->toBeNull()
        ->and($payment->fresh()->payable_type)->toBe('enrollment')
        ->and($payment->fresh()->payable_id)->toBe($enrollment->id)
        ->and($payment->fresh()->registrar_id)->toBeNull();
});

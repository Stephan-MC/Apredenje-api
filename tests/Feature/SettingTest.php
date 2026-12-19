<?php

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
    Mail::fake();
});

describe('settings endpoints and authorization', function () {
    test('seeds registration_fee defaulting to zero idempotently', function () {
        $this->seed(SettingSeeder::class);
        $this->seed(SettingSeeder::class);

        expect(Setting::query()->count())->toBe(1)
            ->and(Setting::get('registration_fee'))->toBe('0');
    });

    test('allows admins and super-admins to list, view, and update registration_fee while denying non-admins', function () {
        $this->seed(SettingSeeder::class);

        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $staff = Staff::factory()->create();
        $trainer = Trainer::factory()->create();
        $trainee = Trainee::factory()->create();

        $this->getJson($this->apiUrl('/settings'))->assertUnauthorized();
        $this->getJson($this->apiUrl('/setting/registration_fee'))->assertUnauthorized();
        $this->putJson($this->apiUrl('/setting/registration_fee'), ['value' => 50])->assertUnauthorized();

        foreach ([$staff, $trainer, $trainee] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl('/settings'))->assertForbidden();
            $this->getJson($this->apiUrl('/setting/registration_fee'))->assertForbidden();
            $this->putJson($this->apiUrl('/setting/registration_fee'), ['value' => 50])->assertForbidden();
        }

        foreach ([$admin, $superAdmin] as $actor) {
            Sanctum::actingAs($actor);

            $this->getJson($this->apiUrl('/settings'))
                ->assertOk()
                ->assertJsonFragment(['key' => 'registration_fee']);

            $this->getJson($this->apiUrl('/setting/registration_fee'))
                ->assertOk()
                ->assertJsonPath('key', 'registration_fee');
        }

        Sanctum::actingAs($admin);

        // Invalid values rejected for registration_fee
        $this->putJson($this->apiUrl('/setting/registration_fee'), ['value' => 'not-a-number'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value']);

        $this->putJson($this->apiUrl('/setting/registration_fee'), ['value' => -10])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value']);

        // Valid update persists and invalidates cache
        $this->putJson($this->apiUrl('/setting/registration_fee'), ['value' => 75.5])
            ->assertOk()
            ->assertJsonPath('key', 'registration_fee')
            ->assertJsonPath('value', '75.5');

        expect((float) Setting::get('registration_fee'))->toBe(75.5);
    });
});

describe('trainee creation registration fee payment', function () {
    test('creates a registration payment attached to the trainee using the configured setting and snapshots amount', function () {
        $admin = Admin::factory()->create();
        Setting::set('registration_fee', 50);

        Sanctum::actingAs($admin);

        $firstRes = $this->postJson($this->apiUrl('/trainee'), [
            'first_name' => 'First',
            'last_name' => 'Trainee',
            'email' => 'first-trainee@test.com',
            'password' => 'password123',
        ])->assertCreated();

        $firstTraineeId = $firstRes->json('id');

        $this->assertDatabaseHas('payments', [
            'payable_type' => 'trainee',
            'payable_id' => $firstTraineeId,
            'registrar_id' => $admin->id,
            'amount' => 50,
        ]);

        // Admin updates registration_fee to 80; new trainees pay 80 while existing payment stays 50
        $this->putJson($this->apiUrl('/setting/registration_fee'), ['value' => 80])
            ->assertOk();

        $secondRes = $this->postJson($this->apiUrl('/trainee'), [
            'first_name' => 'Second',
            'last_name' => 'Trainee',
            'email' => 'second-trainee@test.com',
            'password' => 'password123',
        ])->assertCreated();

        $secondTraineeId = $secondRes->json('id');

        expect((float) Trainee::findOrFail($firstTraineeId)->registrations()->first()->amount)->toBe(50.0)
            ->and((float) Trainee::findOrFail($secondTraineeId)->registrations()->first()->amount)->toBe(80.0);
    });

    test('skips creating a registration payment when registration_fee setting is zero', function () {
        $admin = Admin::factory()->create();
        Setting::set('registration_fee', 0);

        Sanctum::actingAs($admin);

        $this->postJson($this->apiUrl('/trainee'), [
            'first_name' => 'Free',
            'last_name' => 'Trainee',
            'email' => 'free-trainee@test.com',
            'password' => 'password123',
        ])->assertCreated();

        expect(Payment::query()->count())->toBe(0);
    });
});

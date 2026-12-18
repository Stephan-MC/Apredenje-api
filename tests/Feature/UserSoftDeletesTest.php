<?php

use App\Models\Admin;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
});

describe('user soft deletes', function () {
    test('users table has deleted_at column', function () {
        expect(Schema::hasColumn('users', 'deleted_at'))->toBeTrue();
    });

    test('soft-deletes, queries trashed records with roles intact, and restores user and subclasses', function (string $modelClass, Closure $createModel, array $expectedRoles) {
        $model = $createModel();
        $id = $model->id;

        $model->delete();

        $this->assertSoftDeleted('users', ['id' => $id]);

        expect($modelClass::find($id))->toBeNull()
            ->and($modelClass::onlyTrashed()->find($id))->not->toBeNull()
            ->and($modelClass::withTrashed()->find($id))->not->toBeNull()
            ->and($model->fresh()->deleted_at)->not->toBeNull();

        foreach ($expectedRoles as $role) {
            expect($model->fresh()->isA($role))->toBeTrue();
        }

        $model->restore();

        $restored = $modelClass::find($id);

        expect($restored)->not->toBeNull()
            ->and($restored->deleted_at)->toBeNull();

        foreach ($expectedRoles as $role) {
            expect($restored->isA($role))->toBeTrue();
        }
    })->with([
        'User' => [User::class, fn () => User::factory()->create(), []],
        'Staff' => [Staff::class, fn () => Staff::factory()->create(), ['staff']],
        'Admin' => [Admin::class, fn () => Admin::factory()->create(), ['staff', 'admin']],
        'Trainer' => [Trainer::class, fn () => Trainer::factory()->create(), ['trainer']],
        'Trainee' => [Trainee::class, fn () => Trainee::factory()->create(), ['trainee']],
    ]);

    test('revokes sanctum tokens and blocks login when a user is soft-deleted', function () {
        $user = Trainee::factory()->create([
            'email' => 'soft-deleted@apredenje.test',
            'password' => 'secret1234',
        ]);
        $token = $user->createToken('api-token')->accessToken;

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->id,
            'tokenable_id' => $user->id,
        ]);

        $user->delete();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->id,
        ]);

        $this->postJson($this->apiUrl('/login'), [
            'email' => 'soft-deleted@apredenje.test',
            'password' => 'secret1234',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    });

    test('forceDelete permanently removes the user and detaches bouncer roles', function () {
        $admin = Admin::factory()->superAdmin()->create();
        $adminId = $admin->id;

        $this->assertDatabaseHas('assigned_roles', [
            'entity_id' => $adminId,
            'entity_type' => User::class,
        ]);

        $admin->forceDelete();

        $this->assertModelMissing($admin);

        $this->assertDatabaseMissing('assigned_roles', [
            'entity_id' => $adminId,
            'entity_type' => User::class,
        ]);
    });
});

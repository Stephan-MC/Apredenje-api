<?php

use App\Models\Admin;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Trainer;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function (): void {
    BouncerFacade::dontCache();
    Mail::fake();
});

describe('enrollment.payment nested resource', function () {
    test('lists and shows enrollment payments for admin, super-admin, and owning trainee with scoped binding', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $staff = Staff::factory()->create();
        $trainer = Trainer::factory()->create();
        $trainee = Trainee::factory()->create();
        $otherTrainee = Trainee::factory()->create();

        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->create(['fee' => 500]);
        $otherEnrollment = Enrollment::factory()->for($otherTrainee, 'trainee')->create(['fee' => 500]);

        $payment = Payment::factory()->forEnrollment($enrollment)->create(['amount' => 200]);
        $otherPayment = Payment::factory()->forEnrollment($otherEnrollment)->create(['amount' => 150]);

        $this->getJson($this->apiUrl("/enrollment/{$enrollment->id}/payments"))->assertUnauthorized();

        foreach ([$superAdmin, $admin, $trainee] as $actor) {
            Sanctum::actingAs($actor);

            $this->getJson($this->apiUrl("/enrollment/{$enrollment->id}/payments"))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $payment->id);

            $this->getJson($this->apiUrl("/enrollment/{$enrollment->id}/payment/{$payment->id}"))
                ->assertOk()
                ->assertJsonPath('id', $payment->id)
                ->assertJsonPath('payable_type', 'enrollment')
                ->assertJsonPath('payable_id', $enrollment->id);

            // Scoped binding returns 404 when payment belongs to another enrollment
            $this->getJson($this->apiUrl("/enrollment/{$enrollment->id}/payment/{$otherPayment->id}"))
                ->assertNotFound();
        }

        foreach ([$otherTrainee, $staff, $trainer] as $forbiddenActor) {
            Sanctum::actingAs($forbiddenActor);

            $this->getJson($this->apiUrl("/enrollment/{$enrollment->id}/payments"))->assertForbidden();
            $this->getJson($this->apiUrl("/enrollment/{$enrollment->id}/payment/{$payment->id}"))->assertForbidden();
        }
    });

    test('records payments on an enrollment for admins and enforces fee caps', function () {
        $admin = Admin::factory()->create();
        $trainee = Trainee::factory()->create();
        $enrollment = Enrollment::factory()->for($trainee, 'trainee')->create(['fee' => 300]);

        Sanctum::actingAs($trainee);
        $this->postJson($this->apiUrl("/enrollment/{$enrollment->id}/payment"), [
            'amount' => 100,
        ])->assertForbidden();

        Sanctum::actingAs($admin);

        // First partial payment succeeds
        $this->postJson($this->apiUrl("/enrollment/{$enrollment->id}/payment"), [
            'amount' => 200,
        ])
            ->assertCreated()
            ->assertJsonPath('payable_type', 'enrollment')
            ->assertJsonPath('payable_id', $enrollment->id)
            ->assertJsonPath('registrar_id', $admin->id)
            ->assertJsonPath('amount', 200);

        // Overpayment rejected with 422
        $this->postJson($this->apiUrl("/enrollment/{$enrollment->id}/payment"), [
            'amount' => 150,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        // Exact remaining balance succeeds
        $this->postJson($this->apiUrl("/enrollment/{$enrollment->id}/payment"), [
            'amount' => 100,
        ])->assertCreated();

        // Further payment after completion rejected with 422
        $this->postJson($this->apiUrl("/enrollment/{$enrollment->id}/payment"), [
            'amount' => 10,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        expect($enrollment->payments()->count())->toBe(2);
    });

    test('does not expose update or destroy on enrollment.payment and restricts global /payment update and destroy to super-admins', function () {
        $superAdmin = Admin::factory()->superAdmin()->create();
        $admin = Admin::factory()->create();
        $enrollment = Enrollment::factory()->create(['fee' => 500]);
        $payment = Payment::factory()->forEnrollment($enrollment)->create(['amount' => 200]);

        Sanctum::actingAs($superAdmin);

        $this->putJson($this->apiUrl("/enrollment/{$enrollment->id}/payment/{$payment->id}"), [
            'amount' => 250,
        ])->assertMethodNotAllowed();

        $this->patchJson($this->apiUrl("/enrollment/{$enrollment->id}/payment/{$payment->id}"), [
            'amount' => 250,
        ])->assertMethodNotAllowed();

        $this->deleteJson($this->apiUrl("/enrollment/{$enrollment->id}/payment/{$payment->id}"))
            ->assertMethodNotAllowed();

        // Global /payment disallows store
        $this->postJson($this->apiUrl('/payment'), [
            'payable_type' => 'enrollment',
            'payable_id' => $enrollment->id,
            'amount' => 100,
        ])->assertNotFound();

        // Regular admin cannot update or destroy via /payment/{payment}
        Sanctum::actingAs($admin);

        $this->putJson($this->apiUrl("/payment/{$payment->id}"), [
            'amount' => 250,
        ])->assertForbidden();

        $this->deleteJson($this->apiUrl("/payment/{$payment->id}"))
            ->assertForbidden();

        // Super-admin can view, update, and delete via /payment/{payment}
        Sanctum::actingAs($superAdmin);

        $this->getJson($this->apiUrl('/payments'))->assertOk();
        $this->getJson($this->apiUrl("/payment/{$payment->id}"))->assertOk();

        $this->putJson($this->apiUrl("/payment/{$payment->id}"), [
            'amount' => 250,
        ])
            ->assertOk()
            ->assertJsonPath('amount', 250);

        $this->deleteJson($this->apiUrl("/payment/{$payment->id}"))
            ->assertNoContent();

        $this->assertSoftDeleted($payment);
    });
});

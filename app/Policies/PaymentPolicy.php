<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Trainee;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PaymentPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isA('super-admin')) {
            if ($ability === 'forceDelete') {
                return null;
            }

            return true;
        }

        return null;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, ?Trainee $trainee = null): bool
    {
        if ($user->isAn('admin')) {
            return true;
        }

        return $trainee !== null && $user->id === $trainee->id;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Payment $payment): bool
    {
        if ($user->isAn('admin')) {
            return true;
        }

        $payable = $payment->payable;

        if ($payable instanceof Trainee) {
            return $payable->id === $user->id;
        }

        if ($payable instanceof Enrollment) {
            return $payable->trainee_id === $user->id;
        }

        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Payment $payment): bool|Response
    {
        return Response::deny('Only a super admin is authorized to update payments');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Payment $payment): bool|Response
    {
        return Response::deny('Only a super admin is authorized to update payments');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Payment $payment): bool|Response
    {
        return Response::deny('Only a super admin is authorized to restore payments');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Payment $payment): bool|Response
    {
        return Response::deny('Only a super admin is authorized to restore payments');
    }
}

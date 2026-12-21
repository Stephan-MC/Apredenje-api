<?php

namespace App\Policies;

use App\Models\Trainee;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineePolicy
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
    public function viewAny(User $user): bool
    {
        return $user->isAn('admin') || $user->isA('trainer');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Trainee $trainee): bool|Response
    {
        if ($user->isAn('admin')) {
            return true;
        }

        if ($user->id === $trainee->id) return true;

        if ($user->isA('trainer')) {
            return $trainee->enrolledTrainings()
                ->where('trainings.trainer_id', $user->id)
                ->exists();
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
    public function update(User $user, Trainee $trainee): bool
    {
        return $user->isAn('admin') || $user->id === $trainee->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Trainee $trainee): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Trainee $trainee): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Trainee $trainee): bool|Response
    {
        if ($trainee->query()->has('payments')->orHas('registrations')->exists()) {
            return Response::deny('Cannot delete a trainee who already registered or made payments');
        }

        return $user->isAn('admin', 'super-admin');
    }
}

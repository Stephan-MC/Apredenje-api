<?php

namespace App\Policies;

use App\Models\Trainer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TrainerPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isA('super-admin')) {
            if ($ability == 'delete') {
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
    public function view(User $user, Trainer $trainer): bool
    {
        return $user->isAn('admin') || $user->id === $trainer->id;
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
    public function update(User $user, Trainer $trainer): bool
    {
        return $user->isAn('admin') || $user->id === $trainer->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Trainer $trainer): bool|Response
    {
        if ($user->isAn('admin','super-admin')) {
            if ($trainer->trainings()->exists() || $trainer->batches()->exists()) {
                return Response::deny('This trainer cannot be deactivated. Remove his assigned trainings or Batches');
            }

            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Trainer $trainer): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Trainer $trainer): bool
    {
        return $user->isAn('admin');
    }
}

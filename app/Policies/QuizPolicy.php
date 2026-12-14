<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\Registration;
use App\Models\Training;
use App\Models\User;

class QuizPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isA('super-admin', 'admin')) {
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
    public function view(User $user, Quiz $quiz): bool
    {
        if ($quiz->training !== null && $user->id === $quiz->training->trainer_id) {
            return true;
        }

        if ($user->isA('trainee')) {
            return Registration::query()
                ->where('trainee_id', $user->id)
                ->where('training_id', $quiz->training_id)
                ->where('academic_period_id', $quiz->academic_period_id)->exists();
        }

        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, ?Training $training = null): bool
    {
        if ($user->isAn('admin')) {
            return true;
        }

        if ($user->isA('trainer')) {
            return $training === null || $training->trainer_id === $user->id;
        }

        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Quiz $quiz): bool
    {
        if ($user->isAn('admin')) {
            return true;
        }

        if ($user->isA('trainer')) {
            return $quiz->training && $quiz->training->trainer_id === $user->id;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Quiz $quiz): bool
    {
        if ($user->isAn('admin')) {
            return true;
        }

        if ($user->isA('trainer')) {
            return $quiz->training && $quiz->training->trainer_id === $user->id;
        }

        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Quiz $quiz): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Quiz $quiz): bool
    {
        return $user->isAn('admin');
    }
}

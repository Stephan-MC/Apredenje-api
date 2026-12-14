<?php

namespace App\Policies;

use App\Models\AcademicPeriod;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AcademicPeriodPolicy
{
    /**
     * Perform pre-authorization checks.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isA('super-admin')) {
            if ($ability === 'delete') {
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
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, AcademicPeriod $academicPeriod): bool
    {
        return true;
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
    public function update(User $user, AcademicPeriod $academicPeriod): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, AcademicPeriod $academicPeriod): bool|Response
    {

        if ($user->isAn('admin', 'super-admin')) {
            if ($academicPeriod->registrations()->exists() || $academicPeriod->quizzes()->exists() || $academicPeriod->sessions()->exists()) {
                return Response::deny('Cannot delete a period with registrations, quizzes or training sessions');
            }

            return true;
        }

        return false;

    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, AcademicPeriod $academicPeriod): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, AcademicPeriod $academicPeriod): bool
    {
        return $user->isAn('admin');
    }
}

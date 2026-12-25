<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\Training;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class EnrollmentPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isA('super-admin')) {
            if (in_array($ability, ['delete', 'update', 'forceDelete'], true)) {
                return null;
            }

            return true;
        }

        return null;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, ?Training $training = null): bool
    {
        // Ensures the user can view all enrollments belonging to them
        if (request()->route('trainee')?->id === $user->id) {
            return true;
        }

        if ($user->isAn('admin')) {
            return true;
        }

        if ($user->isA('trainer')) {
            return $training === null || $training->trainer_id === $user->id;
        }

        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Enrollment $enrollment, ?Training $training = null): bool
    {
        return $user->isAn('admin')
            || ($user->isA('trainer') && $enrollment->training->trainer_id === $user->id)
            || $enrollment->trainee_id === $user->id;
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
    public function update(User $user, Enrollment $enrollment): bool|Response
    {
        // Do not update enrollment more than 7 days after creation
        if ($enrollment->created_at !== null && $enrollment->created_at->isBefore(now()->subDays(7))) {
            return Response::deny('Timestamp to update this enrollment has been exceeded. The given time stamp was 7 days');
        }

        return $user->isAn('admin', 'super-admin');
    }

    /**
     * Determine whether the user can delete models in general.
     */
    public function deleteAny(User $user): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Enrollment $enrollment): bool|Response
    {
        if (! ($user->isAn('admin') || $user->isA('super-admin'))) {
            return false;
        }

        if ($this->hasPayments($enrollment)) {
            return Response::deny('Cannot delete an enrollment that has payments')
                ->withStatus(409);
        }

        return true;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Enrollment $enrollment): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Enrollment $enrollment): bool|Response
    {
        if (! ($user->isAn('admin') || $user->isA('super-admin'))) {
            return false;
        }

        if ($this->hasPayments($enrollment, includeTrashed: true)) {
            return Response::deny('Cannot delete an enrollment that has payments')
                ->withStatus(409);
        }

        return true;
    }

    private function hasPayments(Enrollment $enrollment, bool $includeTrashed = false): bool
    {
        if (! $includeTrashed && array_key_exists('payments_exists', $enrollment->getAttributes())) {
            return (bool) $enrollment->getAttribute('payments_exists');
        }

        return $enrollment->payments()
            ->when($includeTrashed, fn ($query) => $query->withTrashed())
            ->exists();
    }
}

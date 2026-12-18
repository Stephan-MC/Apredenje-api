<?php

namespace App\Policies;

use App\Models\Registration;
use App\Models\Training;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RegistrationPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isA('super-admin')) {
            if (in_array($ability, ['delete', 'update'])) return null;

            return true;
        }

        return null;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, ?Training $training = null): bool
    {
        // Ensures The user can view all registrations belonging to him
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
    public function view(User $user, Registration $registration, ?Training $training = null): bool
    {
        return $user->isAn('admin')
            || $user->isA('trainer')
            || $registration->trainee_id === $user->id;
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
    public function update(User $user, Registration $registration): bool|Response
    {
        // Donot update registration 2 weeks after creation
        if ($registration->created_at->isAfter(now()->addDays(7))) {
            return Response::deny('Timestamp to update this registration has been exceeded. The given time stamp was 7 days');
        };

        return $user->isAn('admin', 'super-admin');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Registration $registration): bool|Response
    {
        if (! ($user->isAn('admin') || $user->isA('super-admin'))) {
            return false;
        }

        if ($this->hasPayments($registration)) {
            return Response::deny('Cannot delete a registration that has payments')
                ->withStatus(409);
        }

        return true;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Registration $registration): bool
    {
        return $user->isAn('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Registration $registration): bool|Response
    {
        if (! ($user->isAn('admin') || $user->isA('super-admin'))) {
            return false;
        }

        if ($this->hasPayments($registration)) {
            return Response::deny('Cannot delete a registration that has payments')
                ->withStatus(409);
        }

        return true;
    }

    private function hasPayments(Registration $registration): bool
    {
        if (array_key_exists('payments_exists', $registration->getAttributes())) {
            return (bool) $registration->getAttribute('payments_exists');
        }

        return $registration->payments()->exists();
    }
}

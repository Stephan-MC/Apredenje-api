<?php

namespace App\Observers;

use App\Models\Registration;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class RegistrationObserver
{
    /**
     * Handle the Registration "created" event.
     */
    public function created(Registration $registration): void
    {
        //
    }

    /**
     * Handle the Registration "updated" event.
     */
    public function updated(Registration $registration): void
    {
        //
    }

    /**
     * Handle the Registration "deleting" event.
     */
    public function deleting(Registration $registration): void
    {
        if (Auth::check()) {
            Gate::authorize('delete', $registration);

            return;
        }

        if ($registration->payments()->exists()) {
            Response::deny('Cannot delete a registration that has payments')
                ->withStatus(409)
                ->authorize();
        }
    }

    /**
     * Handle the Registration "deleted" event.
     */
    public function deleted(Registration $registration): void
    {
        //
    }

    /**
     * Handle the Registration "restored" event.
     */
    public function restored(Registration $registration): void
    {
        //
    }

    /**
     * Handle the Registration "force deleted" event.
     */
    public function forceDeleted(Registration $registration): void
    {
        //
    }
}

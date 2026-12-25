<?php

namespace App\Observers;

use App\Models\Enrollment;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class EnrollmentObserver
{
    /**
     * Handle the Enrollment "created" event.
     */
    public function created(Enrollment $enrollment): void
    {
        //
    }

    /**
     * Handle the Enrollment "updated" event.
     */
    public function updated(Enrollment $enrollment): void
    {
        //
    }

    /**
     * Handle the Enrollment "deleting" event.
     */
    public function deleting(Enrollment $enrollment): void
    {
        $isForceDeleting = $enrollment->isForceDeleting();

        if (Auth::check()) {
            Gate::authorize($isForceDeleting ? 'forceDelete' : 'delete', $enrollment);

            return;
        }

        $hasPayments = $enrollment->payments()
            ->when($isForceDeleting, fn ($query) => $query->withTrashed())
            ->exists();

        if ($hasPayments) {
            Response::deny('Cannot delete an enrollment that has payments')
                ->withStatus(409)
                ->authorize();
        }
    }

    /**
     * Handle the Enrollment "deleted" event.
     */
    public function deleted(Enrollment $enrollment): void
    {
        //
    }

    /**
     * Handle the Enrollment "restored" event.
     */
    public function restored(Enrollment $enrollment): void
    {
        //
    }

    /**
     * Handle the Enrollment "force deleted" event.
     */
    public function forceDeleted(Enrollment $enrollment): void
    {
        //
    }
}

<?php

namespace App\Observers;

use App\Models\AcademicPeriod;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Auth\Access\Response;

class AcademicPeriodObserver
{
    /**
     * Handle the AcademicPeriod "created" event.
     */
    public function created(AcademicPeriod $academicPeriod): void
    {
        //
    }

    /**
     * Handle the AcademicPeriod "updated" event.
     */
    public function updated(AcademicPeriod $academicPeriod): void
    {
        //
    }

    /**
     * Handle the AcademicPeriod "deleting" event.
     */
    public function deleting(AcademicPeriod $academicPeriod): void
    {
        if (Payment::query()->whereHasMorph('payable', [Enrollment::class], fn ($query) => $query->where('academic_period_id', $academicPeriod->id))->exists()) {
            Response::deny('Cannot delete an academic period that already has payments.')
                ->withStatus(409)
                ->authorize();
        }
    }

    /**
     * Handle the AcademicPeriod "deleted" event.
     */
    public function deleted(AcademicPeriod $academicPeriod): void
    {
        //
    }

    /**
     * Handle the AcademicPeriod "restored" event.
     */
    public function restored(AcademicPeriod $academicPeriod): void
    {
        //
    }

    /**
     * Handle the AcademicPeriod "force deleted" event.
     */
    public function forceDeleted(AcademicPeriod $academicPeriod): void
    {
        //
    }
}

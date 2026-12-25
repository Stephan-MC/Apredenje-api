<?php

namespace App\Observers;

use App\Models\SuperAdmin;

class SuperAdminObserver
{
    /**
     * Handle the SuperAdmin "created" event.
     */
    public function created(SuperAdmin $superAdmin): void
    {
        $superAdmin->assign('super-admin');
    }

    /**
     * Handle the SuperAdmin "updated" event.
     */
    public function updated(SuperAdmin $superAdmin): void
    {
        //
    }

    /**
     * Handle the SuperAdmin "deleted" event.
     */
    public function deleted(SuperAdmin $superAdmin): void
    {
        //
    }

    /**
     * Handle the SuperAdmin "restored" event.
     */
    public function restored(SuperAdmin $superAdmin): void
    {
        //
    }

    /**
     * Handle the SuperAdmin "force deleted" event.
     */
    public function forceDeleted(SuperAdmin $superAdmin): void
    {
        //
    }
}

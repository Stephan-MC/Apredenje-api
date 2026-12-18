<?php

namespace App\Observers;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Trainee;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use Illuminate\Support\Facades\Auth;

class PaymentObserver
{
    /**
     * Handle the Payment "creating" event.
     */
    public function creating(Payment $payment): void
    {
        if (empty($payment->registrar_id) && Auth::check()) {
            $payment->registrar_id = Auth::id();
        }
    }

    /**
     * Handle the Payment "created" event.
     */
    public function created(Payment $payment): void
    {
        $payable = $payment->payable;
        $recipient = null;

        if ($payable instanceof Enrollment) {
            if ($payable->fee === null && $payable->training !== null) {
                $payable->update(['fee' => (int) $payable->training->fee]);
            }

            $recipient = $payable->trainee ?? ($payable->trainee_id ? User::find($payable->trainee_id) : null);
        } elseif ($payable instanceof Trainee) {
            $recipient = $payable;
        }

        if ($recipient !== null && ! empty($recipient->email)) {
            $recipient->notify(new PaymentReceivedNotification($payment));
        }
    }

    /**
     * Handle the Payment "updated" event.
     */
    public function updated(Payment $payment): void
    {
        //
    }

    /**
     * Handle the Payment "deleted" event.
     */
    public function deleted(Payment $payment): void
    {
        //
    }

    /**
     * Handle the Payment "restored" event.
     */
    public function restored(Payment $payment): void
    {
        //
    }

    /**
     * Handle the Payment "force deleted" event.
     */
    public function forceDeleted(Payment $payment): void
    {
        //
    }
}

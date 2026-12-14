<?php

namespace App\Observers;

use App\Models\Payment;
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
        $registration = $payment->registration;
        $training = $payment->relationLoaded('training')
            ? $payment->training
            : ($registration?->training ?? $payment->training);

        if ($training !== null && ! $payment->relationLoaded('training')) {
            $payment->setRelation('training', $training);
        }

        if ($registration !== null && $registration->fee === null && $training !== null) {
            $registration->update(['fee' => (int) $training->fee]);
        }

        $recipient = $registration?->trainee ?? ($registration?->trainee_id ? User::find($registration->trainee_id) : null);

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

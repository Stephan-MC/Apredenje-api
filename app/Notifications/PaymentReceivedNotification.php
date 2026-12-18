<?php

namespace App\Notifications;

use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

#[DeleteWhenMissingModels]
class PaymentReceivedNotification extends Notification implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Payment $payment) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $payable = $this->payment->payable;
        $subjectLabel = $payable instanceof Enrollment
            ? ($payable->training?->title ?? 'Training')
            : 'Account Registration';
        $amount = $this->payment->amount;

        $mail = (new MailMessage)
            ->subject("Payment Receipt - {$subjectLabel}")
            ->line("We have received your payment for {$subjectLabel}.")
            ->line("Receipt ID: {$this->payment->id}");

        if ($amount !== null) {
            $mail->line("Amount: {$amount}");
        }

        return $mail->line('Thank you for your payment!');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $payable = $this->payment->payable;

        return [
            'payment_id' => $this->payment->id,
            'payable_type' => $this->payment->payable_type,
            'payable_id' => $this->payment->payable_id,
            'training_id' => $payable instanceof Enrollment ? $payable->training_id : null,
        ];
    }
}

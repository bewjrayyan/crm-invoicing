<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class StaffTwoFactorCodeNotification extends Notification
{
    use Queueable;

    public function __construct(private string $code) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your MediaCreative authentication code')
            ->greeting('Hello '.$notifiable->firstname.',')
            ->line('Use this code to complete your staff sign in:')
            ->line($this->code)
            ->line('The code expires in one hour. Never share it with anyone.');
    }
}

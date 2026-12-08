<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PasswordChangedNotification extends Notification
{
    use Queueable;

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your MediaCreative password was changed')
            ->greeting('Hello '.$notifiable->firstname.',')
            ->line('The password for your MediaCreative account was changed.')
            ->line('If you did not make this change, contact your administrator immediately.');
    }
}

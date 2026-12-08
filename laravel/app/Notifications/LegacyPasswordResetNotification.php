<?php

namespace App\Notifications;

use App\Application\Identity\LegacyIdentityGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class LegacyPasswordResetNotification extends Notification
{
    use Queueable;

    public function __construct(
        private LegacyIdentityGuard $guard,
        private int $identityId,
        private string $token,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $route = $this->guard === LegacyIdentityGuard::Staff ? 'staff.password.reset' : 'client.password.reset';
        $staff = $this->guard === LegacyIdentityGuard::Staff ? 1 : 0;

        return (new MailMessage)
            ->subject('Reset your MediaCreative password')
            ->greeting('Hello '.$notifiable->firstname.',')
            ->line('A password reset was requested for your MediaCreative account.')
            ->action('Reset password', route($route, [$staff, $this->identityId, $this->token]))
            ->line('This link expires in one hour. If you did not request it, no action is required.');
    }
}

<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountInvitation extends Notification
{
    public function __construct(public readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('account.setup', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
        $hours = (int) (config('auth.passwords.invitations.expire') / 60);

        return (new MailMessage)
            ->subject('Your '.config('app.name').' account')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('An administrator created a login for you. Choose your own password to activate it.')
            ->action('Set your password', $url)
            ->line("This link works once and expires in {$hours} hours.")
            ->line('If you were not expecting this, you can ignore this email.');
    }
}

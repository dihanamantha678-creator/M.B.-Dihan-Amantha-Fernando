<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Welcome email for a new staff account (FR-07).
 * It carries a one-time "set your password" link, so the admin never knows the password.
 */
class StaffAccountCreated extends Notification
{
    /** @param  string  $token  The one-time token from Password::createToken(). */
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // The same page and token check as "Forgot your password?".
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $minutes = config('auth.passwords.users.expire');
        $place = $notifiable->responseTeam?->name ?? $notifiable->department?->name;

        return (new MailMessage)
            ->subject('Your DMEAS staff account')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('An administrator has created a DMEAS account for you as '.$notifiable->role->label()
                .($place ? ' ('.$place.')' : '').'.')
            ->line('Choose your password to start using it.')
            ->action('Set your password', $url)
            ->line("This link works for {$minutes} minutes. If it has expired, open the DMEAS login page, "
                .'choose "Forgot your password?" and enter this email address.');
    }
}

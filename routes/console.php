<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Check the email settings in .env by sending one test email.
| Usage: php artisan dmeas:mail-test someone@example.com
*/
Artisan::command('dmeas:mail-test {email}', function (string $email) {
    Mail::raw(
        "This is a test email from DMEAS.\n\nIf you can read this, the email settings in .env are working.",
        fn ($message) => $message->to($email)->subject('DMEAS test email')
    );

    $this->info("Test email sent to {$email} using the '".config('mail.default')."' mailer.");
})->purpose('Send a test email to check the mail settings in .env');

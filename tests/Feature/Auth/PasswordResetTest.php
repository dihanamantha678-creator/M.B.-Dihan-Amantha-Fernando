<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;

/** C01 Password reset by email (FR-04). */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_forgot_password_page_loads(): void
    {
        $this->get('/forgot-password')->assertOk()->assertSee('Forgot your password?');
    }

    public function test_a_reset_link_is_emailed_to_an_existing_user(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_an_unknown_email_gets_the_same_message_and_no_email(): void
    {
        Notification::fake();

        $response = $this->post('/forgot-password', ['email' => 'nobody@example.com']);

        // Same reply as for a real account, so the form cannot reveal who is registered.
        $response->assertSessionHas('status', 'If an account exists for that email, we have sent a password reset link.');
        $response->assertSessionHasNoErrors();
        Notification::assertNothingSent();
    }

    public function test_the_reset_page_opens_from_the_emailed_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->get('/reset-password/'.$notification->token.'?email='.urlencode($user->email))
                ->assertOk()
                ->assertSee('Choose a new password');

            return true;
        });
    }

    public function test_the_password_can_be_reset_with_a_valid_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'brandnew789',
                'password_confirmation' => 'brandnew789',
            ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

            return true;
        });

        $this->assertTrue(Hash::check('brandnew789', $user->fresh()->password));
        $this->assertTrue(ActivityLog::where('action', 'auth.password_reset')->exists());
    }

    public function test_a_fake_token_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/reset-password', [
            'token' => 'made-up-token',
            'email' => $user->email,
            'password' => 'brandnew789',
            'password_confirmation' => 'brandnew789',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_a_mail_server_failure_shows_a_message_instead_of_an_error_page(): void
    {
        Password::shouldReceive('sendResetLink')->once()
            ->andThrow(new TransportException('Failed to authenticate on SMTP server'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nimal@gmail.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors(['email' => "We couldn't send the email just now. Please try again in a few minutes."]);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Part 11: the split-screen log-in pages. The picture side, the messages and their controls, the
 * emergency numbers, the show-password button and the form fields that explain their errors.
 */
class LoginPageDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_is_split_into_the_picture_and_the_form(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('<section class="auth-visual" aria-label="What DMEAS does">', false)
            ->assertSee('<img class="auth-photo" src="'.asset('images/login-wildfire.jpg').'" alt=""', false) // decoration only
            ->assertSee('<h1 class="auth-title">Welcome back</h1>', false)
            ->assertSee('<p class="auth-message-title">Report an emergency in seconds</p>', false);

        $this->assertFileExists(public_path('images/login-wildfire.jpg'));
    }

    public function test_the_picture_side_stays_still(): void
    {
        $html = $this->get('/login')->getContent();

        // One message, nothing that rotates or moves.
        $this->assertSame(1, substr_count($html, 'class="auth-message-title"'));
        $this->assertStringNotContainsString('data-slides', $html);
        $this->assertStringNotContainsString('auth-embers', $html);
        // The show-password button stays hidden until the script makes it work.
        $this->assertMatchesRegularExpression('/data-password-toggle="password"\s+aria-label="Show password" aria-pressed="false" hidden>/', $html);
    }

    public function test_the_emergency_numbers_are_one_tap_away_on_the_login_page(): void
    {
        $response = $this->get('/login')->assertSee('In an emergency, call now');

        foreach (config('dmeas.hotlines') as $hotline) {
            $response->assertSee('href="tel:'.$hotline['number'].'" class="hotline-chip"', false)
                ->assertSee($hotline['name']);
        }
    }

    public function test_the_form_says_when_it_is_sending(): void
    {
        $this->get('/login')
            ->assertSee('novalidate data-busy', false)
            ->assertSee('<span data-busy-text="Logging in...">Log in</span>', false);
    }

    public function test_a_field_with_a_mistake_points_to_its_message(): void
    {
        User::factory()->create(['email' => 'nimal@example.com']);

        $this->from('/login')->post('/login', ['email' => 'nimal@example.com', 'password' => 'wrong-password'])
            ->assertRedirect('/login');

        $html = $this->get('/login')->getContent();
        $this->assertMatchesRegularExpression('/id="email" name="email"\s+value="nimal@example.com"[^>]*aria-describedby="email-error"[^>]*aria-invalid="true"/s', $html);
        $this->assertStringContainsString('<div class="invalid-feedback d-block" id="email-error">', $html);
    }

    public function test_every_visitor_page_uses_the_split_layout_and_has_one_main_heading(): void
    {
        $token = Password::createToken(User::factory()->create(['email' => 'reset@example.com']));

        foreach (['/login', '/register', '/forgot-password', '/reset-password/'.$token.'?email=reset@example.com'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<div class="auth-split( is-long)?">/', $html, $url);
            $this->assertSame(1, substr_count($html, '<h1'), $url.' has one main heading');
        }
    }

    public function test_new_passwords_can_be_shown_on_register_and_reset(): void
    {
        $this->get('/register')
            ->assertSee('<div class="auth-split is-long">', false) // the picture stays in view beside the long form
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('data-password-toggle="password_confirmation"', false)
            ->assertSee('aria-describedby="password-hint"', false);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_are_redirected_to_google(): void
    {
        Socialite::fake('google');

        $response = $this->get(route('auth.google.redirect'));

        $response->assertRedirect('https://socialite.fake/google/authorize');
    }

    public function test_new_users_can_authenticate_with_google(): void
    {
        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-123',
            'name' => 'Google User',
            'email' => 'google@example.com',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'access-token',
            'refreshToken' => 'refresh-token',
        ]));

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::query()->where('google_id', 'google-123')->firstOrFail();

        $this->assertSame('Google User', $user->name);
        $this->assertSame('google@example.com', $user->email);
        $this->assertSame('access-token', $user->google_token);
        $this->assertSame('refresh-token', $user->google_refresh_token);
        $this->assertSame('https://example.com/avatar.jpg', $user->avatar);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_existing_users_are_linked_to_their_google_account(): void
    {
        $user = User::factory()->create(['email' => 'google@example.com']);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-123',
            'email' => 'google@example.com',
        ]));

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::query()->count());
        $this->assertSame('google-123', $user->refresh()->google_id);
    }

    public function test_returning_google_users_are_authenticated_without_duplicating_accounts(): void
    {
        $user = User::factory()->create([
            'google_id' => 'google-123',
            'email' => 'google@example.com',
        ]);

        Socialite::fake('google', SocialiteUser::fake([
            'id' => 'google-123',
            'email' => 'google@example.com',
            'token' => 'new-access-token',
        ]));

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::query()->count());
        $this->assertSame('new-access-token', $user->refresh()->google_token);
    }

    public function test_users_are_redirected_to_login_when_google_authentication_fails(): void
    {
        Socialite::fake('google', fn () => throw new InvalidStateException);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_users_are_redirected_to_login_when_google_returns_no_email(): void
    {
        Socialite::fake('google', SocialiteUser::fake(['email' => null]));

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }
}

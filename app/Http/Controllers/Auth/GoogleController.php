<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class GoogleController extends Controller
{
    /**
     * Redirect the user to Google's OAuth consent screen.
     */
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the callback from Google and authenticate the user.
     */
    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return to_route('login')->withErrors([
                'email' => __('Unable to sign in with Google. Please try again.'),
            ]);
        }

        $email = $googleUser->getEmail();

        if ($email === null) {
            return to_route('login')->withErrors([
                'email' => __('Google did not return an email address for this account.'),
            ]);
        }

        $user = User::query()->where('google_id', $googleUser->getId())->first()
            ?? User::query()->where('email', $email)->first();

        $user ??= new User([
            'name' => $googleUser->getName() ?? $googleUser->getNickname() ?? $email,
            'email' => $email,
            'password' => Str::password(32),
        ]);

        $user->forceFill([
            'google_id' => $googleUser->getId(),
            'google_token' => $googleUser instanceof SocialiteUser ? $googleUser->token : null,
            'google_refresh_token' => $googleUser instanceof SocialiteUser ? $googleUser->refreshToken : null,
            'avatar' => $googleUser->getAvatar(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        $user->save();

        Auth::login($user, remember: true);

        return to_route('dashboard');
    }
}

<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateUser;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\Auth\LoginResponse;
use App\Http\Responses\Auth\LogoutResponse;
use App\Http\Responses\Auth\PasswordConfirmedResponse;
use App\Http\Responses\Auth\RegisterResponse;
use App\Http\Responses\Auth\TwoFactorLoginResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // JSON + token responses instead of Fortify's redirect defaults.
        $this->app->singleton(Contracts\LoginResponse::class, LoginResponse::class);
        $this->app->singleton(Contracts\TwoFactorLoginResponse::class, TwoFactorLoginResponse::class);
        $this->app->singleton(Contracts\RegisterResponse::class, RegisterResponse::class);
        $this->app->singleton(Contracts\LogoutResponse::class, LogoutResponse::class);
        $this->app->singleton(Contracts\PasswordConfirmedResponse::class, PasswordConfirmedResponse::class);
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);
        Fortify::authenticateUsing(fn (Request $request) => app(AuthenticateUser::class)($request));

        RateLimiter::for('login', function (Request $request) {
            // Coarse IP-level throttle; the deterministic gate is the
            // per-user lockout in AuthenticateUser (skygo.auth.*).
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(15)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }
}

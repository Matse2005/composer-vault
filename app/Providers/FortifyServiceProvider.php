<?php

namespace App\Providers;

use App\Actions\Fortify\RedirectToSecondFactorChallenge;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Middleware\EnsureSecondFactor;
use App\Http\Middleware\RestrictAdminIps;
use App\Http\Requests\SecondFactorLoginRequest;
use App\Http\Responses\SsoAwareLogoutResponse;
use App\Models\User;
use App\Vault\Sso\SsoConfig;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TwoFactorLoginRequest::class, SecondFactorLoginRequest::class);

        $this->app->singleton(LogoutResponse::class, SsoAwareLogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configurePasswordConfirmation();
    }

    /**
     * Require a recent password confirmation for Livewire requests from pages that require one.
     */
    private function configurePasswordConfirmation(): void
    {
        Livewire::addPersistentMiddleware([
            RequirePassword::class,
            EnsureSecondFactor::class,
        ]);
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            // A remember me cookie would log in again without the second factor and outlive the session lifetime.
            $request->merge(['remember' => false]);

            $user = User::query()->where(Fortify::username(), $request->input(Fortify::username()))->first();

            if ($user === null || $user->isDeactivated() || ! Hash::check((string) $request->input('password'), $user->password) || ! app(SsoConfig::class)->allowsLocalLogin($user) || ($request->attributes->get(RestrictAdminIps::RESTRICTED_ATTRIBUTE) === true && ! $user->is_break_glass)) {
                return null;
            }

            return $user;
        });

        // An admin with an authenticator app, a passkey or both gets a second step after the password, and chooses
        // when both exist.
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectToSecondFactorChallenge::class);

        Passkeys::authorizeLoginUsing(fn (Request $request, PasskeyUser $user, Passkey $passkey): bool => $user instanceof User && ! $user->isDeactivated() && app(SsoConfig::class)->allowsLocalLogin($user));
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('pages::auth.login'));
        Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
        Fortify::twoFactorChallengeView(function (Request $request) {
            $user = User::query()->find($request->session()->get('login.id'));
            $hasCode = $user?->two_factor_confirmed_at !== null;
            $hasPasskey = (bool) $user?->hasPasskeysEnabled();
            $method = $request->query('method');

            if (! in_array($method, ['code', 'passkey'], true) || ($method === 'code' && ! $hasCode) || ($method === 'passkey' && ! $hasPasskey)) {
                $method = $hasCode ? 'code' : 'passkey';
            }

            return view('pages::auth.two-factor-challenge', [
                'method' => $method,
                'canUseCode' => $hasCode,
                'canUsePasskey' => $hasPasskey,
            ]);
        });
        Fortify::confirmPasswordView(fn () => view('pages::auth.confirm-password'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}

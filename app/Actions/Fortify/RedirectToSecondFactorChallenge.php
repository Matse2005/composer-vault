<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

/**
 * Sends a password login to the second factor challenge when the admin has a confirmed authenticator app, a passkey or
 * both. The challenge page lets an admin with both choose. An admin without a second factor continues, and the
 * second-factor middleware then sends them to the setup page.
 */
class RedirectToSecondFactorChallenge extends RedirectIfTwoFactorAuthenticatable
{
    /**
     * @param  Request  $request
     * @param  callable  $next
     */
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        if ($user instanceof User && ($user->two_factor_confirmed_at !== null || $user->hasPasskeysEnabled())) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        return $next($request);
    }
}

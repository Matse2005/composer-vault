<?php

namespace App\Http\Requests;

use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

/**
 * The challenge request of Fortify, for an admin who may have no authenticator app. An admin whose only second factor
 * is a passkey has no secret, so a posted code or recovery code is simply wrong instead of an error.
 */
class SecondFactorLoginRequest extends TwoFactorLoginRequest
{
    public function hasValidCode()
    {
        return $this->challengedUserHasAuthenticator() && parent::hasValidCode();
    }

    public function validRecoveryCode()
    {
        return $this->challengedUserHasAuthenticator() ? parent::validRecoveryCode() : null;
    }

    private function challengedUserHasAuthenticator(): bool
    {
        $user = $this->challengedUser();

        return $user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null;
    }
}

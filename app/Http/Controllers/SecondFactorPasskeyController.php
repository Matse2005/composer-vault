<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;

/**
 * Verifies a passkey as the second step after a correct password. The admin is the one the password step stored in the
 * session, and only a passkey of that admin is accepted, unlike the passwordless sign in with a discoverable passkey.
 */
class SecondFactorPasskeyController extends Controller
{
    public function options(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $options = $generate($this->challengedUser($request));

        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }

    public function verify(PasskeyVerificationRequest $request, VerifyPasskey $verifyPasskey, StatefulGuard $guard): JsonResponse
    {
        $user = $this->challengedUser($request);

        $verifyPasskey($request->credential(), $request->verificationOptions(), $user);

        $request->session()->forget(['login.id', 'login.remember']);

        $guard->login($user);

        $request->session()->regenerate();

        return response()->json(['redirect' => redirect()->intended(config('fortify.home'))->getTargetUrl()]);
    }

    /**
     * The admin of the password step, who must still be allowed to sign in and own a passkey.
     */
    private function challengedUser(Request $request): User
    {
        $user = User::query()->find($request->session()->get('login.id'));

        abort_unless($user instanceof User && ! $user->isDeactivated() && $user->hasPasskeysEnabled(), 403);

        return $user;
    }
}

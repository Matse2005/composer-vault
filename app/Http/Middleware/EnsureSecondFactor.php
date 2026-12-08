<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SsoController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a deactivated admin. Sends every authenticated admin without a second factor (a confirmed authenticator app or at least one passkey) to
 * a separate setup page that has no navigation. Only the routes needed for that setup and for logging out stay open.
 */
class EnsureSecondFactor
{
    public const MESSAGE = 'Set up two-factor authentication or a passkey to continue.';

    /**
     * Route names (with wildcards) that stay reachable without a second factor.
     *
     * @var array<int, string>
     */
    public const ALLOWED_ROUTES = [
        'second-factor.setup',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'logout',
        'two-factor.*',
        'passkey.*',
        'verification.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isDeactivated() && ! $request->routeIs('logout')) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $idpVouched = $request->hasSession() && $request->session()->get(SsoController::SECOND_FACTOR_KEY) === true;

        if (! $user instanceof User || $user->hasSecondFactor() || $idpVouched || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        return redirect()->route('second-factor.setup')->with('second_factor_required', self::MESSAGE);
    }
}

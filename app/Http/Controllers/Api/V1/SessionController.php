<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Vault\RevokeLocalToken;
use App\Exceptions\Vault\LocalAccessException;
use App\Http\ApiError;
use App\Http\Controllers\Controller;
use App\Models\AccessToken;
use App\Vault\RequestAttributes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    /**
     * Log out the machine that makes the call: revoke its own local session. A server token cannot be revoked here.
     */
    public function destroy(Request $request, RevokeLocalToken $revokeLocalToken): JsonResponse
    {
        /** @var AccessToken $token */
        $token = $request->attributes->get(RequestAttributes::ACCESS_TOKEN);
        $owner = $token->creator;

        if (! $token->isLocal() || $owner === null) {
            return ApiError::response(403, ApiError::FORBIDDEN);
        }

        try {
            $revokeLocalToken->handle($token, $owner);
        } catch (LocalAccessException) {
            return ApiError::response(403, ApiError::FORBIDDEN);
        }

        return response()->json(null, 204);
    }
}

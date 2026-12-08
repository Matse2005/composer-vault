<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Vault\ExchangeDeviceCode;
use App\Actions\Vault\StartDeviceAuthorization;
use App\Exceptions\Vault\DeviceLoginException;
use App\Http\ApiError;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The two calls of the device login that the Composer plugin makes without a token: start a login and collect the
 * session once a developer approved it. The error codes follow RFC 8628.
 */
class DeviceAuthorizationController extends Controller
{
    public function start(Request $request, StartDeviceAuthorization $startDeviceAuthorization): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'project' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{1,63}$/'],
            'client_name' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return ApiError::response(422, ApiError::INVALID_REQUEST);
        }

        $validated = $validator->validated();

        $clientName = trim((string) preg_replace('/[^\P{C}]+/u', '', (string) ($validated['client_name'] ?? '')));

        ['authorization' => $authorization, 'device_code' => $deviceCode] = $startDeviceAuthorization->handle(
            $validated['project'],
            $clientName === '' ? 'Unnamed machine' : $clientName,
            (string) $request->ip(),
        );

        $code = StartDeviceAuthorization::format($authorization->user_code);

        return $this->noStore(response()->json([
            'device_code' => $deviceCode,
            'user_code' => $code,
            'verification_uri' => route('device.verify'),
            'verification_uri_complete' => route('device.verify', ['code' => $code]),
            'expires_in' => (int) config('vault.device_login.ttl_seconds'),
            'interval' => (int) config('vault.device_login.interval_seconds'),
        ]));
    }

    public function token(Request $request, ExchangeDeviceCode $exchangeDeviceCode): JsonResponse
    {
        $validator = Validator::make($request->all(), ['device_code' => ['required', 'string', 'size:40']]);

        if ($validator->fails()) {
            return ApiError::response(422, ApiError::INVALID_REQUEST);
        }

        $validated = $validator->validated();

        try {
            $issued = $exchangeDeviceCode->handle($validated['device_code'], (string) $request->ip());
        } catch (DeviceLoginException $exception) {
            return ApiError::response(400, $exception->errorCode);
        }

        return $this->noStore(response()->json([
            'token' => $issued->plainToken,
            'token_type' => 'Bearer',
            'expires_at' => $issued->token->expires_at?->toIso8601String(),
            'project' => $issued->token->project->slug,
        ]));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->withHeaders(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}

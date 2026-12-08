<?php

namespace App\Actions\Vault;

use App\Enums\DeviceAuthorizationStatus;
use App\Exceptions\Vault\DeviceLoginException;
use App\Exceptions\Vault\LocalAccessException;
use App\Models\DeviceAuthorization;
use App\Vault\Tokens\IpAllowlist;
use App\Vault\Tokens\IssuedToken;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ExchangeDeviceCode
{
    public function __construct(private IssueLocalToken $issueLocalToken) {}

    /**
     * Let a machine collect its session with the device code. While nobody has approved, the answer is "pending". The
     * session is a local token that lives for the local maximum, counted from now. Everything that makes a session
     * fine is checked again here, because minutes can pass between the approval and the poll: a request from a
     * production address, a developer who lost the project or the right, and a project that switched local access off
     * all end the login.
     *
     * @throws DeviceLoginException
     */
    public function handle(string $deviceCode, string $ip): IssuedToken
    {
        $authorization = DeviceAuthorization::query()
            ->where('device_code_hash', DeviceAuthorization::hashDeviceCode($deviceCode))
            ->first();

        if ($authorization === null || $authorization->isExpired() || $authorization->status === DeviceAuthorizationStatus::Consumed) {
            throw DeviceLoginException::make(DeviceLoginException::EXPIRED);
        }

        if ($authorization->status === DeviceAuthorizationStatus::Denied) {
            throw DeviceLoginException::make(DeviceLoginException::DENIED);
        }

        if ($authorization->status === DeviceAuthorizationStatus::Pending) {
            $this->assertNotPolledTooFast($authorization);

            throw DeviceLoginException::make(DeviceLoginException::PENDING);
        }

        $project = $authorization->project;
        $user = $authorization->user;

        if ($project === null || $user === null || $user->isDeactivated() || IpAllowlist::contains($project->production_addresses ?? [], $ip)) {
            throw DeviceLoginException::make(DeviceLoginException::DENIED);
        }

        return DB::transaction(function () use ($authorization, $project, $user): IssuedToken {
            $claimed = DeviceAuthorization::query()
                ->whereKey($authorization->getKey())
                ->where('status', DeviceAuthorizationStatus::Approved->value)
                ->update(['status' => DeviceAuthorizationStatus::Consumed->value]);

            if ($claimed !== 1) {
                throw DeviceLoginException::make(DeviceLoginException::EXPIRED);
            }

            try {
                return $this->issueLocalToken->handle($project, $authorization->client_name, (int) config('vault.local_token_max_days'), $user);
            } catch (AuthorizationException|LocalAccessException) {
                throw DeviceLoginException::make(DeviceLoginException::DENIED);
            }
        });
    }

    /**
     * Ask for a slower pace when the machine polls faster than the interval, so the endpoint cannot be hammered.
     */
    private function assertNotPolledTooFast(DeviceAuthorization $authorization): void
    {
        $interval = (int) config('vault.device_login.interval_seconds');
        $tooFast = $authorization->last_polled_at !== null && $authorization->last_polled_at->diffInSeconds(now(), true) < $interval;

        $authorization->forceFill(['last_polled_at' => now()])->save();

        if ($tooFast) {
            throw DeviceLoginException::make(DeviceLoginException::SLOW_DOWN);
        }
    }
}

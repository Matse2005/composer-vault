<?php

namespace App\Actions\Vault;

use App\Enums\AuditAction;
use App\Enums\DeviceAuthorizationStatus;
use App\Exceptions\Vault\LocalAccessException;
use App\Models\DeviceAuthorization;
use App\Models\Project;
use App\Models\User;
use App\Vault\Audit\AuditLogger;
use App\Vault\Authorization\Ability;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DecideDeviceAuthorization
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Find the login that waits for a developer. An unknown, expired or already decided code gives null.
     */
    public function find(string $userCode): ?DeviceAuthorization
    {
        $authorization = DeviceAuthorization::query()
            ->where('user_code', DeviceAuthorization::normalizeUserCode($userCode))
            ->where('status', DeviceAuthorizationStatus::Pending->value)
            ->first();

        return $authorization === null || $authorization->isExpired() ? null : $authorization;
    }

    /**
     * Approve a login for the project it names. The developer must be allowed to make local sessions and to open the
     * project, and the project must allow local access. The machine collects its session on its next poll.
     *
     * @throws AuthorizationException When the developer may not do this for the project.
     * @throws LocalAccessException When the project does not allow local access.
     */
    public function approve(DeviceAuthorization $authorization, User $user): void
    {
        $project = Project::query()->where('slug', $authorization->project_slug)->first();

        if ($project === null || ! $user->hasAbility(Ability::TokensLocal) || ! $user->canAccessProject($project)) {
            throw new AuthorizationException;
        }

        if (! $project->local_access_enabled || ($project->production_addresses ?? []) === []) {
            throw LocalAccessException::unavailable();
        }

        DB::transaction(function () use ($authorization, $user, $project): void {
            $authorization->forceFill([
                'status' => DeviceAuthorizationStatus::Approved,
                'user_id' => $user->getKey(),
                'project_id' => $project->getKey(),
                'approved_at' => now(),
            ])->save();

            $this->auditLogger->record(AuditAction::DeviceLoginApproved, $project, [
                'client_name' => $authorization->client_name,
                'requested_ip' => $authorization->requested_ip,
                'project_id' => $project->getKey(),
            ], $user);
        });
    }

    public function deny(DeviceAuthorization $authorization, User $user): void
    {
        DB::transaction(function () use ($authorization, $user): void {
            $authorization->forceFill(['status' => DeviceAuthorizationStatus::Denied])->save();

            $this->auditLogger->record(AuditAction::DeviceLoginDenied, null, [
                'client_name' => $authorization->client_name,
                'requested_ip' => $authorization->requested_ip,
                'project_slug' => $authorization->project_slug,
            ], $user);
        });
    }
}

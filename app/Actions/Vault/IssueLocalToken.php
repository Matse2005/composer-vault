<?php

namespace App\Actions\Vault;

use App\Enums\AccessTokenKind;
use App\Enums\AuditAction;
use App\Exceptions\Vault\LocalAccessException;
use App\Exceptions\Vault\TokenIssuingFailedException;
use App\Models\AccessToken;
use App\Models\Project;
use App\Models\User;
use App\Vault\Audit\AuditLogger;
use App\Vault\Authorization\Ability;
use App\Vault\Settings\VaultSettings;
use App\Vault\Tokens\IssuedToken;
use App\Vault\Tokens\TokenIssuer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class IssueLocalToken
{
    public function __construct(
        private TokenIssuer $tokenIssuer,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Issue a personal token for the machine of a developer. The token belongs to the developer, can only be made for
     * a project they may open, and only when the project allows local access. It expires after the given number of
     * days, capped at the local maximum and at the token policy of the vault.
     *
     * @throws AuthorizationException When the developer may not make local tokens or may not open the project.
     * @throws LocalAccessException When the project does not allow local access.
     * @throws TokenIssuingFailedException
     */
    public function handle(Project $project, string $name, int $days, User $owner): IssuedToken
    {
        if (! $owner->hasAbility(Ability::TokensLocal) || ! $owner->canAccessProject($project)) {
            throw new AuthorizationException;
        }

        if (! $project->local_access_enabled || ($project->production_addresses ?? []) === []) {
            throw LocalAccessException::unavailable();
        }

        $days = max(1, min($days, (int) config('vault.local_token_max_days'), app(VaultSettings::class)->tokenMaxLifetimeDays() ?? PHP_INT_MAX));

        return DB::transaction(function () use ($project, $name, $days, $owner): IssuedToken {
            $token = (new AccessToken)->forceFill([
                'project_id' => $project->getKey(),
                'name' => $name,
                'kind' => AccessTokenKind::Local,
                'allowed_ips' => null,
                'expires_at' => now()->addDays($days),
                'created_by' => $owner->getKey(),
            ]);

            $issued = $this->tokenIssuer->issue($token);

            $this->auditLogger->record(AuditAction::TokenIssued, $token, [
                'name' => $token->name,
                'kind' => AccessTokenKind::Local,
                'token_prefix' => $token->token_prefix,
                'project_id' => $project->getKey(),
                'expires_at' => $token->expires_at,
            ], $owner);

            return $issued;
        });
    }
}

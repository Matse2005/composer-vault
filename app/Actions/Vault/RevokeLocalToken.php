<?php

namespace App\Actions\Vault;

use App\Enums\AuditAction;
use App\Exceptions\Vault\LocalAccessException;
use App\Models\AccessToken;
use App\Models\User;
use App\Vault\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class RevokeLocalToken
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Revoke a local token. Only the owner of a local token may do it here. Admins who manage server tokens revoke a
     * local token through the project page instead, with the normal revoke action.
     *
     * @throws LocalAccessException When the token is not a local token of this user.
     */
    public function handle(AccessToken $token, User $owner): void
    {
        if (! $token->isLocal() || $token->created_by !== $owner->getKey()) {
            throw LocalAccessException::notYours();
        }

        if ($token->isRevoked()) {
            return;
        }

        DB::transaction(function () use ($token, $owner): void {
            $token->forceFill(['revoked_at' => now()])->save();

            $this->auditLogger->record(AuditAction::TokenRevoked, $token, ['token_prefix' => $token->token_prefix], $owner);
        });
    }
}

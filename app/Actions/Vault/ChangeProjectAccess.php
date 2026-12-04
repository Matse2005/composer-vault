<?php

namespace App\Actions\Vault;

use App\Enums\AuditAction;
use App\Models\Project;
use App\Models\User;
use App\Vault\Audit\AuditLogger;
use App\Vault\Authorization\Ability;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Gives a user access to a project, or takes it away. Owners and Admins see every project, so an assignment only
 * matters for other roles. Every change is audited with the ID of the user, never their name or email address.
 */
class ChangeProjectAccess
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function grant(Project $project, User $user): void
    {
        $this->authorize();

        DB::transaction(function () use ($project, $user): void {
            $changed = $project->users()->syncWithoutDetaching([$user->getKey()]);

            if ($changed['attached'] !== []) {
                $this->auditLogger->record(AuditAction::ProjectAccessGranted, $project, ['user_id' => $user->getKey()]);
            }
        });
    }

    public function revoke(Project $project, User $user): void
    {
        $this->authorize();

        DB::transaction(function () use ($project, $user): void {
            if ($project->users()->detach($user->getKey()) > 0) {
                $this->auditLogger->record(AuditAction::ProjectAccessRevoked, $project, ['user_id' => $user->getKey()]);
            }
        });
    }

    private function authorize(): void
    {
        abort_unless(Gate::any([Ability::AdminsManage, Ability::ProjectsManage]), 403);
    }
}

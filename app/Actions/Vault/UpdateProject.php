<?php

namespace App\Actions\Vault;

use App\Enums\AuditAction;
use App\Models\Project;
use App\Vault\Audit\AuditLogger;
use App\Vault\Authorization\Ability;
use App\Vault\Tokens\IpAllowlist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class UpdateProject
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Update a project and audit the attributes that changed, with their old and new value.
     *
     * Local access for developers needs production addresses: a project that allows local tokens has to say which
     * addresses are production, because those are the addresses a local token is refused from.
     *
     * @param  array{name?: string, slug?: string, notes?: string|null, local_access_enabled?: bool, production_addresses?: array<int, string>|null}  $attributes
     *
     * @throws InvalidArgumentException When an address is not an IP address or CIDR range, or local access is on without any.
     */
    public function handle(Project $project, array $attributes): Project
    {
        Gate::authorize(Ability::ProjectsManage);

        if (array_key_exists('production_addresses', $attributes)) {
            $attributes['production_addresses'] = IpAllowlist::normalizeList($attributes['production_addresses']);
        }

        return DB::transaction(function () use ($project, $attributes): Project {
            $project->fill($attributes);

            if ($project->local_access_enabled && ($project->production_addresses ?? []) === []) {
                throw new InvalidArgumentException('Local access needs at least one production address.');
            }

            $changes = [];

            foreach (array_keys($project->getDirty()) as $attribute) {
                $changes[$attribute] = ['old' => $project->getOriginal($attribute), 'new' => $project->getAttribute($attribute)];
            }

            $project->save();

            $this->auditLogger->record(AuditAction::ProjectUpdated, $project, $changes);

            return $project;
        });
    }
}

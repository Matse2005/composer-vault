<?php

namespace App\Vault\Authorization;

use App\Models\AccessToken;
use App\Models\Credential;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Limits queries about projects, and about what belongs to a project, to the projects the user may open. Owners and
 * Admins see everything, so their queries are not changed.
 */
final class ProjectVisibility
{
    /**
     * Limit a query on a table with a project column (credentials, tokens, access log) to the visible projects.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function limit(Builder $query, User $user, string $column = 'project_id'): Builder
    {
        if ($user->seesAllProjects()) {
            return $query;
        }

        return $query->whereIn($column, Project::query()->visibleTo($user)->select('projects.id'));
    }

    /**
     * Limit audit entries to those about a visible project, or a credential or token of one.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function limitAuditEntries(Builder $query, User $user): Builder
    {
        if ($user->seesAllProjects()) {
            return $query;
        }

        $projects = Project::query()->visibleTo($user)->select('projects.id');

        return $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('subject_type', Project::class)->whereIn('subject_id', $projects))
            ->orWhere(fn (Builder $query) => $query->where('subject_type', Credential::class)->whereIn('subject_id', Credential::query()->whereIn('project_id', $projects)->select('id')))
            ->orWhere(fn (Builder $query) => $query->where('subject_type', AccessToken::class)->whereIn('subject_id', AccessToken::query()->whereIn('project_id', $projects)->select('id'))));
    }
}

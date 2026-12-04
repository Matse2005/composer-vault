<?php

namespace App\Models;

use App\Enums\AdminRole;
use App\Vault\Authorization\RolePermissions;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property AdminRole $role
 * @property string|null $custom_role_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $deactivated_at
 * @property Carbon|null $last_login_at
 * @property string|null $sso_issuer
 * @property string|null $sso_subject
 * @property bool $is_break_glass
 * @property Carbon|null $pseudonymised_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'role' => AdminRole::class,
            'is_break_glass' => 'boolean',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Limit a query to admins who can still log in.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function customRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'custom_role_id');
    }

    /**
     * The projects an admin gave this user access to.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withTimestamps();
    }

    /**
     * Determine whether the user sees every project: Owners and Admins do, everyone else needs an assignment.
     */
    public function seesAllProjects(): bool
    {
        return ! $this->isDeactivated() && in_array($this->role, [AdminRole::Owner, AdminRole::Admin], true);
    }

    /**
     * Determine whether the user may open the project.
     */
    public function canAccessProject(Project $project): bool
    {
        if ($this->isDeactivated()) {
            return false;
        }

        return $this->seesAllProjects() || $this->projects()->whereKey($project->getKey())->exists();
    }

    /**
     * Limit a query to active admins with a role.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function withRole(Builder $query, AdminRole $role): void
    {
        $query->where('role', $role->value);
    }

    /**
     * Determine whether the admin holds a capability through their role. A deactivated admin holds none.
     */
    public function hasAbility(string $ability): bool
    {
        return ! $this->isDeactivated() && app(RolePermissions::class)->allows($this, $ability);
    }

    /**
     * Determine whether the admin was deactivated and may no longer log in.
     */
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * Determine whether the user has a usable second factor: a confirmed authenticator app or at least one passkey.
     * An authenticator that was set up but not confirmed does not count.
     */
    public function hasSecondFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null || $this->hasPasskeysEnabled();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}

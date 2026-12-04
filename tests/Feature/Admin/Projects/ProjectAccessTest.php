<?php

use App\Enums\AdminRole;
use App\Enums\AuditAction;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\AuditEntry;
use App\Models\Credential;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Vault\Audit\AuditLogger;
use App\Vault\Authorization\Ability;
use App\Vault\Authorization\ProjectVisibility;
use App\Vault\Navigation\RecentProjects;
use App\Vault\Search\GlobalSearch;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->withTwoFactor()->create();
    $this->member = User::factory()->withTwoFactor()->auditor()->create();
    $this->mine = Project::factory()->create(['name' => 'Mine']);
    $this->other = Project::factory()->create(['name' => 'Other']);
    $this->mine->users()->attach($this->member);
});

it('lets owners and admins see every project and everyone else only the assigned ones', function () {
    $admin = User::factory()->admin()->create();

    expect(Project::query()->visibleTo($this->owner)->count())->toBe(2)
        ->and(Project::query()->visibleTo($admin)->count())->toBe(2)
        ->and(Project::query()->visibleTo($this->member)->pluck('name')->all())->toBe(['Mine'])
        ->and($this->member->canAccessProject($this->mine))->toBeTrue()
        ->and($this->member->canAccessProject($this->other))->toBeFalse();
});

it('gives a deactivated user no project', function () {
    $this->member->forceFill(['deactivated_at' => now()])->save();

    expect($this->member->canAccessProject($this->mine))->toBeFalse()
        ->and(Project::query()->visibleTo($this->member)->count())->toBe(1);
});

it('lists only the projects of the user on the projects page', function () {
    $this->actingAs($this->member);

    Livewire::test('pages::projects.index')->assertSee('Mine')->assertDontSee('Other');
});

it('answers 404 for a project the user cannot open', function () {
    $this->actingAs($this->member);

    $this->get(route('projects.show', $this->mine))->assertOk();
    $this->get(route('projects.show', $this->other))->assertNotFound();

    $credential = Credential::factory()->for($this->other)->create();
    $token = AccessToken::factory()->for($this->other)->create();

    Livewire::test('pages::credentials.create', ['project' => $this->other])->assertNotFound();
    Livewire::test('pages::credentials.edit', ['project' => $this->other, 'credential' => $credential])->assertNotFound();
    Livewire::test('pages::tokens.show', ['project' => $this->other, 'accessToken' => $token])->assertNotFound();
});

it('counts only the visible projects on the dashboard', function () {
    Credential::factory()->for($this->mine)->create();
    Credential::factory()->for($this->other)->count(2)->create();

    $this->actingAs($this->member);

    Livewire::test('pages::dashboard')
        ->assertSet('projectCount', 1)
        ->assertSet('credentialCount', 1);
});

it('hides the log rows of other projects', function () {
    AccessLog::factory()->for($this->mine)->create(['ip' => '198.51.100.1']);
    AccessLog::factory()->for($this->other)->create(['ip' => '198.51.100.2']);

    $this->actingAs($this->member);

    $ips = ProjectVisibility::limit(AccessLog::query(), $this->member)->pluck('ip')->all();

    expect($ips)->toBe(['198.51.100.1']);

    Livewire::test('pages::logs.access')->assertSee('198.51.100.1')->assertDontSee('198.51.100.2');
});

it('hides the audit entries of other projects', function () {
    $this->actingAs($this->owner);
    app(AuditLogger::class)->record(AuditAction::ProjectUpdated, $this->mine, ['name' => 'a']);
    app(AuditLogger::class)->record(AuditAction::ProjectUpdated, $this->other, ['name' => 'b']);

    $ids = ProjectVisibility::limitAuditEntries(AuditEntry::query(), $this->member)->pluck('subject_id')->all();

    expect($ids)->toBe([$this->mine->id]);
});

it('leaves other projects out of the sidebar list and the search', function () {
    $this->actingAs($this->member);

    DB::table('user_recent_projects')->insert([
        ['user_id' => $this->member->id, 'project_id' => $this->mine->id, 'visited_at' => now()],
        ['user_id' => $this->member->id, 'project_id' => $this->other->id, 'visited_at' => now()],
    ]);

    expect(app(RecentProjects::class)->forUser($this->member)->pluck('name')->all())->toBe(['Mine'])
        ->and(collect(app(GlobalSearch::class)->search($this->member, 'Oth'))->pluck('project.name')->all())->toBe([]);
});

it('gives and takes away access from the project page and audits both', function () {
    $this->actingAs($this->owner);
    $newcomer = User::factory()->auditor()->create();

    Livewire::test('pages::projects.show', ['project' => $this->other])
        ->set('accessUserId', (string) $newcomer->id)
        ->call('grantAccess')
        ->assertHasNoErrors()
        ->assertSee($newcomer->email)
        ->call('revokeAccess', $newcomer->id)
        ->assertDontSee($newcomer->email);

    expect($this->other->users()->count())->toBe(0)
        ->and(AuditEntry::query()->where('event', 'project_access_granted')->count())->toBe(1)
        ->and(AuditEntry::query()->where('event', 'project_access_revoked')->count())->toBe(1)
        ->and(json_encode(AuditEntry::query()->where('event', 'project_access_granted')->first()->properties))->not->toContain($newcomer->email);
});

it('gives and takes away access from the user page', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::admins.show', ['user' => $this->member])
        ->set('accessProjectId', $this->other->id)
        ->call('grantAccess')
        ->assertHasNoErrors()
        ->call('revokeAccess', $this->mine->id);

    expect($this->member->projects()->pluck('projects.id')->all())->toBe([$this->other->id]);
});

it('refuses to change access without the right', function () {
    $this->actingAs($this->member);

    Livewire::test('pages::projects.show', ['project' => $this->mine])
        ->set('accessUserId', (string) $this->member->id)
        ->call('grantAccess')
        ->assertForbidden();

    expect($this->mine->users()->count())->toBe(1);
});

it('refuses a credential action once the access to the project is revoked', function () {
    $role = Role::factory()->withPermissions([Ability::CredentialsManage])->create();
    $user = User::factory()->withTwoFactor()->create(['role' => AdminRole::Custom, 'custom_role_id' => $role->id]);
    $this->mine->users()->attach($user);
    $credential = Credential::factory()->for($this->mine)->create();

    $this->actingAs($user);
    $component = Livewire::test('pages::credentials.edit', ['project' => $this->mine, 'credential' => $credential])->assertOk();

    $this->mine->users()->detach($user);

    $component->call('confirmDelete')->assertForbidden();
});

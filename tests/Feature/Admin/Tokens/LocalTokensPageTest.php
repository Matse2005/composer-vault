<?php

use App\Enums\AccessTokenKind;
use App\Enums\AdminRole;
use App\Enums\CredentialType;
use App\Models\AccessToken;
use App\Models\AuditEntry;
use App\Models\Credential;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Vault\Authorization\Ability;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->project = Project::factory()->create([
        'name' => 'Webshop',
        'slug' => 'webshop',
        'local_access_enabled' => true,
        'production_addresses' => ['198.51.100.0/24'],
    ]);

    $role = Role::factory()->withPermissions([Ability::ProjectsView, Ability::TokensLocal])->create();
    $this->developer = User::factory()->withTwoFactor()->create(['role' => AdminRole::Custom, 'custom_role_id' => $role->id]);
    $this->developer->projects()->attach($this->project);
});

function localTokensPage(): Testable
{
    return Livewire::actingAs(test()->developer)->test('pages::tokens.local');
}

it('lets a developer make a local token for a project that allows local access', function () {
    $component = localTokensPage()
        ->set('projectId', $this->project->id)
        ->set('name', 'laptop')
        ->set('days', 14)
        ->call('save')
        ->assertHasNoErrors();

    $token = AccessToken::query()->sole();

    expect($component->get('plainToken'))->toStartWith('cv_')
        ->and($token->kind)->toBe(AccessTokenKind::Local)
        ->and($token->created_by)->toBe($this->developer->id)
        ->and($token->project_id)->toBe($this->project->id)
        ->and($token->allowed_ips)->toBeNull()
        ->and($token->expires_at->isSameDay(now()->addDays(14)))->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'token_issued')->sole()->causer_id)->toBe($this->developer->id);

    $component->assertSee('composer vault:login --project webshop');
});

it('offers lifetimes up to the local maximum only', function () {
    config(['vault.local_token_max_days' => 30]);

    localTokensPage()
        ->set('projectId', $this->project->id)
        ->set('name', 'laptop')
        ->set('days', 365)
        ->call('save')
        ->assertHasErrors(['days']);

    expect(AccessToken::query()->count())->toBe(0);
});

it('does not offer a project that does not allow local access', function () {
    $this->project->update(['local_access_enabled' => false]);

    localTokensPage()
        ->set('projectId', $this->project->id)
        ->set('name', 'laptop')
        ->call('save')
        ->assertHasErrors(['projectId']);

    expect(AccessToken::query()->count())->toBe(0);
});

it('does not offer a project the developer cannot open', function () {
    $other = Project::factory()->create(['local_access_enabled' => true, 'production_addresses' => ['198.51.100.0/24']]);

    localTokensPage()
        ->set('projectId', $other->id)
        ->set('name', 'laptop')
        ->call('save')
        ->assertHasErrors(['projectId']);

    expect(AccessToken::query()->count())->toBe(0);
});

it('lists only the local tokens of the developer', function () {
    AccessToken::factory()->for($this->project)->local($this->developer)->create(['name' => 'my-laptop']);
    AccessToken::factory()->for($this->project)->local()->create(['name' => 'someone-elses']);
    AccessToken::factory()->for($this->project)->create(['name' => 'prod-server']);

    localTokensPage()
        ->assertSee('my-laptop')
        ->assertDontSee('someone-elses')
        ->assertDontSee('prod-server');
});

it('lets the developer revoke their own local token', function () {
    $token = AccessToken::factory()->for($this->project)->local($this->developer)->create();

    localTokensPage()->call('revoke', $token->id);

    expect($token->fresh()->isRevoked())->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'token_revoked')->exists())->toBeTrue();
});

it('does not let a developer revoke the token of someone else', function () {
    $token = AccessToken::factory()->for($this->project)->local()->create();

    localTokensPage()->call('revoke', $token->id);

    expect($token->fresh()->isRevoked())->toBeFalse();
});

it('keeps the page from admins without the permission', function () {
    $auditor = User::factory()->withTwoFactor()->auditor()->create();

    $this->actingAs($auditor)->get(route('tokens.local'))->assertForbidden();
    $this->actingAs($this->developer)->get(route('tokens.local'))->assertOk();
});

it('shows the local token and its owner to admins on the project page', function () {
    AccessToken::factory()->for($this->project)->local($this->developer)->create(['name' => 'my-laptop']);

    $admin = User::factory()->withTwoFactor()->create();

    Livewire::actingAs($admin)->test('pages::projects.show', ['project' => $this->project])
        ->assertSee('my-laptop')
        ->assertSee('Local, '.$this->developer->name);
});

it('saves local access and the production addresses of a project', function () {
    $project = Project::factory()->create(['name' => 'Shop', 'slug' => 'shop']);

    Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::projects.show', ['project' => $project])
        ->set('localAccessEnabled', true)
        ->set('productionAddresses', "203.0.113.7\n10.0.0.0/8")
        ->call('saveDetails')
        ->assertHasNoErrors();

    expect($project->fresh()->local_access_enabled)->toBeTrue()
        ->and($project->fresh()->production_addresses)->toBe(['203.0.113.7', '10.0.0.0/8']);
});

it('refuses to switch local access on without production addresses', function () {
    $project = Project::factory()->create();

    Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::projects.show', ['project' => $project])
        ->set('localAccessEnabled', true)
        ->set('productionAddresses', '')
        ->call('saveDetails')
        ->assertHasErrors(['productionAddresses']);

    expect($project->fresh()->local_access_enabled)->toBeFalse();
});

it('refuses a production address that is not an IP address or CIDR range', function () {
    $project = Project::factory()->create();

    Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::projects.show', ['project' => $project])
        ->set('productionAddresses', 'not-an-address')
        ->call('saveDetails')
        ->assertHasErrors(['productionAddresses']);
});

it('marks a credential as available on developer machines', function () {
    $project = Project::factory()->create();

    Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::credentials.create', ['project' => $project])
        ->set('name', 'Flux')
        ->set('type', 'http-basic')
        ->set('host', 'composer.fluxui.dev')
        ->set('username', 'dev@example.com')
        ->set('secret', 'flux-key')
        ->set('availableLocally', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(Credential::query()->sole()->available_locally)->toBeTrue();
});

it('keeps a credential off developer machines by default', function () {
    $project = Project::factory()->create();

    Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::credentials.create', ['project' => $project])
        ->set('name', 'Deploy')
        ->set('type', CredentialType::Bearer->value)
        ->set('host', 'deploy.example.com')
        ->set('secret', 'deploy-secret')
        ->call('save')
        ->assertHasNoErrors();

    expect(Credential::query()->sole()->available_locally)->toBeFalse();
});

it('shows the plugin commands in the connect modal of the project page, without the old COMPOSER_AUTH line', function () {
    $project = Project::factory()->create(['slug' => 'storefront']);

    Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::projects.show', ['project' => $project])
        ->assertSee('composer global require matsevh/composer-vault-plugin')
        ->assertSee('composer vault:login --project storefront --url '.rtrim(url('/'), '/'))
        ->assertDontSee('COMPOSER_AUTH')
        ->assertDontSee('Authorization: Bearer');
});

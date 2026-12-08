<?php

use App\Enums\AccessResult;
use App\Enums\AdminRole;
use App\Enums\CredentialType;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\Credential;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Vault\Authorization\Ability;
use Illuminate\Testing\TestResponse;

const LOCAL_TEST_PRODUCTION_ADDRESS = '198.51.100.20';

const LOCAL_TEST_DEVELOPER_ADDRESS = '203.0.113.50';

function localTokenRequest(string $plainToken, string $ip): TestResponse
{
    return test()->flushHeaders()
        ->withHeaders(['Authorization' => 'Bearer '.$plainToken])
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->getJson('/api/v1/projects/shop/composer-auth');
}

function localProject(array $attributes = []): Project
{
    return Project::factory()->create([
        'slug' => 'shop',
        'local_access_enabled' => true,
        'production_addresses' => ['198.51.100.0/24'],
        ...$attributes,
    ]);
}

function developerOf(Project $project, array $permissions = [Ability::ProjectsView, Ability::TokensLocal]): User
{
    $role = Role::factory()->withPermissions($permissions)->create();
    $developer = User::factory()->withTwoFactor()->create(['role' => AdminRole::Custom, 'custom_role_id' => $role->id]);
    $developer->projects()->attach($project);

    return $developer;
}

/**
 * @return array{AccessToken, string}
 */
function localTokenOf(User $developer, Project $project, array $attributes = []): array
{
    return tokenWithPlain(AccessToken::factory()->for($project)->local($developer)->state($attributes));
}

it('gives a local token the credentials marked as available locally and nothing else', function () {
    $project = localProject();
    Credential::factory()->for($project)->ofType(CredentialType::HttpBasic)->forHost('composer.fluxui.dev')->withSecret('flux-key')->create(['username' => 'dev@example.com', 'available_locally' => true]);
    Credential::factory()->for($project)->ofType(CredentialType::Bearer)->forHost('deploy.example.com')->withSecret('deploy-secret')->create(['available_locally' => false]);
    [, $plain] = localTokenOf(developerOf($project), $project);

    $response = localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS);

    $response->assertOk();
    expect($response->json())->toBe(['http-basic' => ['composer.fluxui.dev' => ['username' => 'dev@example.com', 'password' => 'flux-key']]])
        ->and($response->getContent())->not->toContain('deploy-secret');
});

it('refuses a local token from a production address and logs the reason', function () {
    $project = localProject();
    Credential::factory()->for($project)->forHost('composer.fluxui.dev')->withSecret('flux-key')->create(['available_locally' => true]);
    [$token, $plain] = localTokenOf(developerOf($project), $project);

    $response = localTokenRequest($plain, LOCAL_TEST_PRODUCTION_ADDRESS);

    assertApiError($response, 403, 'forbidden');
    expect($response->getContent())->not->toContain('flux-key')
        ->and(AccessLog::query()->where('access_token_id', $token->id)->latest('id')->first()->result)->toBe(AccessResult::ProductionDenied)
        ->and($token->fresh()->last_used_at)->toBeNull();
});

it('refuses a local token on a project that does not allow local access', function () {
    $project = localProject(['local_access_enabled' => false]);
    [, $plain] = localTokenOf(developerOf($project), $project);

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 403, 'forbidden');
});

it('refuses a local token when the project lists no production addresses', function () {
    $project = localProject(['production_addresses' => null]);
    [, $plain] = localTokenOf(developerOf($project), $project);

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 403, 'forbidden');
});

it('stops a local token after the maximum lifetime, whatever its expiry date', function () {
    $project = localProject();
    config(['vault.local_token_max_days' => 30]);
    [, $plain] = localTokenOf(developerOf($project), $project, ['expires_at' => null, 'created_at' => now()->subDays(31)]);

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 401, 'unauthenticated');
});

it('still accepts a local token inside the maximum lifetime', function () {
    $project = localProject();
    [, $plain] = localTokenOf(developerOf($project), $project, ['expires_at' => null, 'created_at' => now()->subDays(29)]);

    localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS)->assertOk();
});

it('refuses a local token when its owner is deactivated', function () {
    $project = localProject();
    $developer = developerOf($project);
    [, $plain] = localTokenOf($developer, $project);
    $developer->forceFill(['deactivated_at' => now()])->save();

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 403, 'forbidden');
});

it('refuses a local token when its owner lost access to the project', function () {
    $project = localProject();
    $developer = developerOf($project);
    [, $plain] = localTokenOf($developer, $project);
    $developer->projects()->detach($project);

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 403, 'forbidden');
});

it('refuses a local token when its owner no longer holds the permission', function () {
    $project = localProject();
    $developer = developerOf($project, [Ability::ProjectsView]);
    [, $plain] = localTokenOf($developer, $project);

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 403, 'forbidden');
});

it('refuses a local token without an owner', function () {
    $project = localProject();
    [, $plain] = tokenWithPlain(AccessToken::factory()->for($project)->local()->state(['created_by' => null]));

    assertApiError(localTokenRequest($plain, LOCAL_TEST_DEVELOPER_ADDRESS), 403, 'forbidden');
});

it('does not change how a server token works from a production address', function () {
    $project = localProject();
    Credential::factory()->for($project)->forHost('repo.magento.com')->withSecret('server-secret')->create(['available_locally' => false]);
    [, $plain] = tokenWithPlain(AccessToken::factory()->for($project));

    $response = localTokenRequest($plain, LOCAL_TEST_PRODUCTION_ADDRESS);

    $response->assertOk();
    expect($response->getContent())->toContain('server-secret');
});

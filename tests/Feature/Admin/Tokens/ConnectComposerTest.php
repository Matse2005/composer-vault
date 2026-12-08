<?php

use App\Models\AccessToken;
use App\Models\Project;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function tokenPage(AccessToken $token): Testable
{
    return Livewire::actingAs(User::factory()->withTwoFactor()->create())
        ->test('pages::tokens.show', ['project' => $token->project, 'accessToken' => $token]);
}

it('shows the commands that connect Composer to the project', function () {
    $token = AccessToken::factory()->for(Project::factory()->create(['slug' => 'webshop']))->create();

    tokenPage($token)
        ->assertSee('composer global config allow-plugins.matsevh/composer-vault-plugin true')
        ->assertSee('composer global require matsevh/composer-vault-plugin')
        ->assertSee('composer vault:login --project webshop --url '.rtrim(url('/'), '/'))
        ->assertDontSee('COMPOSER_AUTH');
});

it('takes the package name from the configuration', function () {
    config(['vault.plugin_package' => 'acme/vault-plugin']);

    tokenPage(AccessToken::factory()->for(Project::factory()->create())->create())
        ->assertSee('composer global require acme/vault-plugin');
});

it('hides the commands for a revoked token', function () {
    tokenPage(AccessToken::factory()->for(Project::factory()->create())->revoked()->create())
        ->assertDontSee('composer vault:login');
});

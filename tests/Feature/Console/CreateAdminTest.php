<?php

use App\Enums\AdminRole;
use App\Enums\AuditAction;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates a verified admin with the chosen role and an audit entry', function () {
    $this->artisan('vault:create-admin', ['--role' => 'admin'])
        ->expectsQuestion('Name', 'New Admin')
        ->expectsQuestion('Email address', 'New@Example.test')
        ->expectsQuestion('Password', 'a-Long-Passw0rd!')
        ->expectsQuestion('Confirm password', 'a-Long-Passw0rd!')
        ->assertSuccessful();

    $user = User::query()->sole();

    expect($user->email)->toBe('new@example.test')
        ->and($user->role)->toBe(AdminRole::Admin)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('a-Long-Passw0rd!', $user->password))->toBeTrue()
        ->and(AuditEntry::query()->where('event', AuditAction::AdminProvisioned->value)->exists())->toBeTrue();
});

it('creates an owner by default', function () {
    $this->artisan('vault:create-admin', ['--name' => 'Owner', '--email' => 'owner@example.test'])
        ->expectsQuestion('Password', 'a-Long-Passw0rd!')
        ->expectsQuestion('Confirm password', 'a-Long-Passw0rd!')
        ->assertSuccessful();

    expect(User::query()->sole()->role)->toBe(AdminRole::Owner);
});

it('refuses an email address that is already used', function () {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->artisan('vault:create-admin', ['--name' => 'Other', '--email' => 'Taken@example.test'])
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('refuses an unknown role and the custom role', function (string $role) {
    $this->artisan('vault:create-admin', ['--role' => $role])->assertFailed();

    expect(User::query()->exists())->toBeFalse();
})->with(['unknown' => 'superuser', 'custom' => 'custom']);

it('refuses to run without a terminal', function () {
    $this->artisan('vault:create-admin', ['--no-interaction' => true])->assertFailed();

    expect(User::query()->exists())->toBeFalse();
});

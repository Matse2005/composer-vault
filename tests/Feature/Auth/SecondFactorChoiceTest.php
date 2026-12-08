<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use ParagonIE\ConstantTime\Base64UrlSafe;

function addChoicePasskey(User $user): void
{
    DB::table('passkeys')->insert([
        'user_id' => $user->id,
        'name' => 'Laptop',
        'credential_id' => Base64UrlSafe::encodeUnpadded(random_bytes(16)),
        'credential' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function startChallenge(User $user): void
{
    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
}

it('offers the authenticator code first and a passkey as another way when the admin has both', function () {
    $user = User::factory()->withTwoFactor()->create();
    addChoicePasskey($user);
    startChallenge($user);

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertSee('Authentication code')
        ->assertSee('data-test="use-passkey"', false)
        ->assertDontSee('data-test="passkey-challenge"', false);

    $this->get(route('two-factor.login', ['method' => 'passkey']))
        ->assertOk()
        ->assertSee('data-test="passkey-challenge"', false)
        ->assertSee('data-test="use-code"', false);
});

it('shows only the code form when the admin has no passkey and ignores a passkey method', function () {
    $user = User::factory()->withTwoFactor()->create();
    startChallenge($user);

    $this->get(route('two-factor.login', ['method' => 'passkey']))
        ->assertOk()
        ->assertSee('Authentication code')
        ->assertDontSee('data-test="use-passkey"', false)
        ->assertDontSee('data-test="passkey-challenge"', false);
});

it('shows only the passkey step when the admin has no authenticator app', function () {
    $user = User::factory()->create();
    addChoicePasskey($user);
    startChallenge($user);

    $this->get(route('two-factor.login', ['method' => 'code']))
        ->assertOk()
        ->assertSee('data-test="passkey-challenge"', false)
        ->assertDontSee('data-test="use-code"', false)
        ->assertDontSee('Authentication code');
});

it('still lets an admin with only an authenticator app straight to the code form', function () {
    $user = User::factory()->withTwoFactor()->create();
    startChallenge($user);

    $this->get(route('two-factor.login'))->assertOk()->assertSee('Authentication code');
});

it('gives passkey options only for the passkeys of the admin who entered the password', function () {
    $user = User::factory()->create();
    addChoicePasskey($user);
    addChoicePasskey(User::factory()->create());
    startChallenge($user);

    $options = $this->getJson(route('two-factor.passkey.options'))->assertOk()->json('options');

    expect($options['allowCredentials'])->toHaveCount(1);
});

it('refuses the passkey step without a password step, for an admin without a passkey and for a deactivated admin', function () {
    $this->getJson(route('two-factor.passkey.options'))->assertForbidden();

    $withoutPasskey = User::factory()->withTwoFactor()->create();
    startChallenge($withoutPasskey);
    $this->getJson(route('two-factor.passkey.options'))->assertForbidden();

    $deactivated = User::factory()->create();
    addChoicePasskey($deactivated);
    startChallenge($deactivated);
    $deactivated->forceFill(['deactivated_at' => now()])->save();
    $this->getJson(route('two-factor.passkey.options'))->assertForbidden();
});

it('does not sign in with a credential that fails verification', function () {
    $user = User::factory()->create();
    addChoicePasskey($user);
    startChallenge($user);
    $this->getJson(route('two-factor.passkey.options'))->assertOk();

    $this->postJson(route('two-factor.passkey.verify'), [
        'credential' => ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => ['a' => 'b']],
    ])->assertStatus(422);

    $this->assertGuest();
});

it('answers a posted code from an admin without an authenticator app as wrong, not as an error', function () {
    $user = User::factory()->create();
    addChoicePasskey($user);
    startChallenge($user);

    $this->post(route('two-factor.login.store'), ['code' => '123456'])->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
});

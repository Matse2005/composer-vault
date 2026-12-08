<?php

use App\Enums\AdminRole;
use App\Enums\DeviceAuthorizationStatus;
use App\Models\AccessToken;
use App\Models\AuditEntry;
use App\Models\Credential;
use App\Models\DeviceAuthorization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Vault\Authorization\Ability;
use App\Vault\Tokens\TokenIssuer;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

const DEVICE_TEST_CODE = 'dddddddddddddddddddddddddddddddddddddddd';

const DEVICE_TEST_PRODUCTION_IP = '198.51.100.20';

const DEVICE_TEST_DEVELOPER_IP = '203.0.113.50';

beforeEach(function () {
    RateLimiter::clear('device-code-lookup:1');
    config(['vault.device_login.interval_seconds' => 0]);

    $this->project = Project::factory()->create([
        'name' => 'Shop',
        'slug' => 'shop',
        'local_access_enabled' => true,
        'production_addresses' => ['198.51.100.0/24'],
    ]);

    $role = Role::factory()->withPermissions([Ability::ProjectsView, Ability::TokensLocal])->create();
    $this->developer = User::factory()->withTwoFactor()->create(['role' => AdminRole::Custom, 'custom_role_id' => $role->id]);
    $this->developer->projects()->attach($this->project);
});

function startDeviceLogin(array $payload = ['project' => 'shop', 'client_name' => 'laptop']): TestResponse
{
    return test()->postJson('/api/v1/device/authorize', $payload);
}

function pollDeviceLogin(string $deviceCode = DEVICE_TEST_CODE, string $ip = DEVICE_TEST_DEVELOPER_IP): TestResponse
{
    return test()->flushHeaders()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/device/token', ['device_code' => $deviceCode]);
}

function approvedDeviceLogin(): DeviceAuthorization
{
    return DeviceAuthorization::factory()->withDeviceCode(DEVICE_TEST_CODE)->approvedBy(test()->developer, test()->project)->create();
}

it('starts a login with a device code, a short code and the address to approve it at', function () {
    $response = startDeviceLogin()->assertOk();

    $authorization = DeviceAuthorization::query()->sole();

    expect($response->json('device_code'))->toHaveLength(40)
        ->and($response->json('user_code'))->toMatch('/^[BCDFGHJKLMNPQRSTVWXZ]{4}-[BCDFGHJKLMNPQRSTVWXZ]{4}$/')
        ->and($response->json('verification_uri'))->toBe(route('device.verify'))
        ->and($response->json('verification_uri_complete'))->toBe(route('device.verify', ['code' => $response->json('user_code')]))
        ->and($response->json('expires_in'))->toBe(600)
        ->and($authorization->status)->toBe(DeviceAuthorizationStatus::Pending)
        ->and($authorization->device_code_hash)->toBe(DeviceAuthorization::hashDeviceCode($response->json('device_code')))
        ->and($authorization->client_name)->toBe('laptop')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('stores the hash of the device code and never the code', function () {
    $deviceCode = startDeviceLogin()->json('device_code');

    expect(json_encode(DeviceAuthorization::query()->sole()->getAttributes()))->not->toContain($deviceCode);
});

it('answers the same for a project that does not exist', function () {
    startDeviceLogin(['project' => 'no-such-project'])->assertOk()->assertJsonStructure(['device_code', 'user_code']);
});

it('refuses a start without a valid project slug', function () {
    startDeviceLogin(['project' => 'Not A Slug'])->assertStatus(422);
    startDeviceLogin([])->assertStatus(422);
});

it('names a machine without a name and strips control characters from a name', function () {
    startDeviceLogin(['project' => 'shop'])->assertOk();
    startDeviceLogin(['project' => 'shop', 'client_name' => "evil\x1b[31m name\n"])->assertOk();

    expect(DeviceAuthorization::query()->pluck('client_name')->all())->toContain('Unnamed machine', 'evil[31m name');
});

it('says pending until a developer approves, and asks to slow down when polled too fast', function () {
    config(['vault.device_login.interval_seconds' => 5]);
    DeviceAuthorization::factory()->withDeviceCode(DEVICE_TEST_CODE)->create();

    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'authorization_pending']);
    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'slow_down']);

    $this->travel(6)->seconds();

    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'authorization_pending']);
});

it('gives an approved machine a local session that lasts the local maximum', function () {
    config(['vault.local_token_max_days' => 30]);
    approvedDeviceLogin();

    $response = pollDeviceLogin()->assertOk();
    $token = AccessToken::query()->sole();

    expect($response->json('token'))->toStartWith('cv_')
        ->and($response->json('token_type'))->toBe('Bearer')
        ->and($response->json('project'))->toBe('shop')
        ->and($response->json('expires_at'))->toBe($token->expires_at->toIso8601String())
        ->and($token->isLocal())->toBeTrue()
        ->and($token->created_by)->toBe($this->developer->id)
        ->and($token->name)->toBe('laptop')
        ->and($token->expires_at->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(DeviceAuthorization::query()->sole()->status)->toBe(DeviceAuthorizationStatus::Consumed)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('lets the session fetch only the credentials marked for developer machines', function () {
    Credential::factory()->for($this->project)->forHost('composer.fluxui.dev')->create(['available_locally' => true]);
    Credential::factory()->for($this->project)->forHost('repo.magento.com')->create(['available_locally' => false]);
    approvedDeviceLogin();

    $plain = pollDeviceLogin()->json('token');

    $this->flushHeaders()
        ->withHeaders(['Authorization' => 'Bearer '.$plain])
        ->withServerVariables(['REMOTE_ADDR' => DEVICE_TEST_DEVELOPER_IP])
        ->getJson('/api/v1/projects/shop/composer-auth')
        ->assertOk()
        ->assertJsonMissing(['repo.magento.com']);
});

it('works once: a second poll with the same device code gets nothing', function () {
    approvedDeviceLogin();

    pollDeviceLogin()->assertOk();
    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'expired_token']);

    expect(AccessToken::query()->count())->toBe(1);
});

it('treats an unknown or expired device code as expired', function () {
    pollDeviceLogin(str_repeat('u', 40))->assertStatus(400)->assertExactJson(['error' => 'expired_token']);

    DeviceAuthorization::factory()->withDeviceCode(DEVICE_TEST_CODE)->expired()->create();
    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'expired_token']);
});

it('tells a machine that a developer refused', function () {
    DeviceAuthorization::factory()->withDeviceCode(DEVICE_TEST_CODE)->create(['status' => DeviceAuthorizationStatus::Denied]);

    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'access_denied']);
});

it('refuses to issue a session to a request from a production address', function () {
    approvedDeviceLogin();

    pollDeviceLogin(ip: DEVICE_TEST_PRODUCTION_IP)->assertStatus(400)->assertExactJson(['error' => 'access_denied']);

    expect(AccessToken::query()->count())->toBe(0)
        ->and(DeviceAuthorization::query()->sole()->status)->toBe(DeviceAuthorizationStatus::Approved);
});

it('checks the developer again when the machine collects the session', function (Closure $change) {
    approvedDeviceLogin();
    $change($this);

    pollDeviceLogin()->assertStatus(400)->assertExactJson(['error' => 'access_denied']);

    expect(AccessToken::query()->count())->toBe(0);
})->with([
    'deactivated' => fn ($test) => $test->developer->forceFill(['deactivated_at' => now()])->save(),
    'lost the project' => fn ($test) => $test->developer->projects()->detach(),
    'local access switched off' => fn ($test) => $test->project->update(['local_access_enabled' => false]),
]);

it('has an access token logout itself and stops it working', function () {
    approvedDeviceLogin();
    $plain = pollDeviceLogin()->json('token');

    $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$plain])
        ->withServerVariables(['REMOTE_ADDR' => DEVICE_TEST_DEVELOPER_IP])
        ->deleteJson('/api/v1/session')
        ->assertNoContent();

    expect(AccessToken::query()->sole()->isRevoked())->toBeTrue();

    $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$plain])
        ->withServerVariables(['REMOTE_ADDR' => DEVICE_TEST_DEVELOPER_IP])
        ->getJson('/api/v1/projects/shop/composer-auth')
        ->assertUnauthorized();
});

it('does not let a server token log itself out', function () {
    $issued = app(TokenIssuer::class)->issue((new AccessToken)->forceFill(['project_id' => $this->project->id, 'name' => 'prod', 'allowed_ips' => null]));

    $this->flushHeaders()->withHeaders(['Authorization' => 'Bearer '.$issued->plainToken])
        ->deleteJson('/api/v1/session')
        ->assertForbidden();
});

it('shows a login to approve for the code in the link and approves it', function () {
    $authorization = DeviceAuthorization::factory()->create(['user_code' => 'BCDFGHJK', 'project_slug' => 'shop', 'client_name' => 'work-laptop']);

    Livewire::actingAs($this->developer)->withQueryParams(['code' => 'bcdf-ghjk'])->test('pages::device')
        ->assertSee('work-laptop')
        ->assertSee('203.0.113.10')
        ->call('approve')
        ->assertHasNoErrors()
        ->assertSee('The machine is logged in');

    $authorization->refresh();

    expect($authorization->status)->toBe(DeviceAuthorizationStatus::Approved)
        ->and($authorization->user_id)->toBe($this->developer->id)
        ->and($authorization->project_id)->toBe($this->project->id)
        ->and(AuditEntry::query()->where('event', 'device_login_approved')->sole()->causer_id)->toBe($this->developer->id);
});

it('lets a developer refuse a login', function () {
    $authorization = DeviceAuthorization::factory()->create(['user_code' => 'BCDFGHJK']);

    Livewire::actingAs($this->developer)->test('pages::device')
        ->set('code', 'BCDFGHJK')->call('lookup')
        ->call('deny')
        ->assertSee('Login refused');

    expect($authorization->fresh()->status)->toBe(DeviceAuthorizationStatus::Denied)
        ->and(AuditEntry::query()->where('event', 'device_login_denied')->exists())->toBeTrue();
});

it('does not find a code that is wrong, expired or already decided', function (array $state, string $typed) {
    DeviceAuthorization::factory()->create(['user_code' => 'BCDFGHJK', ...$state]);

    Livewire::actingAs($this->developer)->test('pages::device')
        ->set('code', $typed)->call('lookup')
        ->assertHasErrors(['code']);
})->with([
    'wrong code' => [[], 'ZZZZ-ZZZZ'],
    'expired' => [['expires_at' => now()->subMinute()], 'BCDF-GHJK'],
    'already decided' => [['status' => DeviceAuthorizationStatus::Approved], 'BCDF-GHJK'],
]);

it('refuses to approve a login for a project the developer cannot open or that has no local access', function (Closure $change) {
    $authorization = DeviceAuthorization::factory()->create(['user_code' => 'BCDFGHJK', 'project_slug' => 'shop']);
    $change($this);

    Livewire::actingAs($this->developer)->test('pages::device')
        ->set('code', 'BCDFGHJK')->call('lookup')
        ->call('approve')
        ->assertHasErrors(['code']);

    expect($authorization->fresh()->status)->toBe(DeviceAuthorizationStatus::Pending);
})->with([
    'no access to the project' => fn ($test) => $test->developer->projects()->detach(),
    'local access switched off' => fn ($test) => $test->project->update(['local_access_enabled' => false]),
    'project does not exist' => fn ($test) => $test->project->update(['slug' => 'renamed']),
]);

it('keeps the approval page from admins without the permission', function () {
    $auditor = User::factory()->withTwoFactor()->auditor()->create();

    $this->actingAs($auditor)->get(route('device.verify'))->assertForbidden();
    $this->actingAs($this->developer)->get(route('device.verify'))->assertOk();
});

it('limits how often a developer can try codes', function () {
    $component = Livewire::actingAs($this->developer)->test('pages::device');

    foreach (range(1, 10) as $i) {
        $component->set('code', 'ZZZZZZZZ')->call('lookup');
    }

    DeviceAuthorization::factory()->create(['user_code' => 'BCDFGHJK']);

    $component->set('code', 'BCDFGHJK')->call('lookup')->assertHasErrors(['code']);

    expect($component->get('authorizationId'))->toBeNull();
});

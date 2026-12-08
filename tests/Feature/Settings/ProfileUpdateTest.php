<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->withTwoFactor()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_the_name_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertEquals('Test User', $user->refresh()->name);
    }

    public function test_the_email_address_cannot_be_changed_from_the_profile(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.profile');

        try {
            $component->set('email', 'someone-else@example.com');
            $this->fail('The email address must be locked.');
        } catch (CannotUpdateLockedPropertyException) {
            // expected
        }

        $component->call('updateProfileInformation');

        $user->refresh();

        $this->assertEquals($originalEmail, $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_the_email_field_is_shown_but_disabled(): void
    {
        $this->actingAs($user = User::factory()->create());

        Livewire::test('pages::settings.profile')
            ->assertSeeHtml('id="profile-email"')
            ->assertSee($user->email)
            ->assertSee('managed by your company');
    }

    public function test_a_user_can_log_in_with_a_differently_cased_email(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com']);

        $this->post(route('login.store'), [
            'email' => 'Test@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }
}

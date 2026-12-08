<?php

use App\Concerns\ProfileValidationRules;
/* @chisel-email-verification */
use Illuminate\Contracts\Auth\MustVerifyEmail;
/* @end-chisel-email-verification */
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    /**
     * The email address belongs to the company account and cannot be changed here.
     */
    #[Locked]
    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate(['name' => $this->nameRules()]);

        $user->update($validated);

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /* @chisel-email-verification */
    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    /* @end-chisel-email-verification */
}; ?>

<x-vault.settings-layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
    <form wire:submit="updateProfileInformation" class="flex flex-col border-b border-border py-4">
        <x-vault.settings-row :label="__('Name')" for="profile-name">
            <flux:input id="profile-name" wire:model="name" type="text" required autofocus autocomplete="name" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Email')" for="profile-email">
            <flux:input id="profile-email" :value="$email" type="email" readonly disabled />
            <flux:text class="text-xs">{{ __('Your email address is managed by your company and cannot be changed here.') }}</flux:text>

            {{-- @chisel-email-verification --}}
            @if ($this->hasUnverifiedEmail)
                <div>
                    <flux:text>
                        {{ __('Your email address is unverified.') }}

                        <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                            {{ __('Click here to re-send the verification email.') }}
                        </flux:link>
                    </flux:text>

                    @if (session('status') === 'verification-link-sent')
                        <flux:text class="mt-2 font-medium !text-success">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </flux:text>
                    @endif
                </div>
            @endif
            {{-- @end-chisel-email-verification --}}
        </x-vault.settings-row>

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit" data-test="update-profile-button">{{ __('Save') }}</flux:button>
        </x-vault.settings-actions>
    </form>

    <x-vault.settings-group class="border-b-0">
        <x-vault.settings-row :label="__('Your personal data')" :description="__('Download what this vault holds about you: your profile, second factor names, sessions and the audit entries you caused.')">
            <flux:button :href="route('personal-data.export', auth()->user())" icon="arrow-down-tray" data-test="export-personal-data">{{ __('Download my data') }}</flux:button>
        </x-vault.settings-row>
    </x-vault.settings-group>
</x-vault.settings-layout>

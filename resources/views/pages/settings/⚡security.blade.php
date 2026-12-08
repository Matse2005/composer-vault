<?php

use App\Concerns\PasswordValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
/* @chisel-passkeys */
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
/* @end-chisel-passkeys */
/* @chisel-2fa */
use Livewire\Attributes\On;
/* @end-chisel-2fa */

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /* @chisel-2fa */
    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;
    /* @end-chisel-2fa */

    /* @chisel-passkeys */
    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';
    /* @end-chisel-passkeys */

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        /* @chisel-2fa */
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
        /* @end-chisel-2fa */

        /* @chisel-passkeys */
        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
        /* @end-chisel-passkeys */
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated.'));
    }

    /* @chisel-passkeys */
    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }
    /* @end-chisel-passkeys */

    /* @chisel-2fa */
    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }
    /* @end-chisel-2fa */
}; ?>

<section class="w-full">
<x-vault.settings-layout :heading="__('Security')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
    <form method="POST" wire:submit="updatePassword" class="flex flex-col border-b border-border py-4">
        <h3 class="px-6 pb-1 pt-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle sm:px-10">{{ __('Update password') }}</h3>

        <x-vault.settings-row :label="__('Current password')" for="security-current-password">
            <flux:input id="security-current-password" wire:model="current_password" type="password" required autocomplete="current-password" viewable />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('New password')" for="security-new-password">
            <flux:input id="security-new-password" wire:model="password" type="password" required autocomplete="new-password" passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}" viewable />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Confirm password')" for="security-confirm-password">
            <flux:input id="security-confirm-password" wire:model="password_confirmation" type="password" required autocomplete="new-password" passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}" viewable />
        </x-vault.settings-row>

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit" data-test="update-password-button">{{ __('Save') }}</flux:button>
        </x-vault.settings-actions>
    </form>

    {{-- @chisel-2fa --}}
    @if ($canManageTwoFactor)
        <x-vault.settings-group wire:cloak>
            <h3 class="px-6 pb-1 pt-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle sm:px-10">{{ __('Two-factor authentication') }}</h3>

            @if ($twoFactorEnabled)
                <x-vault.settings-row :label="__('Status')" :description="__('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.')">
                    <span class="inline-flex items-center border border-border bg-surface-hover px-2 py-0.5 text-xs font-semibold">{{ __('Enabled') }}</span>
                    <flux:button variant="danger" wire:click="disable">{{ __('Disable 2FA') }}</flux:button>
                </x-vault.settings-row>

                <x-vault.settings-row :label="__('Recovery codes')">
                    <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                </x-vault.settings-row>
            @else
                <x-vault.settings-row :label="__('Status')" :description="__('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.')">
                    <span class="inline-flex items-center border border-danger/40 px-2 py-0.5 text-xs font-semibold text-danger">{{ __('Disabled') }}</span>
                    <flux:modal.trigger name="two-factor-setup-modal">
                        <flux:button variant="primary" wire:click="$dispatch('start-two-factor-setup')">{{ __('Enable 2FA') }}</flux:button>
                    </flux:modal.trigger>

                    <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                </x-vault.settings-row>
            @endif
        </x-vault.settings-group>
    @endif
    {{-- @end-chisel-2fa --}}

    {{-- @chisel-passkeys --}}
    @if ($canManagePasskeys)
        <x-vault.settings-group class="border-b-0" wire:cloak>
            <h3 class="px-6 pb-1 pt-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle sm:px-10">{{ __('Passkeys') }}</h3>

            <x-vault.settings-row :label="__('Your passkeys')" :description="__('Manage your passkeys for passwordless sign-in')">
                <div class="w-full divide-y divide-border border border-border">
                    @forelse ($passkeys as $passkey)
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex items-center gap-2.5">
                                    <p class="truncate font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                    @if ($passkey['authenticator'])
                                        <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                    @endif
                                </div>
                                <p class="text-xs text-ink-subtle">
                                    {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                    @if ($passkey['last_used_at_diff'])
                                        <span class="mx-1 opacity-50">/</span>
                                        {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                    @endif
                                </p>
                            </div>

                            <flux:button
                                variant="ghost"
                                size="sm"
                                icon="trash"
                                icon:variant="outline"
                                :aria-label="__('Remove passkey')"
                                wire:click="confirmDelete({{ $passkey['id'] }})"
                                class="text-red-500 hover:bg-red-50 hover:text-red-600"
                            />
                        </div>
                    @empty
                        <div class="px-4 py-3">
                            <p class="font-medium">{{ __('No passkeys yet') }}</p>
                            <flux:text class="mt-1">{{ __('Add a passkey to sign in without a password') }}</flux:text>
                        </div>
                    @endforelse
                </div>
            </x-vault.settings-row>

            <x-vault.settings-row :label="__('Add a passkey')">
                <x-passkey-registration />
            </x-vault.settings-row>
        </x-vault.settings-group>
    @endif
    {{-- @end-chisel-passkeys --}}
</x-vault.settings-layout>

{{-- @chisel-passkeys --}}
<flux:modal
    name="delete-passkey-modal"
    class="max-w-md md:min-w-md"
    @close="closeDeleteModal"
    wire:model="showDeleteModal"
>
    <div class="space-y-6">
        <div class="space-y-2">
            <flux:heading size="lg">{{ __('Remove passkey') }}</flux:heading>
            <flux:text>
                {{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}
            </flux:text>
        </div>

        <div class="flex gap-3 justify-end">
            <flux:button
                variant="outline"
                wire:click="closeDeleteModal"
            >
                {{ __('Cancel') }}
            </flux:button>
            <flux:button
                variant="danger"
                wire:click="deletePasskey"
            >
                {{ __('Remove passkey') }}
            </flux:button>
        </div>
    </div>
</flux:modal>
{{-- @end-chisel-passkeys --}}
</section>

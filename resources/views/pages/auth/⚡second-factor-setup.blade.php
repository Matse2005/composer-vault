<?php

use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth'), Title('Secure your account')] class extends Component {
    #[Locked]
    public bool $canManageTwoFactor = false;

    #[Locked]
    public bool $canManagePasskeys = false;

    #[Locked]
    public bool $requiresConfirmation = false;

    /**
     * Mount the component. A user who already has a second factor has nothing to do here.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        if (auth()->user()->hasSecondFactor()) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        // The user has just signed in with a password and has no second factor yet. Fortify's enable and passkey
        // routes ask for a confirmed password, so mark it as confirmed here instead of asking twice.
        session(['auth.password_confirmed_at' => time()]);

        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();
        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
    }

    /**
     * Called by the passkey registration after each attempt, and when the authenticator app is confirmed.
     */
    #[On('two-factor-enabled')]
    public function loadPasskeys(): void
    {
        if (auth()->user()->fresh()->hasSecondFactor()) {
            $this->redirectRoute('dashboard', navigate: true);
        }
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('Secure your account')" :description="__('Before you can use the vault you must set up a second step for signing in. Choose a passkey or an authenticator app.')" />

    @if ($canManagePasskeys)
        <div class="flex flex-col gap-3 border-t border-border pt-5" data-test="setup-passkey">
            <div>
                <h2 class="text-heading font-semibold">{{ __('Passkey') }}</h2>
                <p class="text-small text-ink-muted">{{ __('Use your fingerprint, face, screen lock or a security key. This is the quickest option.') }}</p>
            </div>

            <x-passkey-registration />
        </div>
    @endif

    @if ($canManageTwoFactor)
        <div class="flex flex-col gap-3 border-t border-border pt-5" data-test="setup-two-factor">
            <div>
                <h2 class="text-heading font-semibold">{{ __('Authenticator app') }}</h2>
                <p class="text-small text-ink-muted">{{ __('Scan a QR code with an app such as Google Authenticator or 1Password.') }}</p>
            </div>

            <div>
                <flux:modal.trigger name="two-factor-setup-modal">
                    <flux:button variant="primary" wire:click="$dispatch('start-two-factor-setup')">{{ __('Set up authenticator app') }}</flux:button>
                </flux:modal.trigger>
            </div>

            <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
        </div>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="border-t border-border pt-5">
        @csrf
        <flux:button type="submit" variant="ghost" size="sm" data-test="setup-logout">{{ __('Log out') }}</flux:button>
    </form>
</div>

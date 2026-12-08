<?php

use App\Actions\Vault\DecideDeviceAuthorization;
use App\Exceptions\Vault\LocalAccessException;
use App\Models\DeviceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Log in a machine')] class extends Component {
    #[Url]
    public string $code = '';

    #[Locked]
    public ?string $authorizationId = null;

    /** approved, denied or null while the developer still has to decide. */
    #[Locked]
    public ?string $outcome = null;

    public function mount(DecideDeviceAuthorization $decide): void
    {
        if ($this->code !== '') {
            $this->lookup($decide);
        }
    }

    /**
     * The login that the typed code belongs to. Only the code of a login that still waits is found.
     */
    #[Computed]
    public function authorization(): ?DeviceAuthorization
    {
        return $this->authorizationId === null ? null : DeviceAuthorization::query()->find($this->authorizationId);
    }

    public function lookup(DecideDeviceAuthorization $decide): void
    {
        $this->resetErrorBag();
        $this->outcome = null;
        $this->authorizationId = null;

        $key = 'device-code-lookup:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('code', __('Too many attempts. Wait a minute and try again.'));

            return;
        }

        RateLimiter::hit($key, 60);

        $authorization = $decide->find($this->code);

        if ($authorization === null) {
            $this->addError('code', __('This code is not valid or has expired. Run the login command again.'));

            return;
        }

        $this->authorizationId = $authorization->id;
    }

    public function approve(DecideDeviceAuthorization $decide): void
    {
        $authorization = $this->authorization;

        if ($authorization === null || $authorization->isExpired()) {
            $this->addError('code', __('This code is not valid or has expired. Run the login command again.'));

            return;
        }

        try {
            $decide->approve($authorization, auth()->user());
        } catch (AuthorizationException) {
            $this->addError('code', __('You cannot log in a machine for this project.'));

            return;
        } catch (LocalAccessException $exception) {
            $this->addError('code', $exception->getMessage());

            return;
        }

        $this->outcome = 'approved';
    }

    public function deny(DecideDeviceAuthorization $decide): void
    {
        $authorization = $this->authorization;

        if ($authorization !== null) {
            $decide->deny($authorization, auth()->user());
        }

        $this->outcome = 'denied';
    }
}; ?>

<section class="mx-auto w-full max-w-xl">
    <x-vault.page-header :title="__('Log in a machine')" :description="__('Approve a login that you started with composer vault:login.')" />

    <x-vault.band class="space-y-5 px-6 py-6 sm:px-10" data-test="device-verify">
        @if ($outcome === 'approved')
            <flux:heading size="lg" data-test="device-approved">{{ __('The machine is logged in') }}</flux:heading>
            <flux:text>{{ __('Go back to the terminal. It continues by itself within a few seconds.') }}</flux:text>
            <flux:button variant="ghost" :href="route('tokens.local')" wire:navigate>{{ __('See your sessions') }}</flux:button>
        @elseif ($outcome === 'denied')
            <flux:heading size="lg" data-test="device-denied">{{ __('Login refused') }}</flux:heading>
            <flux:text>{{ __('The machine does not get a session.') }}</flux:text>
        @elseif ($this->authorization)
            <flux:heading size="lg">{{ __('Log in :machine?', ['machine' => $this->authorization->client_name]) }}</flux:heading>

            <dl class="space-y-2 text-small">
                <div class="flex justify-between gap-4"><dt class="text-ink-subtle">{{ __('Project') }}</dt><dd class="font-mono">{{ $this->authorization->project_slug }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-subtle">{{ __('Code') }}</dt><dd class="font-mono">{{ \App\Actions\Vault\StartDeviceAuthorization::format($this->authorization->user_code) }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-subtle">{{ __('Asked from') }}</dt><dd class="font-mono">{{ $this->authorization->requested_ip }}</dd></div>
            </dl>

            <flux:text class="text-small">{{ __('Only approve this if you started the login yourself just now and the code matches the one in your terminal. The session lasts :days days.', ['days' => config('vault.local_token_max_days')]) }}</flux:text>

            <flux:error name="code" />

            <div class="flex gap-2">
                <flux:button variant="primary" wire:click="approve" data-test="device-approve">{{ __('Approve') }}</flux:button>
                <flux:button variant="ghost" wire:click="deny" data-test="device-deny">{{ __('Refuse') }}</flux:button>
            </div>
        @else
            <form wire:submit="lookup" class="space-y-4" data-test="device-code-form">
                <flux:field>
                    <flux:label>{{ __('Code from your terminal') }}</flux:label>
                    <flux:input wire:model="code" type="text" class="font-mono" placeholder="ABCD-EFGH" autocomplete="off" required />
                    <flux:error name="code" />
                </flux:field>

                <flux:button type="submit" variant="primary">{{ __('Continue') }}</flux:button>
            </form>
        @endif
    </x-vault.band>
</section>

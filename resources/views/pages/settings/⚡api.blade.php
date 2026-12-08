<?php

use App\Vault\Settings\VaultSettings;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('API')] class extends Component {
    public string $rateLimit = '';

    public string $failedAttempts = '';

    public function mount(VaultSettings $settings): void
    {
        $this->rateLimit = (string) $settings->apiRateLimitPerMinute();
        $this->failedAttempts = (string) $settings->apiFailedAttemptsPerMinute();
    }

    public function isLocked(string $key): bool
    {
        return app(VaultSettings::class)->isFromEnvironment($key);
    }

    public function save(VaultSettings $settings): void
    {
        $this->resetErrorBag();
        $values = [];

        if (! $settings->isFromEnvironment('api.rate_limit_per_minute')) {
            $values['api.rate_limit_per_minute'] = $this->rateLimit;
        }

        if (! $settings->isFromEnvironment('api.failed_attempts_per_minute')) {
            $values['api.failed_attempts_per_minute'] = $this->failedAttempts;
        }

        try {
            $settings->update($values, auth()->user());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key === 'api.rate_limit_per_minute' ? 'rateLimit' : 'failedAttempts', $messages[0]);
            }

            return;
        }

        Flux::toast(__('API limits saved.'));
    }
}; ?>

<x-vault.settings-layout :heading="__('API')" :subheading="__('Limits for the endpoint that servers and pipelines use to fetch credentials.')">
    <form wire:submit="save" class="flex flex-col border-b border-border py-4">
        <x-vault.settings-row :label="__('Requests per minute and token')" for="api-rate-limit" :description="__('A token that makes more requests gets a 429 until the minute is over.')">
            <flux:input id="api-rate-limit" wire:model="rateLimit" type="number" min="1" :disabled="$this->isLocked('api.rate_limit_per_minute')" />
            <x-setting-source setting="api.rate_limit_per_minute" />
            <flux:error name="rateLimit" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Failed attempts per minute and address')" for="api-failed-attempts" :description="__('An address with more failed attempts (401 or 403) is blocked for the rest of the minute.')">
            <flux:input id="api-failed-attempts" wire:model="failedAttempts" type="number" min="1" :disabled="$this->isLocked('api.failed_attempts_per_minute')" />
            <x-setting-source setting="api.failed_attempts_per_minute" />
            <flux:error name="failedAttempts" />
        </x-vault.settings-row>

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            <span wire:dirty class="text-small text-ink-muted">{{ __('Unsaved changes') }}</span>
        </x-vault.settings-actions>
    </form>
</x-vault.settings-layout>

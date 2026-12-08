<?php

use App\Vault\Settings\VaultSettings;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Policies')] class extends Component {
    public string $tokenMaxLifetimeDays = '';

    public string $credentialRotationDays = '';

    public string $accessReviewIntervalDays = '';

    public function mount(VaultSettings $settings): void
    {
        $this->tokenMaxLifetimeDays = (string) $settings->tokenMaxLifetimeDays();
        $this->credentialRotationDays = (string) $settings->credentialRotationDays();
        $this->accessReviewIntervalDays = (string) $settings->accessReviewIntervalDays();
    }

    public function save(VaultSettings $settings): void
    {
        $this->resetErrorBag();

        try {
            $settings->update([
                'policy.token_max_lifetime_days' => $this->tokenMaxLifetimeDays,
                'policy.credential_rotation_days' => $this->credentialRotationDays,
                'policy.access_review_interval_days' => $this->accessReviewIntervalDays,
            ], auth()->user());
        } catch (ValidationException $exception) {
            $fields = ['policy.token_max_lifetime_days' => 'tokenMaxLifetimeDays', 'policy.credential_rotation_days' => 'credentialRotationDays', 'policy.access_review_interval_days' => 'accessReviewIntervalDays'];

            foreach ($exception->errors() as $key => $messages) {
                $this->addError($fields[$key] ?? 'tokenMaxLifetimeDays', $messages[0]);
            }

            return;
        }

        Flux::toast(__('Policies saved.'));
    }
}; ?>

<x-vault.settings-layout :heading="__('Policies')" :subheading="__('Rules that the vault enforces or reminds you of. Leave a field empty for no limit.')">
    <form wire:submit="save" class="flex flex-col border-b border-border py-4">
        <x-vault.settings-row :label="__('Maximum token lifetime in days')" for="policy-token-lifetime" :description="__('A new token needs an expiry date within this many days. Existing tokens beyond it show up in the access review.')">
            <flux:input id="policy-token-lifetime" wire:model="tokenMaxLifetimeDays" type="number" min="1" />
            <flux:error name="tokenMaxLifetimeDays" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Credential rotation in days')" for="policy-rotation" :description="__('The access review lists credentials whose secret did not change for this long.')">
            <flux:input id="policy-rotation" wire:model="credentialRotationDays" type="number" min="30" />
            <flux:error name="credentialRotationDays" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Access review interval in days')" for="policy-review-interval" :description="__('The health checks warn when the last review is older.')">
            <flux:input id="policy-review-interval" wire:model="accessReviewIntervalDays" type="number" min="30" />
            <flux:error name="accessReviewIntervalDays" />
        </x-vault.settings-row>

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            <span wire:dirty class="text-small text-ink-muted">{{ __('Unsaved changes') }}</span>
        </x-vault.settings-actions>
    </form>
</x-vault.settings-layout>

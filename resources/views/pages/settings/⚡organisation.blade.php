<?php

use App\Vault\Settings\VaultSettings;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Organisation')] class extends Component {
    public string $name = '';

    public string $securityContact = '';

    public string $privacyContact = '';

    public function mount(VaultSettings $settings): void
    {
        $this->name = (string) $settings->organisationName();
        $this->securityContact = (string) $settings->securityContact();
        $this->privacyContact = (string) $settings->privacyContact();
    }

    public function save(VaultSettings $settings): void
    {
        $this->resetErrorBag();

        try {
            $settings->update([
                'organisation.name' => $this->name,
                'organisation.security_contact' => $this->securityContact,
                'organisation.privacy_contact' => $this->privacyContact,
            ], auth()->user());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $field = match ($key) {
                    'organisation.name' => 'name',
                    'organisation.security_contact' => 'securityContact',
                    default => 'privacyContact',
                };
                $this->addError($field, $messages[0]);
            }

            return;
        }

        Flux::toast(__('Organisation details saved.'));
    }
}; ?>

<x-vault.settings-layout :heading="__('Organisation')" :subheading="__('These details appear on the compliance pages. The contact addresses are not written to the audit log.')">
    <form wire:submit="save" class="flex flex-col border-b border-border py-4">
        <x-vault.settings-row :label="__('Organisation name')" for="organisation-name">
            <flux:input id="organisation-name" wire:model="name" type="text" autocomplete="organization" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Security contact')" for="organisation-security-contact" :description="__('Where people report a security problem.')">
            <flux:input id="organisation-security-contact" wire:model="securityContact" type="email" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Privacy contact')" for="organisation-privacy-contact" :description="__('Where people direct questions about personal data.')">
            <flux:input id="organisation-privacy-contact" wire:model="privacyContact" type="email" />
        </x-vault.settings-row>

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </x-vault.settings-actions>
    </form>
</x-vault.settings-layout>

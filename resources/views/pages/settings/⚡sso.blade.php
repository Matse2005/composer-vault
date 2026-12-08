<?php

use App\Vault\Settings\VaultSettings;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Single sign-on')] class extends Component {
    private const TEXT_FIELDS = [
        'issuer' => 'Issuer URL',
        'client_id' => 'Client ID',
        'scopes' => 'Scopes',
        'button_label' => 'Button label',
        'groups_claim' => 'Groups claim',
        'allowed_email_domains' => 'Allowed email domains',
        'mfa_acr_values' => 'acr values that count as multi-factor',
    ];

    private const SWITCH_FIELDS = [
        'enabled' => 'Single sign-on is on',
        'auto_provision' => 'Create an admin on the first sign-in',
        'trust_idp_mfa' => 'Trust the multi-factor sign-in of the provider',
        'enforce' => 'Enforce single sign-on: the password and passkey login stop for everyone except break-glass Owners',
    ];

    /** @var array<string, mixed> */
    public array $form = [];

    /** The new client secret. It is never filled from the stored value and is emptied after saving. */
    public string $clientSecret = '';

    public function mount(VaultSettings $settings): void
    {
        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $this->form[$field] = (string) $settings->get('sso.'.$field);
        }

        foreach (array_keys(self::SWITCH_FIELDS) as $field) {
            $this->form[$field] = (bool) $settings->get('sso.'.$field);
        }
    }

    public function save(VaultSettings $settings): void
    {
        $this->resetErrorBag();
        $values = [];

        foreach (array_merge(self::TEXT_FIELDS, self::SWITCH_FIELDS) as $field => $label) {
            if (! $settings->isFromEnvironment('sso.'.$field)) {
                $values['sso.'.$field] = $this->form[$field] ?? null;
            }
        }

        try {
            $pending = $settings->update($values, auth()->user());

            if ($this->clientSecret !== '' && ! $settings->secretIsFromEnvironment('sso.client_secret')) {
                if ($settings->setSecret('sso.client_secret', $this->clientSecret, auth()->user())) {
                    $pending[] = 'sso.client_secret';
                }
            }
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError('form.'.substr($key, 4), $messages[0]);
            }

            return;
        } finally {
            $this->reset('clientSecret');
        }

        Flux::toast($pending === [] ? __('Single sign-on settings saved.') : __('Saved. :count critical change(s) wait for the approval of another Owner.', ['count' => count($pending)]));
    }

    public function clearSecret(VaultSettings $settings): void
    {
        $settings->setSecret('sso.client_secret', null, auth()->user());
        Flux::toast(__('Client secret removed.'));
    }

    /**
     * @return array<string, string>
     */
    public function textFields(): array
    {
        return self::TEXT_FIELDS;
    }

    /**
     * @return array<string, string>
     */
    public function switchFields(): array
    {
        return self::SWITCH_FIELDS;
    }

    public function isLocked(string $field): bool
    {
        return app(VaultSettings::class)->isFromEnvironment('sso.'.$field);
    }

    public function secretState(): string
    {
        $settings = app(VaultSettings::class);

        return match (true) {
            $settings->secretIsFromEnvironment('sso.client_secret') => 'environment',
            $settings->hasSecret('sso.client_secret') => 'set',
            default => 'not set',
        };
    }
}; ?>

<x-vault.settings-layout :heading="__('Single sign-on')" :subheading="__('Let people sign in with the OpenID Connect identity provider of your company. Redirect URI to register at the provider:').' '.route('sso.callback')">
    @if (session('sso_test_passed'))
        <div class="px-6 pt-4 sm:px-10">
            <flux:callout variant="success" icon="check-circle" data-test="test-passed"><flux:callout.text>{{ __('The test sign-in worked. You can turn on enforcement within 10 minutes.') }}</flux:callout.text></flux:callout>
        </div>
    @elseif (session('sso_test_failed'))
        <div class="px-6 pt-4 sm:px-10">
            <flux:callout variant="danger" icon="x-circle" data-test="test-failed"><flux:callout.text>{{ __('The test sign-in did not work. Check the settings, and that you sign in with the same email address as your admin account.') }}</flux:callout.text></flux:callout>
        </div>
    @endif

    <x-vault.settings-group>
        <x-vault.settings-row :label="__('Test sign-in')" :description="__('Save the settings first. Signs you in at the provider without logging you in again.')">
            <flux:button :href="route('sso.test')" icon="beaker" :disabled="! app(\App\Vault\Sso\SsoConfig::class)->isComplete()">{{ __('Test sign-in') }}</flux:button>
        </x-vault.settings-row>
    </x-vault.settings-group>

    <form wire:submit="save" class="flex flex-col border-b border-border py-4">
        @foreach ($this->switchFields() as $field => $label)
            <x-vault.settings-row wire:key="switch-{{ $field }}" :label="__($label)" :description="$this->isLocked($field) ? __('Set by the environment.') : null">
                <flux:switch wire:model="form.{{ $field }}" :aria-label="__($label)" :disabled="$this->isLocked($field)" />
                <flux:error name="form.{{ $field }}" />
            </x-vault.settings-row>
        @endforeach

        @foreach ($this->textFields() as $field => $label)
            <x-vault.settings-row wire:key="text-{{ $field }}" :label="__($label)" :for="'sso-'.$field" :description="$this->isLocked($field) ? __('Set by the environment.') : null">
                <flux:input :id="'sso-'.$field" wire:model="form.{{ $field }}" type="text" :disabled="$this->isLocked($field)" />
                <flux:error name="form.{{ $field }}" />
            </x-vault.settings-row>
        @endforeach

        <x-vault.settings-row :label="__('Client secret')" for="sso-client-secret">
            <flux:input id="sso-client-secret" wire:model="clientSecret" type="password" autocomplete="off" :disabled="$this->secretState() === 'environment'" :placeholder="$this->secretState() === 'set' ? __('Set. Type a new value to replace it.') : ''" />
            <flux:text class="text-xs" data-test="secret-state">
                @if ($this->secretState() === 'environment')
                    {{ __('Set by the environment.') }}
                @elseif ($this->secretState() === 'set')
                    {{ __('A client secret is stored, encrypted. It is never shown again.') }}
                @else
                    {{ __('No client secret is set.') }}
                @endif
            </flux:text>
            @if ($this->secretState() === 'set')
                <flux:button size="sm" wire:click="clearSecret" wire:confirm="{{ __('Remove the client secret? Single sign-on stops working until a new one is set.') }}">{{ __('Remove secret') }}</flux:button>
            @endif
        </x-vault.settings-row>

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            <span wire:dirty class="text-small text-ink-muted">{{ __('Unsaved changes') }}</span>
        </x-vault.settings-actions>
    </form>
</x-vault.settings-layout>

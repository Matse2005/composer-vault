<?php

use App\Vault\Settings\VaultSettings;
use Flux\Flux;
use App\Exceptions\Vault\LockoutGuardException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security')] class extends Component {
    private const FIELDS = [
        'sessionIdleMinutes' => 'security.session_idle_minutes',
        'sessionAbsoluteHours' => 'security.session_absolute_hours',
        'inactiveDeactivateDays' => 'security.inactive_deactivate_days',
        'invitationExpireHours' => 'invitations.expire_hours',
        'adminAllowedIps' => 'admin.allowed_ips',
        'securityLogChannel' => 'security.log_channel',
        'breakGlassBypass' => 'security.break_glass_bypasses_ip_allowlist',
    ];

    public string $sessionIdleMinutes = '';

    public string $sessionAbsoluteHours = '';

    public string $inactiveDeactivateDays = '';

    public string $invitationExpireHours = '';

    public string $adminAllowedIps = '';

    public string $securityLogChannel = '';

    public bool $breakGlassBypass = false;

    public bool $approvalEnabled = false;

    /** The warning of the lockout guard that waits for the admin's confirmation. */
    public ?string $lockoutWarning = null;

    public function mount(VaultSettings $settings): void
    {
        $this->sessionIdleMinutes = (string) $settings->get('security.session_idle_minutes');
        $this->sessionAbsoluteHours = (string) $settings->sessionAbsoluteHours();
        $this->inactiveDeactivateDays = (string) $settings->inactiveDeactivateDays();
        $this->invitationExpireHours = (string) $settings->invitationExpireHours();
        $this->adminAllowedIps = (string) $settings->get('admin.allowed_ips');
        $this->securityLogChannel = (string) $settings->securityLogChannel();
        $this->breakGlassBypass = (bool) $settings->get('security.break_glass_bypasses_ip_allowlist');
        $this->approvalEnabled = (bool) $settings->get('approval.enabled');
    }

    /**
     * The log channels of config/logging.php that can receive the security events.
     *
     * @return list<string>
     */
    public function channels(): array
    {
        return array_keys((array) config('logging.channels'));
    }

    public function isLocked(string $key): bool
    {
        return app(VaultSettings::class)->isFromEnvironment($key);
    }

    /**
     * Save again with the confirmation that the admin gave in the modal.
     */
    public function saveConfirmed(VaultSettings $settings): void
    {
        Flux::modals()->close();
        $this->save($settings, ['admin.allowed_ips' => true]);
    }

    /**
     * @param  array<string, mixed>  $confirmations
     */
    public function save(VaultSettings $settings, array $confirmations = []): void
    {
        $this->resetErrorBag();
        $this->lockoutWarning = null;
        $values = [];

        foreach (self::FIELDS as $property => $key) {
            if (! $settings->isFromEnvironment($key)) {
                $values[$key] = $this->{$property};
            }
        }

        if (auth()->user()?->can('approval.manage')) {
            $values['approval.enabled'] = $this->approvalEnabled;
        }

        try {
            $pending = $settings->update($values, auth()->user(), $confirmations);
        } catch (LockoutGuardException $exception) {
            $this->lockoutWarning = $exception->getMessage();
            Flux::modal('confirm-lockout')->show();

            return;
        } catch (ValidationException $exception) {
            $fields = array_flip(self::FIELDS);

            foreach ($exception->errors() as $key => $messages) {
                $this->addError($fields[$key] ?? 'sessionIdleMinutes', $messages[0]);
            }

            return;
        }

        Flux::toast($pending === [] ? __('Security settings saved.') : __('Saved. :count critical change(s) wait for the approval of another Owner.', ['count' => count($pending)]));
    }
}; ?>

<x-vault.settings-layout :heading="__('Security')" :subheading="__('Limits that apply to every admin. They narrow the window in which a person who left can still use the vault.')">
    <form wire:submit="save" class="flex flex-col border-b border-border py-4">
        <x-vault.settings-row :label="__('Admin IP allowlist')" for="access-allowed-ips" :description="__('Comma separated IP addresses or CIDR ranges that may reach the admin interface. Empty allows every address. Behind a proxy, TRUSTED_PROXIES must be set.')">
            <flux:input id="access-allowed-ips" wire:model="adminAllowedIps" :disabled="$this->isLocked('admin.allowed_ips')" />
            <x-setting-source setting="admin.allowed_ips" />
            <flux:error name="adminAllowedIps" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Break-glass Owners bypass the IP allowlist')">
            <flux:switch wire:model="breakGlassBypass" :aria-label="__('Break-glass Owners bypass the IP allowlist')" :disabled="$this->isLocked('security.break_glass_bypasses_ip_allowlist')" />
            <x-setting-source setting="security.break_glass_bypasses_ip_allowlist" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Session idle timeout in minutes')" for="access-idle">
            <flux:input id="access-idle" wire:model="sessionIdleMinutes" type="number" min="5" max="1440" :disabled="$this->isLocked('security.session_idle_minutes')" />
            <x-setting-source setting="security.session_idle_minutes" />
            <flux:error name="sessionIdleMinutes" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Session lifetime in hours')" for="access-lifetime" :description="__('A session ends this long after the login, however active it is. With single sign-on this forces a new check at the identity provider.')">
            <flux:input id="access-lifetime" wire:model="sessionAbsoluteHours" type="number" min="1" max="720" :disabled="$this->isLocked('security.session_absolute_hours')" />
            <x-setting-source setting="security.session_absolute_hours" />
            <flux:error name="sessionAbsoluteHours" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Deactivate after inactivity in days')" for="access-inactive" :description="__('An admin who has not logged in for this long is deactivated every night. Break-glass accounts and the last Owner are skipped.')">
            <flux:input id="access-inactive" wire:model="inactiveDeactivateDays" type="number" min="7" max="3650" :disabled="$this->isLocked('security.inactive_deactivate_days')" />
            <x-setting-source setting="security.inactive_deactivate_days" />
            <flux:error name="inactiveDeactivateDays" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Invitation lifetime in hours')" for="access-invitation">
            <flux:input id="access-invitation" wire:model="invitationExpireHours" type="number" min="1" max="720" :disabled="$this->isLocked('invitations.expire_hours')" />
            <x-setting-source setting="invitations.expire_hours" />
            <flux:error name="invitationExpireHours" />
        </x-vault.settings-row>

        <x-vault.settings-row :label="__('Security log channel')" for="access-log-channel" :description="__('Every audit entry and every failed API access is also written to this log channel as one JSON line, for a SIEM. The lines hold no names and no audit details.')">
            <flux:select id="access-log-channel" wire:model="securityLogChannel" :disabled="$this->isLocked('security.log_channel')">
                <flux:select.option value="">{{ __('Off') }}</flux:select.option>
                @foreach ($this->channels() as $channel)
                    <flux:select.option :value="$channel">{{ $channel }}</flux:select.option>
                @endforeach
            </flux:select>
            <x-setting-source setting="security.log_channel" />
            <flux:error name="securityLogChannel" />
        </x-vault.settings-row>

        @can('approval.manage')
            <x-vault.settings-row :label="__('Require a second Owner to approve critical changes')" :description="__('Critical changes: single sign-on, retention, the admin IP allowlist, role permissions and giving the Owner role. They wait for another Owner for 24 hours. With one active Owner they apply directly.').(app(\App\Vault\Settings\ChangeApproval::class)->isOnWithOneOwner() ? ' '.__('Approval is on, but there is only one active Owner, so changes apply directly now.') : '')">
                <flux:switch wire:model="approvalEnabled" :aria-label="__('Require a second Owner to approve critical changes')" />
                <x-setting-source setting="approval.enabled" />
            </x-vault.settings-row>
        @endcan

        <x-vault.settings-actions>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            <span wire:dirty class="text-small text-ink-muted">{{ __('Unsaved changes') }}</span>
        </x-vault.settings-actions>
    </form>

    <flux:modal name="confirm-lockout" class="min-w-[22rem] max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('You may lock yourself out') }}</flux:heading>
                <flux:text class="mt-2" data-test="lockout-warning">{{ $lockoutWarning }}</flux:text>
                <flux:text class="mt-2">{{ __('If it goes wrong, an operator with shell access can run php artisan vault:settings reset --lockout.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button wire:click="saveConfirmed" variant="danger">{{ __('Save anyway') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</x-vault.settings-layout>

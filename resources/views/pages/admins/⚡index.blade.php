<?php

use App\Actions\Vault\ChangeAdminRole;
use App\Actions\Vault\DeactivateAdmin;
use App\Actions\Vault\InviteAdmin;
use App\Actions\Vault\SetBreakGlass;
use App\Actions\Vault\PseudonymiseAdmin;
use App\Actions\Vault\ReactivateAdmin;
use App\Actions\Vault\RevokeInvitation;
use App\Enums\AdminRole;
use App\Exceptions\Vault\BreakGlassNotAllowedException;
use App\Exceptions\Vault\CannotDeactivateAdminException;
use App\Exceptions\Vault\ChangeProposedException;
use App\Exceptions\Vault\LastOwnerException;
use App\Exceptions\Vault\PseudonymisationRefusedException;
use App\Exceptions\Vault\RoleEscalationException;
use App\Exceptions\Vault\InvitationNotAllowedException;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\User;
use App\Vault\Authorization\RoleGuard;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Users')] class extends Component {
    public string $email = '';

    public string $role = 'admin';

    /** The invitation link. It only exists here until the one-time modal is closed. */
    #[Locked]
    public ?string $invitationUrl = null;

    #[Locked]
    public bool $mailSent = false;

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function activeAdmins(): Collection
    {
        return User::query()->active()->with('customRole')->withCount(['passkeys', 'projects'])->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function deactivatedAdmins(): Collection
    {
        return User::query()->whereNotNull('deactivated_at')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Invitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return Invitation::query()
            ->with('inviter:id,name')
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->orderBy('expires_at')
            ->get();
    }

    /**
     * The roles the current admin may give: every role whose permissions they hold themselves.
     *
     * @return Collection<int, Role>
     */
    #[Computed]
    public function assignableRoles(): Collection
    {
        $actor = auth()->user();

        return Role::query()->orderByDesc('is_system')->orderBy('name')->get()->filter(function (Role $role) use ($actor): bool {
            try {
                RoleGuard::assertMayAssign($actor, $role);

                return true;
            } catch (RoleEscalationException) {
                return false;
            }
        })->values();
    }

    public function invite(InviteAdmin $inviteAdmin): void
    {
        abort_unless(auth()->user()?->can('admins.manage'), 403);

        $validated = $this->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'role' => ['required', Rule::exists('roles', 'slug')],
        ]);

        try {
            $issued = $inviteAdmin->handle($validated['email'], auth()->user(), Role::query()->where('slug', $validated['role'])->firstOrFail());
        } catch (RoleEscalationException $exception) {
            $this->addError('role', $exception->getMessage());

            return;
        } catch (InvitationNotAllowedException $exception) {
            $this->addError('email', $exception->getMessage());

            return;
        }

        $this->invitationUrl = $issued->url;
        $this->mailSent = ! in_array(config('mail.default'), ['log', 'array'], true);
        $this->reset('email');
        unset($this->invitations);

        Flux::modal('invite-admin')->close();
        Flux::modal('one-time-secret')->show();
    }

    /**
     * Forget the invitation link. The next render of the page no longer contains it.
     */
    public function closeInvitationModal(): void
    {
        $this->invitationUrl = null;
        $this->mailSent = false;
    }

    public function revokeInvitation(string $invitationId, RevokeInvitation $revokeInvitation): void
    {
        $revokeInvitation->handle(Invitation::query()->findOrFail($invitationId));

        unset($this->invitations);
        Flux::toast(__('Invitation revoked.'));
    }

    public function changeRole(int $userId, string $role, ChangeAdminRole $changeAdminRole): void
    {
        $newRole = Role::query()->where('slug', $role)->first();

        if ($newRole === null) {
            return;
        }

        try {
            $changeAdminRole->handle(User::query()->findOrFail($userId), $newRole, auth()->user());
        } catch (ChangeProposedException $exception) {
            unset($this->activeAdmins);
            Flux::toast($exception->getMessage());

            return;
        } catch (LastOwnerException|RoleEscalationException $exception) {
            $this->addError('deactivate', $exception->getMessage());

            return;
        }

        unset($this->activeAdmins);
        Flux::toast(__('Role changed.'));
    }

    public function pseudonymise(int $userId, PseudonymiseAdmin $pseudonymiseAdmin): void
    {
        try {
            $pseudonymiseAdmin->handle(User::query()->findOrFail($userId), auth()->user());
        } catch (PseudonymisationRefusedException $exception) {
            $this->addError('deactivate', $exception->getMessage());
            Flux::modals()->close();

            return;
        }

        unset($this->deactivatedAdmins);
        Flux::modals()->close();
        Flux::toast(__('Personal data replaced.'));
    }

    public function reactivate(int $userId, ReactivateAdmin $reactivateAdmin): void
    {
        $reactivateAdmin->handle(User::query()->findOrFail($userId), auth()->user());

        unset($this->activeAdmins, $this->deactivatedAdmins);
        Flux::toast(__('User reactivated.'));
    }

    public function setBreakGlass(int $userId, bool $on, SetBreakGlass $setBreakGlass): void
    {
        try {
            $setBreakGlass->handle(User::query()->findOrFail($userId), $on, auth()->user());
        } catch (BreakGlassNotAllowedException $exception) {
            $this->addError('deactivate', $exception->getMessage());

            return;
        }

        unset($this->activeAdmins);
        Flux::toast($on ? __('Marked as break-glass.') : __('Break-glass mark removed.'));
    }

    public function deactivate(int $userId, DeactivateAdmin $deactivateAdmin): void
    {
        try {
            $deactivateAdmin->handle(User::query()->findOrFail($userId), auth()->user());
        } catch (CannotDeactivateAdminException|LastOwnerException $exception) {
            $this->addError('deactivate', $exception->getMessage());
            Flux::modals()->close();

            return;
        }

        unset($this->activeAdmins, $this->deactivatedAdmins);
        Flux::modals()->close();
        Flux::toast(__('User deactivated.'));
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Users')" :description="__('Everyone in the company who has an account, their role, and which projects they can open. Only Owners and Admins give access to a project.')">
        <x-slot:actions>
            @can('roles.manage')
                <flux:button icon="key" :href="route('roles.index')" wire:navigate>{{ __('Roles') }}</flux:button>
            @endcan
            @can('admins.manage')
                <flux:modal.trigger name="invite-admin">
                    <flux:button variant="primary" icon="plus">{{ __('Invite user') }}</flux:button>
                </flux:modal.trigger>
            @endcan
        </x-slot:actions>
    </x-vault.page-header>

    <flux:error name="deactivate" class="px-6 py-3 sm:px-10" />

    <section class="-mx-6 border-b border-border sm:-mx-10" aria-labelledby="active-users-heading">
        <div class="border-b border-border px-6 py-4 sm:px-10"><flux:heading size="lg" level="2" id="active-users-heading">{{ __('Active users') }}</flux:heading></div>

        <div class="overflow-hidden">
            <div class="overflow-x-auto">
            <table class="w-full min-w-[960px] text-start text-body [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
                <thead>
                    <tr class="bg-surface-sunken text-start text-caption text-ink-subtle">
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Name') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Role') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Project access') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Sign-in') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Second factor') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Last login') }}</th>
                        <th scope="col" class="px-4 py-2.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($this->activeAdmins as $admin)
                        <tr wire:key="admin-{{ $admin->id }}">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <x-vault.avatar :name="$admin->name" />
                                    <div class="min-w-0">
                                        <flux:link :href="route('admins.show', $admin)" wire:navigate class="block truncate font-medium">{{ $admin->name }}</flux:link>
                                        <div class="truncate text-small text-ink-subtle">{{ $admin->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <flux:select size="sm" :value="$admin->customRole?->slug ?? $admin->role->value" wire:change="changeRole({{ $admin->id }}, $event.target.value)" :aria-label="__('Role of :name', ['name' => $admin->name])">
                                    @foreach ($this->assignableRoles as $roleOption)
                                        <flux:select.option :value="$roleOption->slug">{{ $roleOption->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                @if ($admin->is_break_glass)
                                    <flux:badge size="sm" color="amber" class="mt-1">{{ __('Break-glass') }}</flux:badge>
                                    <flux:button size="xs" variant="ghost" wire:click="setBreakGlass({{ $admin->id }}, false)">{{ __('Remove mark') }}</flux:button>
                                @elseif ($admin->role === \App\Enums\AdminRole::Owner)
                                    <flux:button size="xs" variant="ghost" wire:click="setBreakGlass({{ $admin->id }}, true)" wire:confirm="{{ __('A break-glass Owner keeps the password and the local second factor when single sign-on is enforced, so the vault stays reachable when the identity provider is down. Mark this Owner?') }}">{{ __('Make break-glass') }}</flux:button>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-small" data-test="project-access">
                                @if ($admin->seesAllProjects())
                                    <flux:badge size="sm" color="cyan">{{ __('All projects') }}</flux:badge>
                                @else
                                    <a href="{{ route('admins.show', $admin) }}" wire:navigate class="text-accent no-underline hover:underline">{{ trans_choice(':count project|:count projects', $admin->projects_count) }}</a>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-small">{{ $admin->sso_subject ? __('SSO') : __('Password') }}</td>
                            <td class="px-4 py-3">
                                @if ($admin->two_factor_confirmed_at)
                                    <flux:badge size="sm" color="green">{{ __('Authenticator app') }}</flux:badge>
                                @endif
                                @if ($admin->passkeys_count > 0)
                                    <flux:badge size="sm" color="green">{{ trans_choice(':count passkey|:count passkeys', $admin->passkeys_count) }}</flux:badge>
                                @endif
                                @unless ($admin->hasSecondFactor())
                                    <flux:badge size="sm" color="amber">{{ __('None yet') }}</flux:badge>
                                @endunless
                            </td>
                            <td class="px-4 py-3 text-ink-muted" title="{{ $admin->last_login_at }}">{{ $admin->last_login_at?->diffForHumans() ?? __('Never') }}</td>
                            <td class="px-4 py-3 text-end">
                                @if ($admin->isNot(auth()->user()))
                                    <flux:modal.trigger :name="'deactivate-'.$admin->id">
                                        <flux:button size="sm" class="text-danger!">{{ __('Deactivate') }}</flux:button>
                                    </flux:modal.trigger>

                                    <flux:modal :name="'deactivate-'.$admin->id" class="min-w-[22rem] max-w-md text-start">
                                        <div class="space-y-6">
                                            <div>
                                                <flux:heading size="lg">{{ __('Deactivate :name?', ['name' => $admin->name]) }}</flux:heading>
                                                <flux:text class="mt-2">
                                                    {{ __('This user can no longer log in and open sessions end. The account and its audit entries are kept.') }}
                                                </flux:text>
                                            </div>
                                            <div class="flex justify-end gap-2">
                                                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                                                <flux:button wire:click="deactivate({{ $admin->id }})" variant="danger">{{ __('Deactivate') }}</flux:button>
                                            </div>
                                        </div>
                                    </flux:modal>
                                @else
                                    <flux:text class="text-xs">{{ __('You') }}</flux:text>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
    </section>

    <section class="-mx-6 border-b border-border sm:-mx-10" aria-labelledby="pending-heading">
        <div class="border-b border-border px-6 py-4 sm:px-10"><flux:heading size="lg" level="2" id="pending-heading">{{ __('Pending invitations') }}</flux:heading></div>

        @if ($this->invitations->isEmpty())
            <flux:text class="px-6 py-4 sm:px-10">{{ __('There are no pending invitations.') }}</flux:text>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-start text-body [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
                    <thead>
                        <tr class="bg-surface-sunken text-caption text-ink-subtle">
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Email') }}</th>
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Role') }}</th>
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Invited by') }}</th>
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Expires') }}</th>
                            <th scope="col" class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($this->invitations as $invitation)
                            <tr wire:key="invitation-{{ $invitation->id }}">
                                <td class="px-4 py-3">{{ $invitation->email }}</td>
                                <td class="px-4 py-3">{{ $invitation->resolvedRole()->name }}</td>
                                <td class="px-4 py-3">{{ $invitation->inviter?->name ?? '-' }}</td>
                                <td class="px-4 py-3 text-ink-muted" title="{{ $invitation->expires_at }}">
                                    @if ($invitation->expires_at->isPast())
                                        {{ __('Expired') }}
                                    @else
                                        {{ $invitation->expires_at->diffForHumans() }}
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-end">
                                    <flux:button size="sm" wire:click="revokeInvitation('{{ $invitation->id }}')">{{ __('Revoke') }}</flux:button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($this->deactivatedAdmins->isNotEmpty())
        <details class="-mx-6 border-b border-border sm:-mx-10" data-test="deactivated">
            <summary class="cursor-pointer px-6 py-4 text-heading font-semibold sm:px-10">{{ __('Show deactivated (:count)', ['count' => $this->deactivatedAdmins->count()]) }}</summary>
            <flux:heading size="lg" level="2" class="border-y border-border px-6 py-3 sm:px-10">{{ __('Deactivated users') }}</flux:heading>

            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
                    <thead>
                        <tr class="bg-surface-sunken text-caption text-ink-subtle">
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Name') }}</th>
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Email') }}</th>
                            <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Deactivated') }}</th>
                            <th scope="col" class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($this->deactivatedAdmins as $admin)
                            <tr wire:key="deactivated-{{ $admin->id }}">
                                <td class="px-4 py-3">{{ $admin->name }}</td>
                                <td class="px-4 py-3">{{ $admin->email }}</td>
                                <td class="px-4 py-3 text-ink-muted" title="{{ $admin->deactivated_at }}">{{ $admin->deactivated_at->diffForHumans() }}</td>
                                <td class="px-4 py-3 text-end">
                                    @if ($admin->pseudonymised_at === null)
                                        <flux:button size="sm" wire:click="reactivate({{ $admin->id }})">{{ __('Reactivate') }}</flux:button>
                                        <flux:button size="sm" :href="route('personal-data.export', $admin)">{{ __('Export data') }}</flux:button>
                                        <flux:modal.trigger :name="'pseudonymise-'.$admin->id">
                                            <flux:button size="sm" variant="danger">{{ __('Pseudonymise') }}</flux:button>
                                        </flux:modal.trigger>

                                        <flux:modal :name="'pseudonymise-'.$admin->id" class="min-w-[22rem] max-w-md text-start">
                                            <div class="space-y-6">
                                                <div>
                                                    <flux:heading size="lg">{{ __('Replace the personal data of :name?', ['name' => $admin->name]) }}</flux:heading>
                                                    <flux:text class="mt-2">
                                                        {{ __('The name and email become a pseudonym, and the password, second factor, passkeys, sessions and single sign-on link are removed. This cannot be undone. Audit entries keep pointing to the account, now under the pseudonym. IP addresses in audit entries are not changed, because they are part of the hash chain; they are deleted when the audit log retention passes.') }}
                                                    </flux:text>
                                                </div>
                                                <div class="flex justify-end gap-2">
                                                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                                                    <flux:button wire:click="pseudonymise({{ $admin->id }})" variant="danger">{{ __('Replace personal data') }}</flux:button>
                                                </div>
                                            </div>
                                        </flux:modal>
                                    @else
                                        <flux:badge size="sm">{{ __('Pseudonymised') }}</flux:badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    <flux:modal name="invite-admin" class="min-w-[22rem] max-w-md">
        <form wire:submit="invite" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Invite a user') }}</flux:heading>
                <flux:text class="mt-2">{{ __('The invitation link is shown once. It also goes out by email when a mailer is configured.') }}</flux:text>
            </div>

            <flux:input wire:model="email" type="email" :label="__('Email')" required />

            <flux:select wire:model="role" :label="__('Role')">
                @foreach ($this->assignableRoles as $roleOption)
                    <flux:select.option :value="$roleOption->slug">{{ $roleOption->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="role" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Invite') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($invitationUrl)
        <x-one-time-secret
            :value="$invitationUrl"
            :title="__('Invitation link')"
            :note="$mailSent ? __('This link is shown once. It was also sent by email.') : __('This link is shown once. No email was sent, so pass it on yourself.')"
            close-method="closeInvitationModal"
        />
    @endif
</section>

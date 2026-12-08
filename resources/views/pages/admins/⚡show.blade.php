<?php

use App\Actions\Vault\ChangeProjectAccess;
use App\Enums\AdminRole;
use App\Models\AuditEntry;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('User')] class extends Component {
    #[Locked]
    public int $userId = 0;

    public function mount(User $user): void
    {
        $this->userId = $user->id;
    }

    #[Computed]
    public function admin(): User
    {
        return User::query()->with('customRole')->withCount('passkeys')->findOrFail($this->userId);
    }

    /**
     * @return Collection<int, AuditEntry>
     */
    #[Computed]
    public function entries(): Collection
    {
        return AuditEntry::query()->where('causer_type', User::class)->where('causer_id', $this->userId)->orderByDesc('sequence')->limit(20)->get();
    }

    public string $accessProjectId = '';

    /**
     * The projects an admin gave this user access to.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function accessProjects(): Collection
    {
        return $this->admin->projects()->orderBy('name')->get(['projects.id', 'projects.name', 'projects.slug']);
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function grantableProjects(): Collection
    {
        return Project::query()->whereNotIn('id', $this->accessProjects->pluck('id'))->orderBy('name')->get(['id', 'name', 'slug']);
    }

    public function grantAccess(ChangeProjectAccess $changeProjectAccess): void
    {
        abort_unless(auth()->user()?->canAny(['admins.manage', 'projects.manage']), 403);

        $this->validate(['accessProjectId' => ['required', 'string', 'exists:projects,id']]);

        $changeProjectAccess->grant(Project::query()->findOrFail($this->accessProjectId), $this->admin);

        $this->accessProjectId = '';
        unset($this->accessProjects, $this->grantableProjects);
    }

    public function revokeAccess(ChangeProjectAccess $changeProjectAccess, string $projectId): void
    {
        abort_unless(auth()->user()?->canAny(['admins.manage', 'projects.manage']), 403);

        $changeProjectAccess->revoke(Project::query()->findOrFail($projectId), $this->admin);

        unset($this->accessProjects, $this->grantableProjects);
    }

    public function roleName(): string
    {
        return $this->admin->customRole?->name ?? ucfirst($this->admin->role->value);
    }

    public function isOwner(): bool
    {
        return auth()->user()?->role === AdminRole::Owner;
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="$this->admin->name" :description="$this->admin->email">
        <x-slot:breadcrumbs>
            <flux:breadcrumbs>
                <flux:breadcrumbs.item :href="route('admins.index')" wire:navigate>{{ __('Users') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $this->admin->name }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <flux:badge data-test="admin-role">{{ $this->roleName() }}</flux:badge>
            <flux:badge :color="$this->admin->isDeactivated() ? 'zinc' : 'green'" data-test="admin-status">{{ $this->admin->isDeactivated() ? __('Deactivated') : __('Active') }}</flux:badge>
        </x-slot:actions>
    </x-vault.page-header>

    <x-vault.band class="grid p-0! lg:grid-cols-2">
        <section class="min-w-0" data-test="admin-details">
            <div class="border-b border-border px-6 py-4 sm:px-10"><flux:heading size="lg" level="2">{{ __('Details') }}</flux:heading></div>
            <dl class="grid grid-cols-[10rem_1fr] gap-x-4 gap-y-3 px-6 py-5 text-small sm:px-10">
                <dt class="text-ink-muted">{{ __('Email') }}</dt>
                <dd>{{ $this->admin->email }}</dd>
                <dt class="text-ink-muted">{{ __('Sign-in method') }}</dt>
                <dd>{{ $this->admin->sso_subject ? __('Single sign-on') : __('Password') }}@if ($this->admin->is_break_glass) <flux:badge size="sm" color="amber">{{ __('Break-glass') }}</flux:badge>@endif</dd>
                <dt class="text-ink-muted">{{ __('Second factor') }}</dt>
                <dd>
                    @if ($this->admin->two_factor_confirmed_at)<flux:badge size="sm" color="green">{{ __('Authenticator app') }}</flux:badge>@endif
                    @if ($this->admin->passkeys_count > 0)<flux:badge size="sm" color="green">{{ trans_choice(':count passkey|:count passkeys', $this->admin->passkeys_count) }}</flux:badge>@endif
                    @unless ($this->admin->hasSecondFactor())<flux:badge size="sm" color="amber">{{ __('None yet') }}</flux:badge>@endunless
                </dd>
                <dt class="text-ink-muted">{{ __('Created') }}</dt>
                <dd title="{{ $this->admin->created_at }}">{{ $this->admin->created_at?->diffForHumans() }}</dd>
                <dt class="text-ink-muted">{{ __('Last login') }}</dt>
                <dd title="{{ $this->admin->last_login_at }}">{{ $this->admin->last_login_at?->diffForHumans() ?? __('Never') }}</dd>
                <dt class="text-ink-muted">{{ __('Linked to single sign-on') }}</dt>
                <dd>{{ $this->admin->sso_subject ? __('Yes') : __('No') }}</dd>
            </dl>
        </section>

        <div class="flex min-w-0 flex-col border-border max-lg:border-t lg:border-s">
        @canany(['admins.manage', 'projects.manage'])
            <section class="min-w-0 border-b border-border" data-test="project-access">
                <div class="border-b border-border px-5 py-4">
                    <flux:heading size="lg" level="2">{{ __('Project access') }}</flux:heading>
                    <flux:text class="mt-1">
                        @if ($this->admin->seesAllProjects())
                            {{ __('Owners and Admins see every project.') }}
                        @else
                            {{ __('This user only sees the projects below.') }}
                        @endif
                    </flux:text>
                </div>

                @unless ($this->admin->seesAllProjects())
                    @forelse ($this->accessProjects as $accessProject)
                        <div wire:key="access-project-{{ $accessProject->id }}" class="flex items-center gap-3 border-b border-border px-5 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ $accessProject->name }}</div>
                                <div class="truncate font-mono text-caption text-ink-subtle">{{ $accessProject->slug }}</div>
                            </div>
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="revokeAccess('{{ $accessProject->id }}')" :aria-label="__('Remove access to :name', ['name' => $accessProject->name])" />
                        </div>
                    @empty
                        <flux:text class="px-5 py-4" data-test="access-empty">{{ __('No projects yet.') }}</flux:text>
                    @endforelse

                    @if ($this->grantableProjects->isNotEmpty())
                        <form wire:submit="grantAccess" class="flex items-start gap-2 px-5 py-4">
                            <flux:select wire:model="accessProjectId" :aria-label="__('Project to add')" class="flex-1">
                                <flux:select.option value="">{{ __('Add a project') }}</flux:select.option>
                                @foreach ($this->grantableProjects as $grantable)
                                    <flux:select.option value="{{ $grantable->id }}" wire:key="grantable-{{ $grantable->id }}">{{ $grantable->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:button type="submit" variant="primary">{{ __('Add') }}</flux:button>
                        </form>
                    @endif
                @endunless
            </section>
        @endcanany

        <section class="min-w-0" data-test="admin-entries">
            <div class="border-b border-border px-5 py-4"><flux:heading size="lg" level="2">{{ __('Recent audit entries') }}</flux:heading></div>
            @forelse ($this->entries as $entry)
                <div wire:key="entry-{{ $entry->id }}" class="flex items-start gap-2.5 border-b border-border px-5 py-2.5 text-small last:border-b-0">
                    <span class="mt-1.5 size-2 flex-none rounded-full bg-accent"></span>
                    <span class="min-w-0 flex-1 font-mono text-caption">{{ $entry->event }}</span>
                    <span class="text-ink-subtle" title="{{ $entry->created_at }}">{{ $entry->created_at?->diffForHumans() }}</span>
                </div>
            @empty
                <flux:text class="px-5 py-4">{{ __('This admin has not made any change yet.') }}</flux:text>
            @endforelse
        </section>
        </div>
    </x-vault.band>

    @if ($this->isOwner())
        <x-vault.band class="p-0!" data-test="admin-danger-zone">
            <div class="px-6 py-8 sm:px-10">
                <div class="flex max-w-4xl flex-col gap-4 border border-danger/30 bg-danger-soft p-6 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
                    <div class="flex max-w-md flex-col gap-1">
                        <h2 class="text-[15px] font-bold text-danger">{{ __('Personal data') }}</h2>
                        <p class="text-[13px] leading-relaxed text-ink-muted">{{ __('Export everything the vault holds about this user as JSON. Pseudonymising is done from the list of users, for deactivated users only.') }}</p>
                    </div>
                    <flux:button :href="route('personal-data.export', $this->admin)" icon="arrow-down-tray" class="shrink-0">{{ __('Export personal data') }}</flux:button>
                </div>
            </div>
        </x-vault.band>
    @endif
</section>

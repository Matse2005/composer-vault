<?php

use App\Actions\Vault\ChangeProjectAccess;
use App\Actions\Vault\DeleteProject;
use App\Actions\Vault\UpdateProject;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\AuditEntry;
use App\Models\Credential;
use App\Models\Project;
use App\Models\User;
use App\Rules\ProjectSlug;
use App\Vault\Navigation\RecentProjects;
use App\Vault\Settings\VaultSettings;
use App\Vault\Tokens\IpAllowlist;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Project')] class extends Component {
    #[Locked]
    public string $projectId = '';

    public string $name = '';

    public string $slug = '';

    public string $notes = '';

    public bool $localAccessEnabled = false;

    /** One IP address or CIDR range per line. */
    public string $productionAddresses = '';

    public string $deleteConfirmation = '';

    public string $accessUserId = '';

    public string $credentialSearch = '';

    public string $credentialType = '';

    public function mount(Project $project): void
    {
        abort_unless(auth()->user()?->canAccessProject($project), 404);

        $this->projectId = $project->id;
        $this->name = $project->name;
        $this->slug = $project->slug;
        $this->notes = (string) $project->notes;
        $this->localAccessEnabled = (bool) $project->local_access_enabled;
        $this->productionAddresses = implode("\n", $project->production_addresses ?? []);

        app(RecentProjects::class)->record(auth()->user(), $project);
    }

    #[Computed]
    public function project(): Project
    {
        return Project::query()->withCount(['credentials', 'accessTokens'])->findOrFail($this->projectId);
    }

    /**
     * The credentials of this project and nothing else.
     *
     * @return Collection<int, Credential>
     */
    #[Computed]
    public function credentials(): Collection
    {
        return Credential::query()->where('project_id', $this->projectId)->orderBy('name')->get(['id', 'project_id', 'name', 'type', 'host', 'secret_changed_at']);
    }

    /**
     * The credentials of this project that match the filter above the list.
     *
     * @return Collection<int, Credential>
     */
    #[Computed]
    public function visibleCredentials(): Collection
    {
        $term = mb_strtolower(trim($this->credentialSearch));

        return $this->credentials->filter(fn (Credential $credential): bool => ($this->credentialType === '' || $credential->type->value === $this->credentialType)
            && ($term === '' || str_contains(mb_strtolower($credential->name), $term) || str_contains(mb_strtolower($credential->host), $term)))->values();
    }

    /**
     * The server tokens of this project and nothing else.
     *
     * @return Collection<int, AccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return AccessToken::query()->with('creator:id,name')->where('project_id', $this->projectId)->orderBy('name')->get();
    }

    #[Computed]
    public function lastFetch(): ?Carbon
    {
        $time = AccessLog::query()->where('project_id', $this->projectId)->where('result', 'ok')->max('created_at');

        return $time === null ? null : Carbon::parse($time);
    }

    /**
     * @return Collection<int, AccessLog>
     */
    #[Computed]
    public function recentAccess(): Collection
    {
        return AccessLog::query()->where('project_id', $this->projectId)->latest('created_at')->latest('id')->limit(8)->get();
    }

    /**
     * The audit entries about this project, its credentials and its tokens.
     *
     * @return Collection<int, AuditEntry>
     */
    #[Computed]
    public function recentChanges(): Collection
    {
        $ids = [$this->projectId, ...$this->credentials->pluck('id')->all(), ...$this->tokens->pluck('id')->all()];

        return AuditEntry::query()->whereIn('subject_id', $ids)->orderByDesc('sequence')->limit(8)->get();
    }

    /**
     * The last 8 events of this project, merged from the access log and the audit log, newest first.
     *
     * @return \Illuminate\Support\Collection<int, array{kind: string, text: string, at: Carbon|null}>
     */
    #[Computed]
    public function activity(): \Illuminate\Support\Collection
    {
        $fetches = $this->recentAccess->map(fn (AccessLog $log): array => [
            'kind' => $log->result->value === 'ok' ? 'ok' : 'refused',
            'text' => $log->result->value === 'ok'
                ? __('Credentials fetched from :ip', ['ip' => $log->ip])
                : __('Request from :ip refused: :result', ['ip' => $log->ip, 'result' => $log->result->value]),
            'at' => $log->created_at,
        ]);

        $changes = $this->recentChanges->map(fn (AuditEntry $entry): array => [
            'kind' => 'change',
            'text' => (string) $entry->event,
            'at' => $entry->created_at,
        ]);

        return $fetches->concat($changes)->sortByDesc(fn (array $event) => $event['at']?->getTimestamp() ?? 0)->take(8)->values();
    }

    public function rotationDays(): ?int
    {
        return app(VaultSettings::class)->credentialRotationDays();
    }

    #[Computed]
    public function slugChanged(): bool
    {
        return $this->slug !== $this->project->slug;
    }

    /**
     * The commands that connect Composer to this project through the plugin. The token is never part of a command:
     * the plugin asks for it on the terminal.
     *
     * @return array{plugin: string, login: string}
     */
    #[Computed]
    public function pluginCommands(): array
    {
        $package = (string) config('vault.plugin_package');

        return [
            'plugin' => "composer global config allow-plugins.{$package} true\ncomposer global require {$package}",
            'login' => 'composer vault:login --project '.$this->project->slug.' --url '.rtrim(url('/'), '/').' --manual',
        ];
    }

    /**
     * The production addresses of the form without blank lines, each trimmed.
     *
     * @return array<int, string>
     */
    private function productionAddressLines(): array
    {
        return array_values(array_filter(
            array_map('trim', explode("\n", str_replace("\r", '', $this->productionAddresses))),
            fn (string $line): bool => $line !== '',
        ));
    }

    public function saveDetails(UpdateProject $updateProject): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', new ProjectSlug, Rule::unique('projects', 'slug')->ignore($this->projectId)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'productionAddresses' => ['nullable', 'string', 'max:5000', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach ($this->productionAddressLines() as $index => $entry) {
                    if (! IpAllowlist::isValidEntry($entry)) {
                        $fail(__('Line :line is not an IP address or CIDR range: :entry', ['line' => $index + 1, 'entry' => $entry]));

                        return;
                    }
                }
            }],
        ]);

        if ($this->localAccessEnabled && $this->productionAddressLines() === []) {
            $this->addError('productionAddresses', __('Local access needs at least one production address, so the vault can refuse local tokens from there.'));

            return;
        }

        $updateProject->handle($this->project, [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'notes' => $validated['notes'] === '' ? null : $validated['notes'],
            'local_access_enabled' => $this->localAccessEnabled,
            'production_addresses' => $this->productionAddressLines() ?: null,
        ]);

        unset($this->project);
        session()->flash('flash', __('Project saved.'));
        $this->redirectRoute('projects.show', $this->project, navigate: true);
    }

    /**
     * The users who got access to this project from an admin. Owners and Admins see every project and are not listed.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function accessUsers(): Collection
    {
        return $this->project->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email']);
    }

    /**
     * The users who could still be added: active, not Owner or Admin, not yet on the project.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function grantableUsers(): Collection
    {
        return User::query()
            ->active()
            ->whereNotIn('role', ['owner', 'admin'])
            ->whereNotIn('id', $this->accessUsers->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    public function grantAccess(ChangeProjectAccess $changeProjectAccess): void
    {
        abort_unless(auth()->user()?->canAny(['admins.manage', 'projects.manage']), 403);

        $this->validate(['accessUserId' => ['required', 'integer', 'exists:users,id']]);

        $changeProjectAccess->grant($this->project, User::query()->active()->findOrFail((int) $this->accessUserId));

        $this->accessUserId = '';
        unset($this->accessUsers, $this->grantableUsers);
    }

    public function revokeAccess(ChangeProjectAccess $changeProjectAccess, int $userId): void
    {
        abort_unless(auth()->user()?->canAny(['admins.manage', 'projects.manage']), 403);

        $changeProjectAccess->revoke($this->project, User::query()->findOrFail($userId));

        unset($this->accessUsers, $this->grantableUsers);
    }

    public function delete(DeleteProject $deleteProject): void
    {
        $this->validate(['deleteConfirmation' => ['required', Rule::in([$this->project->slug])]], [
            'deleteConfirmation.in' => __('Type the slug of the project to confirm.'),
        ]);

        $deleteProject->handle($this->project);

        session()->flash('flash', __('Project deleted.'));
        $this->redirectRoute('projects.index', navigate: true);
    }
}; ?>

<section class="w-full">
    <x-vault.band class="space-y-5 bg-[image:var(--vault-band)] sm:py-14">
        <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
            <div class="absolute inset-0 bg-[image:var(--vault-dots)] bg-[length:14px_14px] [mask-image:linear-gradient(120deg,transparent_35%,black)]"></div>
            <flux:icon.folder class="absolute -end-6 -top-6 size-48 text-accent/[0.07]" />
        </div>
        <nav aria-label="{{ __('Breadcrumb') }}" class="text-small text-ink-muted">
            <a href="{{ route('projects.index') }}" wire:navigate class="text-ink-muted no-underline hover:text-ink">{{ __('Projects') }}</a>
            <span class="px-1 text-ink-subtle">/</span>
            <span class="font-mono text-caption">{{ $this->project->slug }}</span>
        </nav>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-1.5">
                <h1 class="text-display font-semibold tracking-tight">{{ $this->project->name }}</h1>
                @if ($this->project->notes)
                    <p class="max-w-2xl text-ink-muted">{{ $this->project->notes }}</p>
                @endif
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:modal.trigger name="use-in-composer">
                    <flux:button icon="code-bracket">{{ __('Connect Composer') }}</flux:button>
                </flux:modal.trigger>
                @can('credentials.manage')
                    <flux:modal.trigger name="add-credential">
                        <flux:button variant="primary" icon="plus">{{ __('Add credential') }}</flux:button>
                    </flux:modal.trigger>
                @endcan
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <x-vault.copy-field :value="$this->project->slug" data-test="project-slug" />
            <span class="flex items-center gap-2 text-ink-muted" data-test="project-counts">
                <span class="size-2 flex-none rounded-full {{ $this->lastFetch ? 'bg-success' : 'bg-ink-subtle/50' }}"></span>
                <span>
                    {{ trans_choice(':count credential|:count credentials', $this->project->credentials_count) }},
                    {{ trans_choice(':count server token|:count server tokens', $this->project->access_tokens_count) }},
                    @if ($this->lastFetch)
                        {{ __('last fetch :time', ['time' => $this->lastFetch->diffForHumans()]) }}
                    @else
                        {{ __('never fetched') }}
                    @endif
                </span>
            </span>
        </div>
    </x-vault.band>

    <x-vault.band class="grid p-0! lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="flex min-w-0 flex-col">
            @can('credentials.view')
                <x-vault.project-panel :title="__('Credentials')" data-test="credentials">
                    @if ($this->credentials->isNotEmpty())
                        <x-slot:actions>
                            <flux:input wire:model.live.debounce.300ms="credentialSearch" size="sm" icon="magnifying-glass" :aria-label="__('Filter credentials')" :placeholder="__('Name or host')" class="w-44" />
                            <flux:select wire:model.live="credentialType" size="sm" :aria-label="__('Filter by type')" class="w-36">
                                <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                                @foreach (App\Enums\CredentialType::cases() as $case)
                                    <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </x-slot:actions>
                    @endif

                    @forelse ($this->visibleCredentials as $credential)
                        <x-vault.credential-row wire:key="credential-{{ $credential->id }}" :credential="$credential" :project="$this->project" :can-manage="auth()->user()->can('credentials.manage')" :rotation-days="$this->rotationDays()" />
                    @empty
                        @if ($this->credentials->isNotEmpty())
                            <div class="p-6 text-center text-small text-ink-muted">{{ __('No credentials match these filters.') }}</div>
                        @else
                            <x-vault.empty-state data-test="credentials-empty" class="m-4" icon="key" :title="__('No credentials yet')" :text="__('A credential is a key for a host such as repo.magento.com. Servers that use a token of this project receive it.')">
                                @can('credentials.manage')
                                    <flux:modal.trigger name="add-credential">
                                        <flux:button variant="primary" icon="plus">{{ __('Add credential') }}</flux:button>
                                    </flux:modal.trigger>
                                @endcan
                            </x-vault.empty-state>
                        @endif
                    @endforelse

                    <x-slot:footer>{{ __('Secrets are never shown after saving. Open a credential to replace its secret, move it or copy it to another project.') }}</x-slot:footer>
                </x-vault.project-panel>
            @endcan

            @can('tokens.view')
                <x-vault.project-panel :title="__('Server tokens')" data-test="tokens">
                    @can('tokens.manage')
                        <x-slot:actions>
                            <flux:modal.trigger name="create-token">
                                <flux:button size="sm" variant="ghost" icon="plus">{{ __('New server token') }}</flux:button>
                            </flux:modal.trigger>
                        </x-slot:actions>
                    @endcan

                    @forelse ($this->tokens as $token)
                        <div wire:key="token-{{ $token->id }}" class="flex items-center gap-3 border-b border-border px-5 py-3 last:border-b-0">
                            <div class="min-w-0 flex-1">
                                @can('tokens.manage')
                                    <flux:link :href="route('tokens.show', [$this->project, $token])" wire:navigate class="font-mono text-small">{{ $token->name }}</flux:link>
                                @else
                                    <span class="font-mono text-small">{{ $token->name }}</span>
                                @endcan
                                <div class="text-small text-ink-subtle">
                                    @if ($token->isLocal())
                                        <span data-test="local-token-owner">{{ __('Local, :owner', ['owner' => $token->creator?->name ?? __('unknown')]) }}</span>,
                                    @endif
                                    {{ $token->last_used_at ? __('used :time', ['time' => $token->last_used_at->diffForHumans()]) : __('never used') }}
                                </div>
                            </div>
                            <x-vault.status-badge :status="$token->isRevoked() ? 'revoked' : ($token->isExpired() ? 'expired' : 'active')" />
                        </div>
                    @empty
                        <p class="px-5 py-4 text-small text-ink-muted">{{ __('No server tokens yet. Create one for each server that runs composer install for this project.') }}</p>
                    @endforelse
                </x-vault.project-panel>
            @endcan
        </div>

        <div class="flex min-w-0 flex-col border-border max-lg:border-t lg:border-s">
            @can('logs.view')
                <x-vault.project-panel :title="__('Recent activity')" data-test="activity">
                    <div class="px-5 py-2">
                        @forelse ($this->activity as $event)
                            <div wire:key="activity-{{ $loop->index }}" class="flex items-start gap-2.5 py-2">
                                <span class="mt-1.5 size-2 flex-none rounded-full {{ ['ok' => 'bg-success', 'refused' => 'bg-danger', 'change' => 'bg-accent'][$event['kind']] }}"></span>
                                <div class="flex min-w-0 flex-1 flex-col">
                                    <span class="{{ $event['kind'] === 'change' ? 'font-mono text-small' : '' }}">{{ $event['text'] }}</span>
                                    <span class="text-caption text-ink-subtle" title="{{ $event['at'] }}">{{ $event['at']?->diffForHumans() }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="py-2 text-small text-ink-muted">{{ __('Nothing happened yet.') }}</p>
                        @endforelse
                    </div>

                    <x-slot:footer>
                        <flux:link :href="route('logs.access', ['project' => $this->project->id])" wire:navigate>{{ __('Open in access log') }}</flux:link>
                    </x-slot:footer>
                </x-vault.project-panel>
            @endcan

            @canany(['admins.manage', 'projects.manage'])
                <x-vault.project-panel :title="__('Project access')" :description="__('Owners and Admins see every project. Everyone else only sees the projects you add them to.')" data-test="project-access">
                    @forelse ($this->accessUsers as $accessUser)
                        <div wire:key="access-user-{{ $accessUser->id }}" class="flex items-center gap-3 border-b border-border px-5 py-3">
                            <flux:avatar size="sm" :name="$accessUser->name" :initials="$accessUser->initials()" />
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ $accessUser->name }}</div>
                                <div class="truncate text-small text-ink-subtle">{{ $accessUser->email }}</div>
                            </div>
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="revokeAccess({{ $accessUser->id }})" :aria-label="__('Remove access of :name', ['name' => $accessUser->name])" />
                        </div>
                    @empty
                        <p class="px-5 py-4 text-small text-ink-muted" data-test="access-empty">{{ __('No one else has access to this project yet.') }}</p>
                    @endforelse

                    @if ($this->grantableUsers->isNotEmpty())
                        <form wire:submit="grantAccess" class="flex items-start gap-2 px-5 py-4">
                            <flux:select wire:model="accessUserId" :aria-label="__('User to add')" class="flex-1">
                                <flux:select.option value="">{{ __('Add a user') }}</flux:select.option>
                                @foreach ($this->grantableUsers as $grantable)
                                    <flux:select.option value="{{ $grantable->id }}" wire:key="grantable-{{ $grantable->id }}">{{ $grantable->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:button type="submit" variant="primary">{{ __('Add') }}</flux:button>
                        </form>
                    @endif
                </x-vault.project-panel>
            @endcanany

            @can('projects.manage')
                <x-vault.project-panel :title="__('Project settings')" :description="__('Change the name, the slug and the notes of this project.')" data-test="project-settings">
                    <div class="px-5 py-4">
                        <flux:modal.trigger name="edit-project">
                            <flux:button icon="pencil-square">{{ __('Edit project') }}</flux:button>
                        </flux:modal.trigger>
                    </div>
                </x-vault.project-panel>

                <section class="px-5 py-5">
                    <div class="space-y-3 border border-danger/30 bg-danger-soft p-4">
                        <div>
                            <h2 class="text-heading font-semibold">{{ __('Delete project') }}</h2>
                            <p class="text-small text-ink-subtle">{{ __('The credentials and the server tokens of this project are deleted with it.') }}</p>
                        </div>

                        <flux:modal.trigger name="delete-project">
                            <flux:button variant="danger">{{ __('Delete project') }}</flux:button>
                        </flux:modal.trigger>
                    </div>
                </section>
            @endcan
        </div>
    </x-vault.band>

    @can('projects.manage')
        <x-vault.confirm-modal name="delete-project" :title="__('Delete this project?')" :text="__('This cannot be undone. These are deleted with the project:')" :confirm="$this->project->slug" action="delete" :button="__('Delete project')" model="deleteConfirmation">
            <ul class="mt-2 list-disc ps-5 text-small" data-test="delete-list">
                @foreach ($this->credentials as $credential)
                    <li wire:key="delete-credential-{{ $credential->id }}">{{ __('Credential :name', ['name' => $credential->name]) }} (<span class="font-mono text-caption">{{ $credential->host }}</span>)</li>
                @endforeach
                @foreach ($this->tokens as $token)
                    <li wire:key="delete-token-{{ $token->id }}">{{ __('Server token :name', ['name' => $token->name]) }}</li>
                @endforeach
                @if ($this->credentials->isEmpty() && $this->tokens->isEmpty())
                    <li>{{ __('Nothing else: the project is empty.') }}</li>
                @endif
            </ul>
        </x-vault.confirm-modal>
    @endcan

    @can('projects.manage')
        <flux:modal name="edit-project" class="w-full md:w-[32rem]">
            <form wire:submit="saveDetails" class="space-y-6">
                <x-vault.modal-header icon="pencil-square" :title="__('Edit project')" :text="__('Changes apply at once and are written to the audit log.')" />

                <flux:field>
                    <flux:label>{{ __('Name') }}</flux:label>
                    <flux:input wire:model="name" type="text" required />
                    <flux:error name="name" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Slug') }}</flux:label>
                    <flux:input wire:model.live.debounce.300ms="slug" type="text" required />
                    <flux:error name="slug" />
                </flux:field>

                @if ($this->slugChanged)
                    <flux:callout variant="warning" icon="exclamation-triangle">
                        <flux:callout.heading>{{ __('Changing the slug breaks existing setups') }}</flux:callout.heading>
                        <flux:callout.text>
                            {{ __('Every composer.json that uses the slug :slug has to be updated, or its servers lose access to this project.', ['slug' => $this->project->slug]) }}
                        </flux:callout.text>
                    </flux:callout>
                @endif

                <flux:field>
                    <flux:label>{{ __('Notes') }}</flux:label>
                    <flux:textarea wire:model="notes" rows="4" />
                    <flux:error name="notes" />
                </flux:field>

                <div class="space-y-3 border-t border-border pt-4" data-test="local-access">
                    <flux:switch wire:model.live="localAccessEnabled" :label="__('Local access for developers')" :description="__('Developers make their own local token for this project. It only returns credentials marked as available locally, and it expires after :days days at most.', ['days' => config('vault.local_token_max_days')])" />

                    <flux:field>
                        <flux:label>{{ __('Production addresses') }}</flux:label>
                        <flux:textarea wire:model="productionAddresses" rows="3" placeholder="203.0.113.7&#10;10.0.0.0/8" />
                        <flux:text class="mt-1">{{ __('One IP address or CIDR range per line. A local token is refused from these addresses, so list every server that runs this project. Required when local access is on.') }}</flux:text>
                        <flux:error name="productionAddresses" />
                    </flux:field>
                </div>

                <x-vault.modal-footer>
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </x-vault.modal-footer>
            </form>
        </flux:modal>
    @endcan

    @can('credentials.manage')
        @livewire('pages::credentials.create', ['project' => $this->project->id, 'modal' => true])

        @foreach ($this->credentials as $credential)
            @livewire('pages::credentials.edit', ['project' => $this->project->id, 'credential' => $credential->id], key('credential-modals-'.$credential->id))
        @endforeach
    @endcan

    @can('tokens.manage')
        @livewire('pages::tokens.create', ['project' => $this->project->id, 'modal' => true])
    @endcan

    <flux:modal name="use-in-composer" class="w-full md:w-136">
        <div class="space-y-5" data-test="connect-composer">
            <div class="space-y-1">
                <flux:heading size="lg">{{ __('Connect Composer') }}</flux:heading>
                <flux:text>{{ __('The plugin loads the credentials of this project from the vault on every Composer command. No auth.json is needed.') }}</flux:text>
            </div>

            <div class="space-y-2">
                <flux:text class="text-small">{{ __('1. Once per machine, install the plugin.') }}</flux:text>
                <x-vault.copy-field :value="$this->pluginCommands['plugin']" multiline data-test="plugin-command" />
            </div>

            <div class="space-y-2">
                <flux:text class="text-small">{{ __('2. In the project folder, store a token of this project. The plugin asks for it on the terminal, so it stays out of the shell history.') }}</flux:text>
                <x-vault.copy-field :value="$this->pluginCommands['login']" data-test="login-command" />
            </div>

            <flux:text class="text-small">{{ __('3. Run composer install as usual. Create the token on this page under Server tokens.') }}</flux:text>
        </div>
    </flux:modal>
</section>

<?php

use App\Actions\Vault\DeleteProject;
use App\Actions\Vault\UpdateProject;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\AuditEntry;
use App\Models\Credential;
use App\Models\Project;
use App\Rules\ProjectSlug;
use App\Vault\Navigation\RecentProjects;
use App\Vault\Settings\VaultSettings;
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

    public string $deleteConfirmation = '';

    public function mount(Project $project): void
    {
        $this->projectId = $project->id;
        $this->name = $project->name;
        $this->slug = $project->slug;
        $this->notes = (string) $project->notes;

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
     * The server tokens of this project and nothing else.
     *
     * @return Collection<int, AccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return AccessToken::query()->where('project_id', $this->projectId)->orderBy('name')->get();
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
        return AccessLog::query()->where('project_id', $this->projectId)->latest('created_at')->latest('id')->limit(20)->get();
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

        return AuditEntry::query()->whereIn('subject_id', $ids)->orderByDesc('sequence')->limit(20)->get();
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

    public function appUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public function saveDetails(UpdateProject $updateProject): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', new ProjectSlug, Rule::unique('projects', 'slug')->ignore($this->projectId)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $updateProject->handle($this->project, [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'notes' => $validated['notes'] === '' ? null : $validated['notes'],
        ]);

        unset($this->project);
        session()->flash('flash', __('Project saved.'));
        $this->redirectRoute('projects.show', $this->project, navigate: true);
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

<section class="w-full space-y-6">
    <div class="space-y-4 rounded-panel bg-accent-soft p-6">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('projects.index')" wire:navigate>{{ __('Projects') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $this->project->name }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="min-w-0 space-y-1.5">
                <flux:heading size="xl" level="1">{{ $this->project->name }}</flux:heading>
                @if ($this->project->notes)
                    <flux:text>{{ $this->project->notes }}</flux:text>
                @endif
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:modal.trigger name="use-in-composer">
                    <flux:button icon="code-bracket">{{ __('Use in composer.json') }}</flux:button>
                </flux:modal.trigger>
                @can('credentials.manage')
                    <flux:button variant="primary" icon="plus" :href="route('credentials.create', $this->project)" wire:navigate>{{ __('Add credential') }}</flux:button>
                @endcan
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-6">
            <x-vault.copy-field :value="$this->project->slug" data-test="project-slug" />
            <span class="text-ink-muted" data-test="project-counts">
                {{ trans_choice(':count credential|:count credentials', $this->project->credentials_count) }},
                {{ trans_choice(':count server token|:count server tokens', $this->project->access_tokens_count) }},
                @if ($this->lastFetch)
                    {{ __('last fetch :time', ['time' => $this->lastFetch->diffForHumans()]) }}
                @else
                    {{ __('never fetched') }}
                @endif
            </span>
        </div>
    </div>

    <div class="flex flex-wrap items-start gap-6">
        <div class="flex min-w-0 flex-[2_1_560px] flex-col gap-6">
            @can('credentials.view')
                <section class="overflow-hidden rounded-panel border border-border bg-surface shadow-sm" data-test="credentials">
                    <div class="flex items-center justify-between gap-3 border-b border-border p-4">
                        <flux:heading size="lg" level="2">{{ __('Credentials') }}</flux:heading>
                    </div>

                    @forelse ($this->credentials as $credential)
                        <x-vault.credential-row wire:key="credential-{{ $credential->id }}" :credential="$credential" :project="$this->project" :can-manage="auth()->user()->can('credentials.manage')" :rotation-days="$this->rotationDays()" />
                    @empty
                        <x-vault.empty-state data-test="credentials-empty" class="m-4" icon="key" :title="__('No credentials yet')" :text="__('A credential is a key for a host such as repo.magento.com. Servers that use a token of this project receive it.')">
                            @can('credentials.manage')
                                <flux:button variant="primary" icon="plus" :href="route('credentials.create', $this->project)" wire:navigate>{{ __('Add credential') }}</flux:button>
                            @endcan
                        </x-vault.empty-state>
                    @endforelse

                    <div class="px-4 py-3 text-small text-ink-subtle">{{ __('Secrets are never shown after saving. Open a credential to replace its secret, move it or copy it to another project.') }}</div>
                </section>
            @endcan

            @can('projects.manage')
                <form wire:submit="saveDetails" class="rounded-panel border border-border bg-surface shadow-sm">
                    <div class="border-b border-border p-4">
                        <flux:heading size="lg" level="2">{{ __('Project settings') }}</flux:heading>
                    </div>

                    <div class="space-y-5 p-5">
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
                    </div>

                    <div class="flex justify-end rounded-b-panel border-t border-border bg-surface-sunken px-5 py-3">
                        <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                    </div>
                </form>
            @endcan
        </div>

        <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-6">
            @can('tokens.view')
                <section class="rounded-panel border border-border bg-surface shadow-sm" data-test="tokens">
                    <div class="flex items-center justify-between gap-3 border-b border-border p-4">
                        <flux:heading size="lg" level="2">{{ __('Server tokens') }}</flux:heading>
                        @can('tokens.manage')
                            <flux:link :href="route('tokens.create', $this->project)" wire:navigate class="text-small">{{ __('New server token') }}</flux:link>
                        @endcan
                    </div>

                    @forelse ($this->tokens as $token)
                        <div wire:key="token-{{ $token->id }}" class="flex items-center gap-3 border-b border-border px-4 py-3 last:border-b-0">
                            <div class="min-w-0 flex-1">
                                @can('tokens.manage')
                                    <flux:link :href="route('tokens.show', [$this->project, $token])" wire:navigate class="font-mono text-small">{{ $token->name }}</flux:link>
                                @else
                                    <span class="font-mono text-small">{{ $token->name }}</span>
                                @endcan
                                <div class="text-small text-ink-subtle">{{ $token->last_used_at ? __('used :time', ['time' => $token->last_used_at->diffForHumans()]) : __('never used') }}</div>
                            </div>
                            <x-vault.status-badge :status="$token->isRevoked() ? 'revoked' : ($token->isExpired() ? 'expired' : 'active')" />
                        </div>
                    @empty
                        <flux:text class="p-4">{{ __('No server token can fetch this project yet.') }}</flux:text>
                    @endforelse
                </section>
            @endcan

            @can('logs.view')
                <section class="rounded-panel border border-border bg-surface shadow-sm" data-test="activity">
                    <div class="border-b border-border p-4">
                        <flux:heading size="lg" level="2">{{ __('Recent activity') }}</flux:heading>
                    </div>

                    <div class="space-y-1 px-4 py-3">
                        <flux:heading level="3">{{ __('Recent fetches') }}</flux:heading>
                        @forelse ($this->recentAccess as $log)
                            <div wire:key="access-{{ $log->id }}" class="flex items-start gap-2.5 py-1 text-small">
                                <span class="mt-1.5 size-2 flex-none rounded-full {{ $log->result->value === 'ok' ? 'bg-success' : 'bg-danger' }}"></span>
                                <span class="min-w-0 flex-1 font-mono text-caption">{{ $log->result->value }}, {{ $log->ip }}</span>
                                <span class="text-ink-subtle" title="{{ $log->created_at }}">{{ $log->created_at?->diffForHumans() }}</span>
                            </div>
                        @empty
                            <flux:text>{{ __('Nothing was fetched yet.') }}</flux:text>
                        @endforelse
                    </div>

                    <div class="space-y-1 border-t border-border px-4 py-3">
                        <flux:heading level="3">{{ __('Recent changes') }}</flux:heading>
                        @forelse ($this->recentChanges as $entry)
                            <div wire:key="change-{{ $entry->sequence }}" class="flex items-start gap-2.5 py-1 text-small">
                                <span class="mt-1.5 size-2 flex-none rounded-full bg-accent"></span>
                                <span class="min-w-0 flex-1 font-mono text-caption">{{ $entry->event }}</span>
                                <span class="text-ink-subtle" title="{{ $entry->created_at }}">{{ $entry->created_at?->diffForHumans() }}</span>
                            </div>
                        @empty
                            <flux:text>{{ __('No change yet.') }}</flux:text>
                        @endforelse
                    </div>
                </section>
            @endcan

            @can('projects.manage')
                <div class="space-y-3 rounded-panel border border-danger/30 bg-surface p-5">
                    <flux:heading size="lg" level="2">{{ __('Delete project') }}</flux:heading>
                    <flux:text>{{ __('The credentials and the server tokens of this project are deleted with it.') }}</flux:text>

                    <flux:modal.trigger name="delete-project">
                        <flux:button variant="danger">{{ __('Delete project') }}</flux:button>
                    </flux:modal.trigger>
                </div>
            @endcan
        </div>
    </div>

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

    <flux:modal name="use-in-composer" class="min-w-[22rem] max-w-xl">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Use in composer.json') }}</flux:heading>
            <flux:text>{{ __('Give the server a token of this project in COMPOSER_VAULT_TOKEN, then fetch the credentials:') }}</flux:text>
            <pre class="overflow-x-auto rounded-card bg-surface-hover p-3 font-mono text-xs" data-test="curl-line">export COMPOSER_AUTH=$(curl -fsS -H "Authorization: Bearer $COMPOSER_VAULT_TOKEN" {{ $this->appUrl() }}/api/v1/projects/{{ $this->project->slug }}/composer-auth)</pre>
        </div>
    </flux:modal>
</section>

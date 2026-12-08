<?php

use App\Actions\Vault\IssueLocalToken;
use App\Actions\Vault\RevokeLocalToken;
use App\Enums\AccessTokenKind;
use App\Exceptions\Vault\LocalAccessException;
use App\Models\AccessToken;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Local tokens')] class extends Component {
    public string $projectId = '';

    public string $name = '';

    public int $days = 30;

    /** The plain token. It only exists here until the one-time modal is closed. */
    #[Locked]
    public ?string $plainToken = null;

    #[Locked]
    public ?string $issuedProjectId = null;

    /**
     * The projects the developer may open and that allow local access.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->where('local_access_enabled', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * The local tokens of the developer, newest first.
     *
     * @return Collection<int, AccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return AccessToken::query()
            ->with('project:id,name,slug')
            ->where('kind', AccessTokenKind::Local->value)
            ->where('created_by', auth()->id())
            ->latest()
            ->get();
    }

    /**
     * The lifetimes a developer can pick, in days, up to the maximum of the vault.
     *
     * @return list<int>
     */
    #[Computed]
    public function lifetimes(): array
    {
        $max = (int) config('vault.local_token_max_days');

        return array_values(array_unique(array_filter([7, 14, $max], fn (int $days): bool => $days >= 1 && $days <= $max)));
    }

    /**
     * The commands that connect Composer, for the project of the new token.
     *
     * @return array{plugin: string, login: string}|null
     */
    #[Computed]
    public function commands(): ?array
    {
        $project = $this->issuedProjectId === null ? null : Project::query()->find($this->issuedProjectId);

        if ($project === null) {
            return null;
        }

        $package = (string) config('vault.plugin_package');

        return [
            'plugin' => "composer global config allow-plugins.{$package} true\ncomposer global require {$package}",
            'login' => 'composer vault:login --project '.$project->slug.' --url '.rtrim(url('/'), '/'),
        ];
    }

    public function save(IssueLocalToken $issueLocalToken): void
    {
        $this->validate([
            'projectId' => ['required', 'string'],
            'name' => ['required', 'string', 'max:100'],
            'days' => ['required', 'integer', 'in:'.implode(',', $this->lifetimes)],
        ], attributes: ['projectId' => __('project')]);

        $project = $this->projects->firstWhere('id', $this->projectId);

        if ($project === null) {
            $this->addError('projectId', __('Choose a project that allows local access.'));

            return;
        }

        try {
            $issued = $issueLocalToken->handle($project, $this->name, $this->days, auth()->user());
        } catch (AuthorizationException|LocalAccessException) {
            $this->addError('projectId', __('You cannot make a local token for this project.'));

            return;
        }

        $this->plainToken = $issued->plainToken;
        $this->issuedProjectId = $project->id;
        $this->name = '';

        unset($this->tokens);

        Flux::modal('one-time-secret')->show();
    }

    /**
     * Forget the plain token.
     */
    public function closeTokenModal(): void
    {
        $this->plainToken = null;

        Flux::modal('one-time-secret')->close();
    }

    public function revoke(RevokeLocalToken $revokeLocalToken, string $tokenId): void
    {
        $token = AccessToken::query()->where('created_by', auth()->id())->findOrFail($tokenId);

        $revokeLocalToken->handle($token, auth()->user());

        unset($this->tokens);

        session()->flash('flash', __('Token revoked.'));
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Local tokens')" :description="__('A local token is your own token for your own machine. It never works from a production address, and it stops working after :days days.', ['days' => config('vault.local_token_max_days')])" />

    <x-vault.band class="grid p-0! lg:grid-cols-[minmax(0,1fr)_380px]">
        <div class="min-w-0">
            <div class="border-b border-border px-6 py-4 sm:px-10">
                <h2 class="text-heading font-semibold">{{ __('Your tokens') }}</h2>
            </div>

            @forelse ($this->tokens as $token)
                <div wire:key="local-token-{{ $token->id }}" class="flex items-center gap-3 border-b border-border px-6 py-3 last:border-b-0 sm:px-10" data-test="local-token">
                    <div class="min-w-0 flex-1">
                        <div class="font-mono text-small">{{ $token->name }}</div>
                        <div class="text-small text-ink-subtle">
                            {{ $token->project->name }},
                            {{ __('expires :time', ['time' => $token->expires_at?->diffForHumans()]) }},
                            {{ $token->last_used_at ? __('used :time', ['time' => $token->last_used_at->diffForHumans()]) : __('never used') }}
                        </div>
                    </div>
                    <x-vault.status-badge :status="$token->isRevoked() ? 'revoked' : ($token->isExpired() ? 'expired' : 'active')" />
                    @if ($token->isActive())
                        <flux:button size="sm" variant="ghost" wire:click="revoke('{{ $token->id }}')" wire:confirm="{{ __('Revoke this token?') }}">{{ __('Revoke') }}</flux:button>
                    @endif
                </div>
            @empty
                <x-vault.empty-state data-test="local-tokens-empty" icon="key" :title="__('No local tokens yet')" :text="__('Make a token for a project to use its credentials on your own machine.')" />
            @endforelse
        </div>

        <div class="flex min-w-0 flex-col border-border max-lg:border-t lg:border-s">
            <form wire:submit="save" class="space-y-5 px-6 py-6" data-test="local-token-form">
                <h2 class="text-heading font-semibold">{{ __('New local token') }}</h2>

                @if ($this->projects->isEmpty())
                    <flux:text>{{ __('None of your projects allows local access yet. Ask an admin to switch it on in the project settings.') }}</flux:text>
                @else
                    <flux:field>
                        <flux:label>{{ __('Project') }}</flux:label>
                        <flux:select wire:model="projectId" :placeholder="__('Choose a project')">
                            @foreach ($this->projects as $project)
                                <flux:select.option value="{{ $project->id }}">{{ $project->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="projectId" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Name') }}</flux:label>
                        <flux:input wire:model="name" type="text" placeholder="laptop" required />
                        <flux:error name="name" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Lifetime') }}</flux:label>
                        <flux:select wire:model="days">
                            @foreach ($this->lifetimes as $lifetime)
                                <flux:select.option value="{{ $lifetime }}">{{ trans_choice(':count day|:count days', $lifetime) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="days" />
                    </flux:field>

                    <flux:button type="submit" variant="primary">{{ __('Create token') }}</flux:button>
                @endif
            </form>
        </div>
    </x-vault.band>

    @if ($plainToken)
        <x-one-time-secret
            :value="$plainToken"
            :title="__('Your new local token')"
            :note="__('It is shown once. Paste it when the vault:login command asks for it.')"
            :close-label="__('I have stored the token')"
        />
    @endif

    @if ($this->commands)
        <x-vault.band class="p-0!" data-test="local-connect">
            <div class="border-b border-border px-6 py-4 sm:px-10">
                <h2 class="text-heading font-semibold">{{ __('Connect Composer') }}</h2>
            </div>

            <div class="space-y-5 px-6 py-6 sm:px-10">
                <div class="space-y-2">
                    <flux:text class="text-small">{{ __('1. Once per machine, install the plugin.') }}</flux:text>
                    <x-vault.copy-field :value="$this->commands['plugin']" multiline data-test="plugin-command" />
                </div>

                <div class="space-y-2">
                    <flux:text class="text-small">{{ __('2. In the project folder, store the token. The plugin asks for it on the terminal.') }}</flux:text>
                    <x-vault.copy-field :value="$this->commands['login']" data-test="login-command" />
                </div>
            </div>
        </x-vault.band>
    @endif
</section>

<?php

use App\Actions\Vault\RevokeLocalToken;
use App\Enums\AccessTokenKind;
use App\Exceptions\Vault\LocalAccessException;
use App\Models\AccessToken;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Local sessions')] class extends Component {
    public string $projectId = '';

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
     * The local sessions of the developer, newest first. A session is a local token that a machine got through the
     * device login.
     *
     * @return Collection<int, AccessToken>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return AccessToken::query()
            ->with('project:id,name,slug')
            ->where('kind', AccessTokenKind::Local->value)
            ->where('created_by', auth()->id())
            ->latest()
            ->get();
    }

    /**
     * The commands that log a machine in, for the chosen project.
     *
     * @return array{plugin: string, login: string}|null
     */
    #[Computed]
    public function commands(): ?array
    {
        $project = $this->projects->firstWhere('id', $this->projectId);

        if ($project === null) {
            return null;
        }

        $package = (string) config('vault.plugin_package');

        return [
            'plugin' => "composer global config allow-plugins.{$package} true\ncomposer global require {$package}",
            'login' => 'composer vault:login --project '.$project->slug.' --url '.rtrim(url('/'), '/'),
        ];
    }

    public function logout(RevokeLocalToken $revokeLocalToken, string $tokenId): void
    {
        $token = AccessToken::query()->where('created_by', auth()->id())->findOrFail($tokenId);

        try {
            $revokeLocalToken->handle($token, auth()->user());
        } catch (LocalAccessException) {
            abort(404);
        }

        unset($this->sessions);

        session()->flash('flash', __('Session logged out.'));
    }

    public function logoutAll(RevokeLocalToken $revokeLocalToken): void
    {
        foreach ($this->sessions->filter(fn (AccessToken $token): bool => $token->isActive()) as $token) {
            $revokeLocalToken->handle($token, auth()->user());
        }

        unset($this->sessions);

        session()->flash('flash', __('All sessions logged out.'));
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Local sessions')" :description="__('A machine logs in once and gets a session of :days days, then it has to log in again. A session never works from a production address.', ['days' => config('vault.local_token_max_days')])" />

    <x-vault.band class="grid p-0! lg:grid-cols-[minmax(0,1fr)_420px]">
        <div class="min-w-0">
            <div class="flex items-center justify-between gap-3 border-b border-border px-6 py-4 sm:px-10">
                <h2 class="text-heading font-semibold">{{ __('Your sessions') }}</h2>
                @if ($this->sessions->contains(fn ($session) => $session->isActive()))
                    <flux:button size="sm" variant="ghost" wire:click="logoutAll" wire:confirm="{{ __('Log out every session of yours?') }}" data-test="logout-all">{{ __('Log out all') }}</flux:button>
                @endif
            </div>

            @forelse ($this->sessions as $session)
                <div wire:key="local-session-{{ $session->id }}" class="flex items-center gap-3 border-b border-border px-6 py-3 last:border-b-0 sm:px-10" data-test="local-session">
                    <div class="min-w-0 flex-1">
                        <div class="font-mono text-small">{{ $session->name }}</div>
                        <div class="text-small text-ink-subtle">
                            {{ $session->project->name }},
                            {{ $session->isActive() ? __('log in again :time', ['time' => $session->expires_at?->diffForHumans()]) : __('ended :time', ['time' => ($session->revoked_at ?? $session->expires_at)?->diffForHumans()]) }},
                            {{ $session->last_used_at ? __('used :time', ['time' => $session->last_used_at->diffForHumans()]).($session->last_used_ip ? ' ('.$session->last_used_ip.')' : '') : __('never used') }}
                        </div>
                    </div>
                    <x-vault.status-badge :status="$session->isRevoked() ? 'revoked' : ($session->isExpired() ? 'expired' : 'active')" />
                    @if ($session->isActive())
                        <flux:button size="sm" variant="ghost" wire:click="logout('{{ $session->id }}')" wire:confirm="{{ __('Log this session out?') }}">{{ __('Log out') }}</flux:button>
                    @endif
                </div>
            @empty
                <x-vault.empty-state data-test="local-sessions-empty" icon="key" :title="__('No sessions yet')" :text="__('Log in on your machine with the commands on the right. The session shows up here.')" />
            @endforelse
        </div>

        <div class="flex min-w-0 flex-col border-border max-lg:border-t lg:border-s">
            <div class="space-y-5 px-6 py-6" data-test="local-login">
                <h2 class="text-heading font-semibold">{{ __('Log in a machine') }}</h2>

                @if ($this->projects->isEmpty())
                    <flux:text>{{ __('None of your projects allows local access yet. Ask an admin to switch it on in the project settings.') }}</flux:text>
                @else
                    <flux:field>
                        <flux:label>{{ __('Project') }}</flux:label>
                        <flux:select wire:model.live="projectId" :placeholder="__('Choose a project')">
                            @foreach ($this->projects as $project)
                                <flux:select.option value="{{ $project->id }}">{{ $project->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>

                    @if ($this->commands)
                        <div class="space-y-2">
                            <flux:text class="text-small">{{ __('1. Once per machine, install the plugin.') }}</flux:text>
                            <x-vault.copy-field :value="$this->commands['plugin']" multiline data-test="plugin-command" />
                        </div>

                        <div class="space-y-2">
                            <flux:text class="text-small">{{ __('2. In the project folder, log in. The command shows a code and opens this site, where you approve it.') }}</flux:text>
                            <x-vault.copy-field :value="$this->commands['login']" data-test="login-command" />
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </x-vault.band>
</section>

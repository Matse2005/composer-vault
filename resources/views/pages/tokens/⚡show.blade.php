<?php

use App\Actions\Vault\DeleteAccessToken;
use App\Actions\Vault\RegenerateAccessToken;
use App\Actions\Vault\RevokeAccessToken;
use App\Actions\Vault\UpdateAccessToken;
use App\Livewire\Concerns\HasTokenForm;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Token')] class extends Component {
    use HasTokenForm;

    #[Locked]
    public string $tokenId = '';

    /** The plain token of a regeneration. It only exists here until the one-time modal is closed. */
    #[Locked]
    public ?string $plainToken = null;

    public function mount(Project $project, AccessToken $accessToken): void
    {
        abort_unless(auth()->user()?->canAccessProject($project), 404);

        $this->tokenId = $accessToken->id;
        $this->name = $accessToken->name;
        $this->allowedIps = $this->allowlistText($accessToken->allowed_ips);
        $this->expiresOn = $accessToken->expires_at?->toDateString() ?? '';
    }

    #[Computed]
    public function token(): AccessToken
    {
        return AccessToken::query()->with('project')->findOrFail($this->tokenId);
    }

    /**
     * @return Collection<int, AccessLog>
     */
    #[Computed]
    public function recentLogs(): Collection
    {
        return AccessLog::query()
            ->with('project:id,slug')
            ->where('access_token_id', $this->tokenId)
            ->latest('created_at')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    /**
     * The requests of this token in the last 24 hours, split in successful and refused ones.
     *
     * @return array{ok: int, refused: int}
     */
    #[Computed]
    public function requestCounts(): array
    {
        $since = now()->subDay();
        $ok = AccessLog::query()->where('access_token_id', $this->tokenId)->where('created_at', '>=', $since)->where('result', 'ok')->count();
        $all = AccessLog::query()->where('access_token_id', $this->tokenId)->where('created_at', '>=', $since)->count();

        return ['ok' => $ok, 'refused' => $all - $ok];
    }

    public function save(UpdateAccessToken $updateAccessToken): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->token->project), 403);

        $validated = $this->validateTokenForm($this->token->expires_at);

        $updateAccessToken->handle(
            $this->token,
            $validated['name'],
            $validated['allowedIps'],
            $validated['expiresAt'],
        );

        session()->flash('flash', __('Token saved.'));

        $this->redirectRoute('tokens.show', [$this->token->project_id, $this->token], navigate: true);
    }

    public function regenerate(RegenerateAccessToken $regenerateAccessToken): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->token->project), 403);

        if ($this->token->isRevoked()) {
            $this->addError('token', __('A revoked token cannot be regenerated. Issue a new token instead.'));

            return;
        }

        try {
            $this->plainToken = $regenerateAccessToken->handle($this->token)->plainToken;
        } catch (\App\Exceptions\Vault\TokenPolicyException $exception) {
            $this->addError('token', $exception->getMessage().' '.__('Change the expiry of this token first.'));
            Flux::modals()->close();

            return;
        }

        unset($this->token);
        Flux::modal('one-time-secret')->show();
    }

    /**
     * Forget the regenerated plain token. The next render of the page no longer contains it.
     */
    public function closeTokenModal(): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->token->project), 403);

        $this->plainToken = null;
    }

    public function revoke(RevokeAccessToken $revokeAccessToken): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->token->project), 403);

        $revokeAccessToken->handle($this->token);

        unset($this->token);
        session()->flash('flash', __('Token revoked.'));

        $this->redirectRoute('tokens.show', [$this->token->project_id, $this->token], navigate: true);
    }

    public function delete(DeleteAccessToken $deleteAccessToken): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->token->project), 403);

        $projectId = $this->token->project_id;

        $deleteAccessToken->handle($this->token);

        session()->flash('flash', __('Token deleted.'));

        $this->redirectRoute('projects.show', $projectId, navigate: true);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="space-y-3">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('projects.index')" wire:navigate>{{ __('Projects') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item :href="route('projects.show', $this->token->project)" wire:navigate>{{ $this->token->project->slug }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ __('Server tokens') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="font-mono text-title font-semibold">{{ $this->token->name }}</h1>
                    <x-vault.status-badge :status="$this->token->isRevoked() ? 'revoked' : ($this->token->isExpired() ? 'expired' : 'active')" />
                </div>
                <flux:text>
                    {{ __('Server token for :project.', ['project' => $this->token->project->name]) }}
                    {{ __('Prefix') }} <span class="font-mono text-xs">cv_{{ $this->token->token_prefix }}...</span>
                </flux:text>
                <flux:error name="token" />
            </div>

            <div class="flex flex-wrap gap-2">
                @unless ($this->token->isRevoked())
                    <flux:modal.trigger name="regenerate-token">
                        <flux:button>{{ __('Regenerate') }}</flux:button>
                    </flux:modal.trigger>

                    <flux:modal.trigger name="revoke-token">
                        <flux:button class="border-danger text-danger">{{ __('Revoke') }}</flux:button>
                    </flux:modal.trigger>
                @endunless

                @if ($this->token->isRevoked() || $this->token->isExpired())
                    <flux:dropdown align="end">
                        <flux:button icon="ellipsis-horizontal" :aria-label="__('More actions')" />
                        <flux:menu>
                            <flux:modal.trigger name="delete-token">
                                <flux:menu.item icon="trash" variant="danger">{{ __('Delete') }}</flux:menu.item>
                            </flux:modal.trigger>
                        </flux:menu>
                    </flux:dropdown>
                @endif
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-start gap-6">
        <form wire:submit="save" class="min-w-0 flex-[2_1_480px] rounded-panel border border-border bg-surface shadow-panel" data-test="token-settings">
            <div class="border-b border-border px-4 py-3.5">
                <h2 class="text-heading font-semibold">{{ __('Settings') }}</h2>
            </div>

            <div class="space-y-5 p-5">
                <x-token-fields />
            </div>

            <div class="flex justify-end rounded-b-panel border-t border-border bg-surface-sunken px-5 py-3">
                <flux:button type="submit" variant="primary">{{ __('Save changes') }}</flux:button>
            </div>
        </form>

        <x-vault.project-panel :title="__('Details')" class="min-w-0 flex-[1_1_300px]" data-test="token-details">
            <dl class="divide-y divide-border text-small">
                <div class="flex items-baseline justify-between gap-4 px-4 py-3">
                    <dt class="text-ink-subtle">{{ __('Created') }}</dt>
                    <dd title="{{ $this->token->created_at }}">
                        {{ $this->token->created_at?->diffForHumans() }}@if ($this->token->creator), {{ __('by :name', ['name' => $this->token->creator->name]) }}@endif
                    </dd>
                </div>
                <div class="flex items-baseline justify-between gap-4 px-4 py-3">
                    <dt class="text-ink-subtle">{{ __('Last used') }}</dt>
                    <dd>{{ $this->token->last_used_at ? $this->token->last_used_at->diffForHumans() : __('Never used') }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4 px-4 py-3">
                    <dt class="text-ink-subtle">{{ __('Last IP') }}</dt>
                    <dd class="font-mono">{{ $this->token->last_used_ip ?? '-' }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4 px-4 py-3">
                    <dt class="text-ink-subtle">{{ __('Requests in 24 hours') }}</dt>
                    <dd>{{ __(':ok successful, :refused refused', ['ok' => $this->requestCounts['ok'], 'refused' => $this->requestCounts['refused']]) }}</dd>
                </div>
            </dl>
        </x-vault.project-panel>
    </div>

    <section class="rounded-panel border border-border bg-surface shadow-panel" data-test="token-requests">
        <div class="flex items-center justify-between gap-3 border-b border-border p-4">
            <flux:heading size="lg" level="2">{{ __('Recent requests') }}</flux:heading>
            @can('logs.view')
                <flux:link :href="route('logs.access', ['token' => $this->token->id])" wire:navigate class="text-small">{{ __('Open in access log') }}</flux:link>
            @endcan
        </div>

        @if ($this->recentLogs->isEmpty())
            <flux:text class="p-4">{{ __('This token has not been used yet.') }}</flux:text>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-start text-sm [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-4 [&_td]:py-3 [&_thead]:bg-surface-sunken">
                    <thead class="bg-surface-sunken text-ink-muted">
                        <tr>
                            <th class="px-4 py-2 text-start font-medium">{{ __('Time') }}</th>
                            <th class="px-4 py-2 text-start font-medium">{{ __('Result') }}</th>
                            <th class="px-4 py-2 text-start font-medium">{{ __('Project') }}</th>
                            <th class="px-4 py-2 text-start font-medium">{{ __('IP') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($this->recentLogs as $log)
                            <tr wire:key="log-{{ $log->id }}">
                                <td class="px-4 py-2" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $log->result->value }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $log->project?->slug ?? $log->requested_slug ?? '-' }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $log->ip }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <flux:modal name="regenerate-token" class="w-full md:w-[28rem]">
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Regenerate :name?', ['name' => $this->token->name]) }}</flux:heading>
                <flux:text>{{ __('The old value stops working at once. Servers need the new value in their .env. Project, allowed addresses and expiry stay.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button wire:click="regenerate" variant="primary">{{ __('Regenerate token') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="revoke-token" class="w-full md:w-[28rem]">
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Revoke :name?', ['name' => $this->token->name]) }}</flux:heading>
                <flux:text>{{ __('The token stops working on its next request, so servers using it lose access. A revoked token cannot be restored.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button wire:click="revoke" variant="danger">{{ __('Revoke token') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="delete-token" class="w-full md:w-[28rem]">
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Delete :name?', ['name' => $this->token->name]) }}</flux:heading>
                <flux:text>{{ __('Removes the token and keeps its rows in the access log. This cannot be undone.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button wire:click="delete" variant="danger">{{ __('Delete token') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    @if ($plainToken)
        <x-one-time-secret
            :value="$plainToken"
            :line="'COMPOSER_VAULT_TOKEN='.$plainToken"
            :title="__('Server token for :name regenerated', ['name' => $this->token->name])"
            :note="__('This token only gives access to :project. This token is shown once. Store it now.', ['project' => $this->token->project->name])"
            :close-label="__('I have stored the token')"
        />
    @endif
</section>

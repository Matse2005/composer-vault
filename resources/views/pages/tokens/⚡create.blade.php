<?php

use App\Actions\Vault\IssueAccessToken;
use App\Livewire\Concerns\HasTokenForm;
use App\Models\Project;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New token')] class extends Component {
    use HasTokenForm;

    /** The plain token. It only exists here until the one-time modal is closed. */
    #[Locked]
    public ?string $plainToken = null;

    #[Locked]
    public ?string $tokenId = null;

    #[Locked]
    public string $projectId = '';

    /**
     * True when the form is a modal on the project page instead of a page of its own.
     */
    public bool $modal = false;

    public function mount(Project $project): void
    {
        abort_unless(auth()->user()?->canAccessProject($project), 404);

        $this->projectId = $project->id;
    }

    public function project(): Project
    {
        return Project::query()->findOrFail($this->projectId);
    }

    public function save(IssueAccessToken $issueAccessToken): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->project()), 403);

        $validated = $this->validateTokenForm();

        $issued = $issueAccessToken->handle(
            $this->project(),
            $validated['name'],
            $validated['allowedIps'],
            $validated['expiresAt'],
            auth()->user(),
        );

        $this->plainToken = $issued->plainToken;
        $this->tokenId = $issued->token->id;

        if ($this->modal) {
            Flux::modal('create-token')->close();
        }

        Flux::modal('one-time-secret')->show();
    }

    /**
     * Forget the plain token and go to the token.
     */
    public function closeTokenModal(): void
    {
        abort_unless(auth()->user()?->can('tokens.manage') && auth()->user()->canAccessProject($this->project()), 403);

        $tokenId = $this->tokenId;

        $this->plainToken = null;
        $this->tokenId = null;

        session()->flash('flash', __('Token created.'));

        if ($this->modal) {
            $this->redirectRoute('projects.show', $this->projectId, navigate: true);

            return;
        }

        $this->redirectRoute('tokens.show', [$this->projectId, $tokenId], navigate: true);
    }
}; ?>

<div>
@if ($modal)
    <div>
        <flux:modal name="create-token" class="w-full md:w-[32rem]">
            <form wire:submit="save" class="space-y-6">
                <div class="space-y-1">
                    <flux:heading size="lg">{{ __('New server token for :project', ['project' => $this->project()->name]) }}</flux:heading>
                    <flux:text>{{ __('The token can fetch the credentials of this project only. A server that deploys two projects needs two tokens.') }}</flux:text>
                </div>

                <x-token-fields />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Create token') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        @if ($plainToken)
            <x-one-time-secret
                :value="$plainToken"
                :line="'COMPOSER_VAULT_TOKEN='.$plainToken"
                :title="__('Server token created')"
                :note="__('This token only gives access to :project. It is shown once. Store it now.', ['project' => $this->project()->name])"
                :close-label="__('I have stored the token')"
            />
        @endif
    </div>
@else
    <section class="w-full">
        <x-vault.page-header :title="__('New server token')" :description="__('The token can fetch the credentials of :project only. A server that deploys two projects needs two tokens.', ['project' => $this->project()->name])">
            <x-slot:breadcrumbs>
                <flux:link :href="route('projects.show', $this->project())" wire:navigate class="text-small">{{ $this->project()->name }}</flux:link>
            </x-slot:breadcrumbs>
        </x-vault.page-header>

        <x-vault.band class="p-0!">
            <form wire:submit="save" class="max-w-2xl space-y-6 px-6 py-8 sm:px-10">
                <x-token-fields />

                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary">{{ __('Create token') }}</flux:button>
                    <flux:button variant="ghost" :href="route('projects.show', $this->project())" wire:navigate>{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        </x-vault.band>

        @if ($plainToken)
            <x-one-time-secret
                :value="$plainToken"
                :line="'COMPOSER_VAULT_TOKEN='.$plainToken"
                :title="__('Your new token')"
            />
        @endif
    </section>
@endif
</div>

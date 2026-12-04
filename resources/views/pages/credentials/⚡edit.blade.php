<?php

use App\Actions\Vault\DeleteCredential;
use App\Actions\Vault\MoveCredential;
use App\Actions\Vault\UpdateCredential;
use App\Enums\CredentialType;
use App\Exceptions\Vault\HostConflictException;
use App\Livewire\Concerns\HasCredentialForm;
use App\Models\Credential;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Credential')] class extends Component {
    use HasCredentialForm;

    #[Locked]
    public string $credentialId = '';

    public string $targetProjectId = '';

    /**
     * True when the component is the set of modals of one credential row on the project page instead of a page.
     */
    public bool $modal = false;

    public function mount(Project $project, Credential $credential): void
    {
        abort_unless(auth()->user()?->canAccessProject($project), 404);

        $this->credentialId = $credential->id;
        $this->name = $credential->name;
        $this->type = $credential->type->value;
        $this->host = $credential->host;
        $this->username = (string) $credential->username;
        $this->notes = (string) $credential->notes;
    }

    #[Computed]
    public function credential(): Credential
    {
        return Credential::query()->with('project')->findOrFail($this->credentialId);
    }

    /**
     * The other projects the credential can move to.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function otherProjects(): Collection
    {
        return Project::query()->whereKeyNot($this->credential->project_id)->orderBy('name')->get(['id', 'name', 'slug']);
    }

    /**
     * The names of the modals of this credential, unique on a page that lists several credentials.
     */
    public function modalName(string $modal): string
    {
        return $modal.'-credential-'.$this->credentialId;
    }

    /**
     * Replace the edit modal with the delete confirmation.
     */
    public function confirmDelete(): void
    {
        abort_unless(auth()->user()?->can('credentials.manage') && auth()->user()->canAccessProject($this->credential->project), 403);

        Flux::modal($this->modalName('edit'))->close();
        Flux::modal($this->modalName('delete'))->show();
    }

    public function save(UpdateCredential $updateCredential): void
    {
        abort_unless(auth()->user()?->can('credentials.manage') && auth()->user()->canAccessProject($this->credential->project), 403);

        $validated = $this->validateCredentialForm(secretRequired: false);
        $newSecret = ($validated['secret'] ?? '') === '' ? null : $validated['secret'];

        try {
            $updateCredential->handle($this->credential, $this->credentialAttributes($validated), $newSecret);
        } catch (HostConflictException $exception) {
            $this->addError('host', $this->hostConflictMessage($exception));

            return;
        }

        session()->flash('flash', __('Credential saved.'));

        if ($this->modal) {
            $this->redirectRoute('projects.show', $this->credential->project_id, navigate: true);

            return;
        }

        $this->redirectRoute('credentials.edit', [$this->credential->project_id, $this->credential], navigate: true);
    }

    public function move(MoveCredential $moveCredential): void
    {
        abort_unless(auth()->user()?->can('credentials.manage') && auth()->user()->canAccessProject($this->credential->project), 403);

        $this->validate(['targetProjectId' => ['required', 'string', 'exists:projects,id']]);

        try {
            $moveCredential->handle($this->credential, Project::query()->findOrFail($this->targetProjectId));
        } catch (HostConflictException $exception) {
            $this->addError('targetProjectId', $this->hostConflictMessage($exception));

            return;
        }

        session()->flash('flash', __('Credential moved.'));

        $this->redirectRoute('projects.show', $this->targetProjectId, navigate: true);
    }

    public function delete(DeleteCredential $deleteCredential): void
    {
        abort_unless(auth()->user()?->can('credentials.manage') && auth()->user()->canAccessProject($this->credential->project), 403);

        $projectId = $this->credential->project_id;

        $deleteCredential->handle($this->credential);

        session()->flash('flash', __('Credential deleted.'));

        $this->redirectRoute('projects.show', $projectId, navigate: true);
    }
}; ?>

<div>
@if ($modal)
    <div>
        <flux:modal :name="$this->modalName('edit')" class="w-full md:w-[34rem]">
            <form wire:submit="save" class="space-y-6" data-test="credential-edit-form">
                <div class="space-y-1">
                    <flux:heading size="lg">{{ __('Edit :name', ['name' => $this->credential->name]) }}</flux:heading>
                    <flux:text>
                        {{ __('Secret last changed') }}
                        <span title="{{ $this->credential->secret_changed_at }}">{{ $this->credential->secret_changed_at->diffForHumans() }}</span>
                    </flux:text>
                </div>

                <flux:field>
                    <flux:label>{{ __('Type') }}</flux:label>
                    <flux:text>{{ CredentialType::tryFrom($type)?->label() }}</flux:text>
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Name') }}</flux:label>
                    <flux:input wire:model="name" type="text" required />
                    <flux:error name="name" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Host') }}</flux:label>
                    <flux:input wire:model="host" type="text" class="font-mono" required />
                    <flux:error name="host" />
                </flux:field>

                @if ($this->requiresUsername)
                    <flux:field>
                        <flux:label>{{ __('Username') }}</flux:label>
                        <flux:input wire:model="username" type="text" autocomplete="off" required />
                        <flux:error name="username" />
                    </flux:field>
                @endif

                <flux:field>
                    <flux:label>{{ __('Secret') }}</flux:label>
                    <flux:input wire:model="secret" type="password" autocomplete="new-password" />
                    <flux:text class="mt-1">{{ __('Leave empty to keep the current secret. The secret is encrypted when you save and is never shown again.') }}</flux:text>
                    <flux:error name="secret" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Notes') }}</flux:label>
                    <flux:textarea wire:model="notes" rows="3" />
                    <flux:error name="notes" />
                </flux:field>

                <div class="flex items-center justify-between gap-2">
                    <flux:button type="button" variant="subtle" class="text-danger" wire:click="confirmDelete">{{ __('Delete') }}</flux:button>
                    <div class="flex gap-2">
                        <flux:modal.close>
                            <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="primary">{{ __('Save credential') }}</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>

        <flux:modal :name="$this->modalName('move')" class="w-full md:w-[28rem]">
            <form wire:submit="move" class="space-y-6" data-test="credential-move-form">
                <div class="space-y-1">
                    <flux:heading size="lg">{{ __('Move :name', ['name' => $this->credential->name]) }}</flux:heading>
                    <flux:text>{{ __('Servers of :project lose this credential on their next composer install. The secret moves with it and stays unchanged.', ['project' => $this->credential->project->name]) }}</flux:text>
                </div>

                <flux:field>
                    <flux:label>{{ __('Project') }}</flux:label>
                    <flux:select wire:model="targetProjectId">
                        <flux:select.option value="">{{ __('Choose a project') }}</flux:select.option>
                        @foreach ($this->otherProjects as $project)
                            <flux:select.option :value="$project->id">{{ $project->name }} ({{ $project->slug }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="targetProjectId" />
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Move credential') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal :name="$this->modalName('delete')" class="w-full md:w-[28rem]">
            <div class="space-y-6" data-test="credential-delete">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Delete :name?', ['name' => $this->credential->name]) }}</flux:heading>
                    <flux:text>{{ __('Servers of :project lose this credential on their next composer install. This cannot be undone.', ['project' => $this->credential->project->name]) }}</flux:text>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="button" variant="danger" wire:click="delete">{{ __('Delete credential') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </div>
@else
    <section class="w-full max-w-2xl space-y-10">
        <div class="space-y-1">
            <flux:text><flux:link :href="route('projects.show', $this->credential->project)" wire:navigate>{{ $this->credential->project->name }}</flux:link></flux:text>
            <flux:heading size="xl" level="1">{{ $this->credential->name }}</flux:heading>
            <flux:text>
                {{ __('Secret last changed') }}
                <span title="{{ $this->credential->secret_changed_at }}">{{ $this->credential->secret_changed_at->diffForHumans() }}</span>
            </flux:text>
        </div>

        <form wire:submit="save" class="space-y-6">
            <x-credential-fields
                :types="CredentialType::cases()"
                :requires-username="$this->requiresUsername"
                :secret-help="__('Leave empty to keep the current secret.')"
            />

            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </form>

        @if ($this->otherProjects->isNotEmpty())
            <form wire:submit="move" class="space-y-4 rounded-panel border border-border bg-surface shadow-panel p-5">
                <flux:heading size="lg" level="2">{{ __('Move to another project') }}</flux:heading>
                <flux:text>{{ __('The secret moves with the credential and stays unchanged. The target project must not have a credential for this host yet.') }}</flux:text>

                <flux:select wire:model="targetProjectId" :label="__('Project')">
                    <flux:select.option value="">{{ __('Choose a project') }}</flux:select.option>
                    @foreach ($this->otherProjects as $project)
                        <flux:select.option :value="$project->id">{{ $project->name }} ({{ $project->slug }})</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="targetProjectId" />

                <flux:button type="submit">{{ __('Move credential') }}</flux:button>
            </form>
        @endif

        <div class="space-y-4 rounded-panel border border-danger/30 bg-surface p-5">
            <flux:heading size="lg" level="2">{{ __('Delete credential') }}</flux:heading>
            <flux:text>{{ __('Servers that fetch this project stop receiving this credential.') }}</flux:text>

            <flux:modal.trigger name="delete-credential">
                <flux:button variant="danger">{{ __('Delete credential') }}</flux:button>
            </flux:modal.trigger>
        </div>

        <flux:modal name="delete-credential" class="min-w-[22rem] max-w-md">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete this credential?') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('The secret is removed for good. This cannot be undone.') }}</flux:text>
                    <flux:text class="mt-2">{{ __('Servers using a token of :project lose this credential.', ['project' => $this->credential->project->name]) }}</flux:text>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button wire:click="delete" variant="danger">{{ __('Delete credential') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    </section>
@endif
</div>

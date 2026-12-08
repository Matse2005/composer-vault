<?php

use App\Actions\Vault\CreateCredential;
use App\Enums\CredentialType;
use App\Exceptions\Vault\HostConflictException;
use App\Livewire\Concerns\HasCredentialForm;
use App\Models\Project;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New credential')] class extends Component {
    use HasCredentialForm;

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

    public function save(CreateCredential $createCredential): void
    {
        abort_unless(auth()->user()?->can('credentials.manage') && auth()->user()->canAccessProject($this->project()), 403);

        $validated = $this->validateCredentialForm(secretRequired: true);

        try {
            $credential = $createCredential->handle(
                $this->project(),
                $this->credentialAttributes($validated),
                $validated['secret'],
            );
        } catch (HostConflictException $exception) {
            $this->addError('host', $this->hostConflictMessage($exception));

            return;
        }

        session()->flash('flash', __('Credential created.'));

        $this->redirectRoute('projects.show', $this->projectId, navigate: true);
    }
}; ?>

<div>
@if ($modal)
    <flux:modal name="add-credential" class="w-full md:w-[40rem]">
        <form wire:submit="save" class="space-y-5" data-test="credential-form" x-data="credentialForm" data-type="{{ $type }}" data-username-types="{{ json_encode(collect(CredentialType::cases())->filter(fn (CredentialType $case): bool => $case->requiresUsername())->map(fn (CredentialType $case): string => $case->value)->values()->all()) }}">
            <div class="flex items-start gap-3.5">
                <span class="flex size-10 flex-none items-center justify-center rounded-card bg-[image:var(--vault-brand-gradient)] text-accent-foreground shadow-[inset_0_1px_0_rgb(255_255_255/0.25),0_2px_6px_-1px_rgb(21_94_117/0.45)]">
                    <flux:icon.key class="size-5" />
                </span>
                <div class="space-y-0.5">
                    <flux:heading size="lg" class="tracking-[-0.01em]">{{ __('Add credential to :project', ['project' => $this->project()->name]) }}</flux:heading>
                    <flux:text>{{ __('Servers with a token for this project receive it on their next composer install.') }}</flux:text>
                </div>
            </div>

            <fieldset class="space-y-2" data-test="credential-types">
                <legend class="mb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-ink-subtle">{{ __('Type') }}</legend>
                <div class="grid grid-cols-2 gap-2.5">
                    @foreach (CredentialType::cases() as $case)
                        <label wire:key="type-{{ $case->value }}" class="group relative flex cursor-pointer flex-col gap-2.5 rounded-card border border-border bg-surface p-3 shadow-inset transition duration-150 hover:border-border-strong has-[:checked]:border-accent has-[:checked]:bg-accent-soft/60 has-[:checked]:shadow-[0_0_0_3px_rgb(21_94_117/0.12)]">
                            <input type="radio" wire:model="type" x-model="type" value="{{ $case->value }}" class="peer sr-only" />
                            <x-vault.credential-type-icon :type="$case" tile class="size-8" />
                            <span class="font-mono text-small font-medium text-ink">{{ $case->label() }}</span>
                            <span class="text-caption text-ink-subtle">{{ $case->hint() }}</span>
                            <flux:icon.check-circle variant="solid" class="absolute end-2 top-2 size-4 text-accent opacity-0 transition-opacity peer-checked:opacity-100" />
                        </label>
                    @endforeach
                </div>
                <flux:error name="type" />
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>{{ __('Name') }}</flux:label>
                    <flux:input wire:model="name" type="text" required />
                    <flux:error name="name" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Host') }}</flux:label>
                    <flux:input wire:model="host" type="text" class="font-mono" placeholder="repo.magento.com" required />
                    <flux:error name="host" />
                </flux:field>

                <flux:field x-show="showUsername" x-cloak>
                    <flux:label>{{ __('Username') }}</flux:label>
                    <flux:input wire:model="username" type="text" class="font-mono" autocomplete="off" x-bind:required="showUsername" />
                    <flux:error name="username" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Secret') }}</flux:label>
                    <flux:input wire:model="secret" type="password" autocomplete="new-password" />
                    <flux:error name="secret" />
                </flux:field>
            </div>

            <p class="text-small text-ink-subtle">{{ __('Only the hostname. A scheme or a path is removed.') }} {{ __('The secret is encrypted when you save and is never shown again.') }}</p>

            <flux:field>
                <flux:label>{{ __('Notes') }} <span class="font-normal text-ink-subtle">({{ __('optional') }})</span></flux:label>
                <flux:textarea wire:model="notes" rows="2" />
                <flux:error name="notes" />
            </flux:field>

            <div class="-mx-6 -mb-6 flex items-center justify-between gap-2 rounded-b-panel border-t border-border bg-surface-sunken px-6 py-4">
                <span class="flex items-center gap-1.5 text-caption text-ink-subtle"><flux:icon.lock-closed class="size-3.5" />{{ __('Encrypted at rest') }}</span>
                <div class="flex gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Create credential') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
@else
    <section class="w-full">
        <x-vault.page-header :title="__('New credential')">
            <x-slot:breadcrumbs>
                <flux:link :href="route('projects.show', $this->project())" wire:navigate class="text-small">{{ $this->project()->name }}</flux:link>
            </x-slot:breadcrumbs>
        </x-vault.page-header>

        <x-vault.band class="p-0!">
            <form wire:submit="save" class="max-w-2xl space-y-6 px-6 py-8 sm:px-10">
                <x-credential-fields
                    :types="CredentialType::cases()"
                    :requires-username="$this->requiresUsername"
                    :secret-help="__('The secret is stored encrypted and can never be shown again.')"
                />

                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary">{{ __('Create credential') }}</flux:button>
                    <flux:button variant="ghost" :href="route('projects.show', $this->project())" wire:navigate>{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        </x-vault.band>
    </section>
@endif
</div>

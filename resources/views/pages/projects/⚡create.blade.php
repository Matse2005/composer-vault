<?php

use App\Actions\Vault\CreateProject;
use App\Rules\ProjectSlug;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New project')] class extends Component {
    public string $name = '';

    public string $slug = '';

    public string $notes = '';

    public bool $slugEdited = false;

    /**
     * True when the form is shown as a modal on the projects page instead of as a page of its own.
     */
    public bool $modal = false;

    /**
     * Fill the slug from the name until the admin edits the slug.
     */
    public function updatedName(): void
    {
        if (! $this->slugEdited) {
            $this->slug = Str::slug($this->name);
        }
    }

    public function updatedSlug(): void
    {
        $this->slugEdited = true;
    }

    public function save(CreateProject $createProject): void
    {
        abort_unless(auth()->user()?->can('projects.manage'), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', new ProjectSlug, 'unique:projects,slug'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $project = $createProject->handle([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'notes' => $validated['notes'] === '' ? null : $validated['notes'],
        ]);

        session()->flash('flash', __('Project created.'));

        $this->redirectRoute('projects.show', $project, navigate: true);
    }
}; ?>

<div>
@if ($modal)
    <flux:modal name="create-project" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <x-vault.modal-header icon="folder-plus" :title="__('New project')" :text="__('A project holds the credentials and server tokens of one application.')" />
            @include('partials.project-create-fields')

            <x-vault.modal-footer>
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Create project') }}</flux:button>
            </x-vault.modal-footer>
        </form>
    </flux:modal>
@else
    <section class="w-full">
        <x-vault.page-header :title="__('New project')" />

        <x-vault.band class="p-0!">
            <form wire:submit="save" class="max-w-2xl space-y-6 px-6 py-8 sm:px-10">
                @include('partials.project-create-fields')

                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary">{{ __('Create project') }}</flux:button>
                    <flux:button variant="ghost" :href="route('projects.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        </x-vault.band>
    </section>
@endif
</div>

<?php

use App\Models\AccessLog;
use App\Models\Project;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Projects')] class extends Component {
    use WithPagination;

    private const SORTABLE = ['name', 'slug', 'updated_at'];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sortBy = 'name';

    #[Url]
    public string $sortDirection = 'asc';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Sort by a column, or reverse the direction when it is the column that is already used.
     */
    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        $this->sortDirection = $this->sortBy === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Project>
     */
    #[Computed]
    public function projects(): LengthAwarePaginator
    {
        $column = in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'name';
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';
        $term = '%'.strtr(trim($this->search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return Project::query()
            ->visibleTo(auth()->user())
            ->withCount(['credentials', 'accessTokens'])
            ->addSelect([
                'last_event_at' => AccessLog::query()->select('created_at')->whereColumn('project_id', 'projects.id')->latest('created_at')->latest('id')->limit(1),
                'last_event_result' => AccessLog::query()->select('result')->whereColumn('project_id', 'projects.id')->latest('created_at')->latest('id')->limit(1),
            ])
            ->when(trim($this->search) !== '', fn ($query) => $query->where(
                fn ($query) => $query->whereRaw("lower(name) like lower(?) escape '!'", [$term])->orWhereRaw("lower(slug) like lower(?) escape '!'", [$term])
            ))
            ->orderBy($column, $direction)
            ->orderBy('id')
            ->paginate(25);
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Projects')" :description="__('Each project holds its own credentials and server tokens, like a folder.')">
        <x-slot:actions>
            @can('projects.manage')
                <flux:modal.trigger name="create-project">
                    <flux:button variant="primary" icon="plus">{{ __('New project') }}</flux:button>
                </flux:modal.trigger>
            @endcan
        </x-slot:actions>
    </x-vault.page-header>

    <x-vault.band class="p-0!">
        <div class="flex flex-wrap items-center gap-2 px-6 py-4 sm:px-10">
            <flux:input wire:model.live.debounce.300ms="search" :aria-label="__('Search projects')" icon="magnifying-glass" :placeholder="__('Filter by name or slug')" clearable class="w-full sm:w-72" />
            <flux:select wire:change="sort($event.target.value)" :aria-label="__('Sort projects')" class="w-44">
                <option value="name" @selected($sortBy === 'name')>{{ __('Sort by name') }}</option>
                <option value="slug" @selected($sortBy === 'slug')>{{ __('Sort by slug') }}</option>
                <option value="updated_at" @selected($sortBy === 'updated_at')>{{ __('Sort by updated') }}</option>
            </flux:select>
        </div>
    </x-vault.band>

    @if ($this->projects->isEmpty())
        <x-vault.band class="p-0!">
            <div class="px-6 py-14 text-center sm:px-10">
                @if (trim($search) !== '')
                    <flux:text>{{ __('No projects match your search.') }}</flux:text>
                @else
                    <flux:text>{{ __('No projects yet. A project holds the credentials and the server tokens of one application.') }}</flux:text>
                    <div class="mt-4">
                        @can('projects.manage')
                            <flux:modal.trigger name="create-project">
                                <flux:button variant="primary" icon="plus">{{ __('New project') }}</flux:button>
                            </flux:modal.trigger>
                        @endcan
                    </div>
                @endif
            </div>
        </x-vault.band>
    @else
        <x-vault.band class="p-0!" data-test="project-cards">
            @foreach ($this->projects as $project)
                @php
                    $lastEventAt = $project->last_event_at ? Illuminate\Support\Carbon::parse($project->last_event_at) : null;
                    [$dot, $status] = match (true) {
                        $project->access_tokens_count === 0 => ['bg-ink-subtle/50', __('No server token yet')],
                        $lastEventAt === null => ['bg-ink-subtle/50', __('Never fetched')],
                        $project->last_event_result === 'ok' => ['bg-success', __('Last fetch :time', ['time' => $lastEventAt->diffForHumans()])],
                        default => ['bg-danger', __('Last request refused :time', ['time' => $lastEventAt->diffForHumans()])],
                    };
                @endphp
                <a wire:key="project-{{ $project->id }}" href="{{ route('projects.show', $project) }}" wire:navigate class="flex flex-wrap items-center gap-x-8 gap-y-2 border-b border-border px-6 py-4 text-ink no-underline transition-colors duration-150 last:border-b-0 hover:bg-surface-hover sm:px-10">
                    <div class="flex min-w-0 flex-1 basis-64 items-center gap-3">
                        <flux:icon.folder class="size-5 flex-none text-ink-subtle" />
                        <div class="flex min-w-0 flex-col">
                            <span class="truncate text-heading font-semibold">{{ $project->name }}</span>
                            <span class="truncate font-mono text-caption text-ink-subtle">{{ $project->slug }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-x-6 gap-y-1 text-small text-ink-muted">
                        <span class="inline-flex items-center gap-1.5"><flux:icon.key class="size-3.5 text-ink-subtle" />{{ trans_choice(':count credential|:count credentials', $project->credentials_count) }}</span>
                        <span class="inline-flex items-center gap-1.5"><flux:icon.server class="size-3.5 text-ink-subtle" />{{ trans_choice(':count server token|:count server tokens', $project->access_tokens_count) }}</span>
                    </div>
                    <div class="flex w-64 items-center gap-2 text-small text-ink-subtle">
                        <span class="size-2 flex-none rounded-full {{ $dot }}"></span>
                        <span class="truncate">{{ $status }}</span>
                    </div>
                </a>
            @endforeach
        </x-vault.band>

        <div class="-mx-6 border-b border-border px-6 py-3 sm:-mx-10 sm:px-10">
            <flux:pagination :paginator="$this->projects" />
        </div>
    @endif

    @can('projects.manage')
        @livewire('pages::projects.create', ['modal' => true])
    @endcan
</section>

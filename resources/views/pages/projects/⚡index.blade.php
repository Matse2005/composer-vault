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
            ->withCount(['credentials', 'accessTokens'])
            ->addSelect(['last_fetch_at' => AccessLog::query()->select('created_at')->whereColumn('project_id', 'projects.id')->where('result', 'ok')->latest('created_at')->limit(1)])
            ->when(trim($this->search) !== '', fn ($query) => $query->where(
                fn ($query) => $query->whereRaw("lower(name) like lower(?) escape '!'", [$term])->orWhereRaw("lower(slug) like lower(?) escape '!'", [$term])
            ))
            ->orderBy($column, $direction)
            ->orderBy('id')
            ->paginate(25);
    }
}; ?>

<section class="w-full space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="space-y-1">
            <h1 class="text-title font-semibold">{{ __('Projects') }}</h1>
            <p class="text-ink-muted">{{ __('Each project holds its own credentials and server tokens, like a folder.') }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:input wire:model.live.debounce.300ms="search" :aria-label="__('Search projects')" icon="magnifying-glass" :placeholder="__('Filter by name or slug')" clearable class="w-60" />
            <flux:select wire:change="sort($event.target.value)" :aria-label="__('Sort projects')" class="w-40">
                <option value="name" @selected($sortBy === 'name')>{{ __('Sort by name') }}</option>
                <option value="slug" @selected($sortBy === 'slug')>{{ __('Sort by slug') }}</option>
                <option value="updated_at" @selected($sortBy === 'updated_at')>{{ __('Sort by updated') }}</option>
            </flux:select>
            @can('projects.manage')
            <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate>
                {{ __('New project') }}
            </flux:button>
            @endcan
        </div>
    </header>

    @if ($this->projects->isEmpty())
        <div class="rounded-panel border border-dashed border-border-strong bg-surface p-10 text-center">
            @if (trim($search) !== '')
                <flux:text>{{ __('No projects match your search.') }}</flux:text>
            @else
                <flux:text>{{ __('No projects yet. A project holds the credentials and the server tokens of one application.') }}</flux:text>
                <div class="mt-4">
                    @can('projects.manage')
                    <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate>
                        {{ __('New project') }}
                    </flux:button>
                    @endcan
                </div>
            @endif
        </div>
    @else
        <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));" data-test="project-cards">
            @foreach ($this->projects as $project)
                <a wire:key="project-{{ $project->id }}" href="{{ route('projects.show', $project) }}" wire:navigate class="flex flex-col gap-3.5 rounded-panel border border-border bg-surface p-4 text-ink no-underline shadow-sm hover:border-border-strong">
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 flex-none items-center justify-center rounded-card bg-accent-soft text-accent">
                            <flux:icon.folder class="size-5" />
                        </span>
                        <div class="flex min-w-0 flex-col">
                            <span class="truncate text-heading font-semibold">{{ $project->name }}</span>
                            <span class="truncate font-mono text-caption text-ink-subtle">{{ $project->slug }}</span>
                        </div>
                    </div>
                    <div class="flex gap-4 text-small text-ink-muted">
                        <span>{{ trans_choice(':count credential|:count credentials', $project->credentials_count) }}</span>
                        <span>{{ trans_choice(':count server token|:count server tokens', $project->access_tokens_count) }}</span>
                    </div>
                    <div class="flex items-center gap-2 border-t border-border pt-3 text-small text-ink-subtle">
                        <span class="size-2 rounded-full {{ $project->last_fetch_at ? 'bg-success' : 'bg-ink-subtle/60' }}"></span>
                        <span>{{ $project->last_fetch_at ? __('Last fetch :time', ['time' => Illuminate\Support\Carbon::parse($project->last_fetch_at)->diffForHumans()]) : __('Never fetched') }}</span>
                    </div>
                </a>
            @endforeach
        </div>

        <flux:pagination :paginator="$this->projects" />
    @endif
</section>

<?php

use App\Vault\Search\GlobalSearch;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public string $term = '';

    /**
     * @return list<array{project: array{id: string, name: string, slug: string}, matches: list<array{type: string, label: string, detail: string|null, url: string}>}>
     */
    #[Computed]
    public function results(): array
    {
        return app(GlobalSearch::class)->search(auth()->user(), $this->term);
    }
}; ?>

<div x-data x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); $flux.modal('global-search').show() }">
    <button type="button" x-on:click="$flux.modal('global-search').show()" class="flex min-h-11 w-full items-center gap-3 px-5 text-start text-ink-muted transition-colors duration-150 hover:bg-surface-hover hover:text-ink" data-test="global-search-trigger">
        <flux:icon.magnifying-glass class="size-4 text-ink-subtle" />
        <span class="flex-1">{{ __('Search') }}</span>
        <kbd class="border border-border px-1.5 py-0.5 font-sans text-caption text-ink-subtle" x-text="navigator.platform.toLowerCase().includes('mac') ? '⌘ K' : 'Ctrl K'">Ctrl K</kbd>
    </button>

    <flux:modal name="global-search" class="w-full max-w-xl p-0!" x-on:close="$wire.term = ''">
        <div class="border-b border-border px-5 py-4 pe-14">
            <flux:input wire:model.live.debounce.250ms="term" type="search" icon="magnifying-glass" :placeholder="__('Search projects, credentials and tokens')" :aria-label="__('Search projects, credentials and tokens')" autocomplete="off" autofocus data-test="global-search" />
        </div>

        <div class="max-h-[60vh] overflow-y-auto text-small" data-test="search-results-area">
            @if (mb_strlen(trim($term)) >= App\Vault\Search\GlobalSearch::MIN_LENGTH)
                <div class="divide-y divide-border" data-test="search-results" role="region" aria-live="polite" aria-label="{{ __('Search results') }}">
                    @forelse ($this->results as $group)
                        <div wire:key="search-{{ $group['project']['id'] }}">
                            <div class="px-5 py-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle">{{ $group['project']['name'] }}</div>
                            <ul>
                                @foreach ($group['matches'] as $match)
                                    <li wire:key="match-{{ $group['project']['id'] }}-{{ $match['type'] }}-{{ $loop->index }}">
                                        <a href="{{ $match['url'] }}" wire:navigate class="flex min-h-11 items-center justify-between gap-3 px-5 text-ink hover:bg-surface-hover focus:bg-surface-hover focus:outline-2 focus:outline-accent">
                                            <span class="truncate">{{ $match['label'] }}</span>
                                            <span class="shrink-0 text-caption text-ink-muted">{{ __(ucfirst($match['type'])) }}@if ($match['detail']), <span class="font-mono">{{ $match['detail'] }}</span>@endif</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <div class="px-5 py-4 text-ink-muted">{{ __('Nothing found.') }}</div>
                    @endforelse
                </div>
            @else
                <div class="px-5 py-4 text-ink-muted">{{ __('Type at least :count characters to search.', ['count' => App\Vault\Search\GlobalSearch::MIN_LENGTH]) }}</div>
            @endif
        </div>
    </flux:modal>
</div>

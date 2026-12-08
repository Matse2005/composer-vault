@props(['chips' => []])

@if (count($chips) > 0)
    <div {{ $attributes->class('-mx-6 flex flex-wrap items-center gap-2 border-b border-border px-6 py-3 sm:-mx-10 sm:px-10') }} data-test="filter-chips">
        @foreach ($chips as $chip)
            <button type="button" wire:click="$set('{{ $chip['property'] }}', '')" wire:key="chip-{{ $chip['property'] }}" class="inline-flex items-center gap-1.5 rounded-full bg-accent-soft px-2.5 py-1 text-small text-accent" aria-label="{{ __('Remove filter :name', ['name' => $chip['label']]) }}">
                <span>{{ $chip['label'] }}</span>
                <flux:icon.x-mark class="size-3.5" />
            </button>
        @endforeach
        <button type="button" wire:click="clearFilters" class="text-small text-ink-muted underline">{{ __('Clear filters') }}</button>
    </div>
@endif

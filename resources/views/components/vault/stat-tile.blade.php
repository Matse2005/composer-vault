@props(['label', 'value', 'valueTest' => 'stat-value', 'href' => null, 'danger' => false, 'icon' => null, 'series' => null])

@php
    $tag = $href ? 'a' : 'div';
    $tint = $danger ? 'bg-danger-soft text-danger' : 'bg-accent-soft text-accent';
    $points = null;

    if (is_array($series) && count($series) > 1) {
        $max = max(max($series), 1);
        $step = 100 / (count($series) - 1);
        $coordinates = [];

        foreach (array_values($series) as $index => $count) {
            $coordinates[] = round($index * $step, 2).','.round(26 - ($count / $max) * 22, 2);
        }

        $points = implode(' ', $coordinates);
    }
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif {{ $attributes->class('group relative flex flex-col gap-3 overflow-hidden rounded-panel border border-border bg-surface p-5 text-ink no-underline shadow-panel transition duration-150 before:absolute before:inset-x-0 before:top-0 before:h-0.5 before:bg-gradient-to-r before:from-accent/70 before:to-transparent hover:-translate-y-px hover:shadow-lift') }}>
    <div class="flex min-h-8 items-start justify-between gap-3">
        <span class="text-[11px] font-semibold uppercase leading-4 tracking-[0.07em] text-ink-subtle">{{ $label }}</span>
        @if ($icon)
            <span class="flex size-8 items-center justify-center rounded-card {{ $tint }}">
                <flux:icon :name="$icon" class="size-4" />
            </span>
        @endif
    </div>

    <span @class(['text-[32px] font-semibold leading-none tracking-[-0.03em] tabular-nums', 'text-danger' => $danger]) data-test="{{ $valueTest }}">{{ $value }}</span>

    @if (! $slot->isEmpty())
        <span class="text-small text-ink-subtle">{{ $slot }}</span>
    @endif

    @if ($points)
        <svg viewBox="0 0 100 30" preserveAspectRatio="none" class="h-8 w-full {{ $danger ? 'text-danger' : 'text-accent' }}" aria-hidden="true">
            <polyline points="0,30 {{ $points }} 100,30" fill="currentColor" fill-opacity="0.08" stroke="none" />
            <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
        </svg>
    @endif
</{{ $tag }}>

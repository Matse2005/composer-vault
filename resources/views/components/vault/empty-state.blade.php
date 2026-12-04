@props(['title', 'text' => null, 'icon' => 'inbox'])

<div {{ $attributes->class('relative grid justify-items-center gap-2 overflow-hidden rounded-panel border border-dashed border-border-strong bg-[radial-gradient(420px_160px_at_50%_0%,rgb(21_94_117/0.06),transparent_70%)] bg-surface px-6 py-14 text-center') }}>
    <span class="relative mb-2 flex size-14 items-center justify-center">
        <svg viewBox="0 0 56 56" class="absolute inset-0 text-accent" fill="none" aria-hidden="true">
            <circle cx="28" cy="28" r="27" stroke="currentColor" stroke-opacity="0.12" stroke-dasharray="3 4" />
            <circle cx="28" cy="28" r="20" fill="currentColor" fill-opacity="0.07" />
        </svg>
        <flux:icon :name="$icon" class="relative size-6 text-accent" />
    </span>
    <div class="text-heading font-semibold tracking-tight">{{ $title }}</div>
    @if ($text)
        <p class="max-w-[420px] text-ink-muted">{{ $text }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-3">{{ $slot }}</div>
    @endif
</div>

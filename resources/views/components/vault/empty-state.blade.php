@props(['title', 'text' => null, 'icon' => 'inbox'])

<div {{ $attributes->class('relative grid justify-items-center gap-2 px-6 py-14 text-center') }}>
    <span class="relative mb-2 flex size-12 items-center justify-center border border-border text-ink-subtle">
        <flux:icon :name="$icon" class="size-5" />
    </span>
    <div class="text-heading font-semibold tracking-tight">{{ $title }}</div>
    @if ($text)
        <p class="max-w-[420px] text-ink-muted">{{ $text }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-3">{{ $slot }}</div>
    @endif
</div>

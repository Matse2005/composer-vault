@props(['title', 'text' => null, 'icon' => 'key'])

<div {{ $attributes->class('flex items-start gap-3.5') }}>
    <span class="flex size-10 flex-none items-center justify-center rounded-card bg-[image:var(--vault-brand-gradient)] text-accent-foreground shadow-[inset_0_1px_0_rgb(255_255_255/0.25),0_2px_6px_-1px_rgb(21_94_117/0.45)]">
        <flux:icon :name="$icon" class="size-5" />
    </span>
    <div class="min-w-0 space-y-0.5 pe-8">
        <flux:heading size="lg" class="tracking-[-0.01em]">{{ $title }}</flux:heading>
        @if ($text)
            <flux:text>{{ $text }}</flux:text>
        @endif
    </div>
</div>

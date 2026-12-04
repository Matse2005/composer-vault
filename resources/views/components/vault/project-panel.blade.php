@props(['title', 'description' => null])

<section {{ $attributes->class('overflow-hidden rounded-panel border border-border bg-surface shadow-panel') }}>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3.5">
        <div class="min-w-0">
            <h2 class="text-heading font-semibold">{{ $title }}</h2>
            @if ($description)
                <p class="text-small text-ink-subtle">{{ $description }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    {{ $slot }}

    @isset($footer)
        <div class="border-t border-border px-4 py-3 text-small text-ink-subtle">{{ $footer }}</div>
    @endisset
</section>

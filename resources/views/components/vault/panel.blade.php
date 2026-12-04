@props(['title' => null, 'description' => null, 'flush' => false])

<section {{ $attributes->class('overflow-hidden rounded-panel border border-border bg-surface shadow-panel') }}>
    @if ($title || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-[linear-gradient(180deg,#ffffff,#fcfcfc)] px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-heading font-semibold tracking-[-0.01em] text-ink">{{ $title }}</h2>
                @if ($description)
                    <p class="text-small text-ink-subtle">{{ $description }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div @class(['p-5' => ! $flush])>{{ $slot }}</div>

    @isset($footer)
        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border bg-surface-sunken px-5 py-3">{{ $footer }}</div>
    @endisset
</section>

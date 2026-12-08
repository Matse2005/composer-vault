@props(['title' => null, 'description' => null, 'flush' => false])

<section {{ $attributes->class('relative -mx-6 border-b border-border bg-surface sm:-mx-10') }}>
    @if ($title || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-6 py-4 sm:px-10">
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

    <div @class(['px-6 py-5 sm:px-10' => ! $flush])>{{ $slot }}</div>

    @isset($footer)
        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border px-6 py-3 sm:px-10">{{ $footer }}</div>
    @endisset
</section>

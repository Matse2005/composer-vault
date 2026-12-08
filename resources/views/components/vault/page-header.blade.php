@props(['title', 'description' => null, 'large' => false])

<div data-band {{ $attributes->class(['relative -mx-6 border-b border-border px-6 sm:-mx-10 sm:px-10', 'py-10 sm:py-16' => $large, 'py-6 sm:py-8' => ! $large]) }}>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0 max-w-3xl flex-1 basis-80 space-y-1.5">
            @isset($breadcrumbs)
                <div>{{ $breadcrumbs }}</div>
            @endisset
            <h1 @class(['font-extrabold leading-[0.95] tracking-[-0.04em] text-ink', 'text-[38px] sm:text-6xl' => $large, 'text-2xl sm:text-3xl' => ! $large])>{{ $title }}</h1>
            @if ($description)
                <p @class(['text-ink-muted', 'text-lg' => $large, 'text-[15px]' => ! $large])>{{ $description }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex flex-none flex-wrap gap-2">{{ $actions }}</div>
        @endisset
    </div>
</div>

@props(['label', 'description' => null, 'for' => null, 'danger' => false])

<div {{ $attributes }}>
    <div class="grid max-w-4xl gap-x-10 gap-y-3 px-6 py-3 sm:grid-cols-[minmax(0,13rem)_minmax(0,1fr)] sm:px-10">
        <div class="flex flex-col gap-1 sm:pt-3">
            @if ($for)
                <label for="{{ $for }}" @class(['text-sm font-semibold', 'text-red-600' => $danger])>{{ $label }}</label>
            @else
                <p @class(['text-sm font-semibold', 'text-red-600' => $danger])>{{ $label }}</p>
            @endif
            @if ($description)
                <p class="text-[13px] leading-relaxed text-ink-subtle">{{ $description }}</p>
            @endif
        </div>

        <div class="flex min-w-0 flex-col items-start gap-3 [&>[data-flux-input]]:w-full [&>ui-field]:w-full">
            {{ $slot }}
        </div>
    </div>
</div>

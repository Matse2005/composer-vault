@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-1">
    <h1 class="text-title font-semibold">{{ $title }}</h1>
    <p class="text-ink-muted">{{ $description }}</p>
</div>

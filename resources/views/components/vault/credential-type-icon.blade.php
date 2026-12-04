@props(['type', 'tile' => false])

@php
    $value = $type instanceof \App\Enums\CredentialType ? $type->value : (string) $type;
    [$icon, $tint] = match ($value) {
        'http-basic' => ['key', 'bg-type-basic-soft text-type-basic'],
        'bearer' => ['shield-check', 'bg-type-bearer-soft text-type-bearer'],
        'github-oauth' => ['code-bracket', 'bg-type-github-soft text-type-github'],
        'gitlab-token' => ['cube', 'bg-type-gitlab-soft text-type-gitlab'],
        default => ['key', 'bg-type-basic-soft text-type-basic'],
    };
@endphp

@if ($tile)
    <span {{ $attributes->class(['flex size-9 flex-none items-center justify-center rounded-card ring-1 ring-inset ring-black/5', $tint]) }}>
        <flux:icon :name="$icon" class="size-[18px]" aria-hidden="true" />
    </span>
@else
    <flux:icon :name="$icon" {{ $attributes->class('size-5 text-ink-muted') }} aria-hidden="true" />
@endif

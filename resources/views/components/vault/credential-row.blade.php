@props(['credential', 'project', 'canManage' => false, 'rotationDays' => null])

<div {{ $attributes->class('flex flex-wrap items-center gap-3 border-b border-border px-4 py-3 last:border-b-0') }}>
    <span class="flex size-9 flex-none items-center justify-center rounded-card bg-surface-hover">
        <x-vault.credential-type-icon :type="$credential->type" />
    </span>
    <div class="min-w-0 flex-1">
        @if ($canManage)
            <flux:link :href="route('credentials.edit', [$project, $credential])" wire:navigate class="font-medium">{{ $credential->name }}</flux:link>
        @else
            <span class="font-medium text-ink">{{ $credential->name }}</span>
        @endif
        <div class="text-small text-ink-subtle"><span class="font-mono text-ink-muted">{{ $credential->host }}</span>, {{ $credential->type->label() }}</div>
    </div>
    <div class="flex items-center gap-2 text-small text-ink-subtle">
        @if ($rotationDays !== null && $credential->secret_changed_at->lt(now()->subDays($rotationDays)))
            <x-vault.status-badge status="warning" :label="__('Rotation due')" />
        @endif
        <span class="whitespace-nowrap" title="{{ $credential->secret_changed_at }}">{{ __('Secret changed :time', ['time' => $credential->secret_changed_at->diffForHumans()]) }}</span>
    </div>
</div>

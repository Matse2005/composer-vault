@props(['credential', 'project', 'canManage' => false, 'rotationDays' => null])

<div {{ $attributes->class('flex flex-wrap items-center gap-3 border-b border-border px-5 py-3 transition last:border-b-0 hover:bg-surface-sunken') }}>
    <x-vault.credential-type-icon :type="$credential->type" tile />
    <div class="min-w-0 flex-1">
        @if ($canManage)
            <flux:modal.trigger :name="'edit-credential-'.$credential->id">
                <button type="button" class="block max-w-full truncate text-start font-medium text-ink hover:text-accent" data-test="credential-open">{{ $credential->name }}</button>
            </flux:modal.trigger>
        @else
            <span class="block truncate font-medium text-ink">{{ $credential->name }}</span>
        @endif
        <div class="truncate text-small text-ink-subtle"><span class="font-mono text-ink-muted">{{ $credential->host }}</span>, {{ $credential->type->label() }}</div>
    </div>
    <div class="flex items-center gap-3 text-small text-ink-subtle max-sm:hidden">
        @if ($rotationDays !== null && $credential->secret_changed_at->lt(now()->subDays($rotationDays)))
            <x-vault.status-badge status="warning" :label="__('Rotation due')" />
        @endif
        <span class="whitespace-nowrap" title="{{ $credential->secret_changed_at }}">{{ __('Secret changed :time', ['time' => $credential->secret_changed_at->diffForHumans()]) }}</span>
    </div>
    @if ($canManage)
        <flux:dropdown align="end">
            <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('Actions for :name', ['name' => $credential->name])" />
            <flux:menu>
                <flux:modal.trigger :name="'edit-credential-'.$credential->id">
                    <flux:menu.item icon="pencil-square">{{ __('Edit') }}</flux:menu.item>
                </flux:modal.trigger>
                <flux:modal.trigger :name="'move-credential-'.$credential->id">
                    <flux:menu.item icon="arrow-right-circle">{{ __('Move to project') }}</flux:menu.item>
                </flux:modal.trigger>
                <flux:menu.separator />
                <flux:modal.trigger :name="'delete-credential-'.$credential->id">
                    <flux:menu.item icon="trash" variant="danger">{{ __('Delete') }}</flux:menu.item>
                </flux:modal.trigger>
            </flux:menu>
        </flux:dropdown>
    @endif
</div>

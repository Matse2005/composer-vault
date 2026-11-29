@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="__('Composer Vault')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-7 items-center justify-center rounded-card bg-accent text-accent-foreground">
            <flux:icon.key class="size-4" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="__('Composer Vault')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-7 items-center justify-center rounded-card bg-accent text-accent-foreground">
            <flux:icon.key class="size-4" />
        </x-slot>
    </flux:brand>
@endif

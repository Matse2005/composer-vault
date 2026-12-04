@props([
    'sidebar' => false,
])

@php
    $logoClasses = 'flex size-8 items-center justify-center rounded-[10px] bg-[image:var(--vault-brand-gradient)] text-accent-foreground shadow-[inset_0_1px_0_rgb(255_255_255/0.28),0_1px_2px_rgb(10_52_66/0.4),0_4px_10px_-2px_rgb(21_94_117/0.45)]';
@endphp

@if($sidebar)
    <flux:sidebar.brand :name="__('Composer Vault')" {{ $attributes->class('[&_[data-content]]:tracking-tight') }}>
        <x-slot name="logo" class="{{ $logoClasses }}">
            <flux:icon.key class="size-[18px]" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="__('Composer Vault')" {{ $attributes }}>
        <x-slot name="logo" class="{{ $logoClasses }}">
            <flux:icon.key class="size-[18px]" />
        </x-slot>
    </flux:brand>
@endif

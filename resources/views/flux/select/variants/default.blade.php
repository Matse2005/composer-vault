@blaze

@props([
    'name' => $attributes->whereStartsWith('wire:model')->first(),
    'placeholder' => null,
    'invalid' => null,
    'size' => null,
])

@php
$invalid ??= ($name && $errors->has($name));

$classes = Flux::classes()
    ->add('appearance-none') // Strip the browser's default <select> styles...
    ->add('[:where(&)]:w-full ps-3 pe-10 block')
    ->add(match ($size) {
        default => 'h-9 py-2 text-body leading-5 rounded-card',
        'sm' => 'h-8 py-1.5 text-small leading-[1.125rem] rounded-card',
        'xs' => 'h-6 text-xs leading-[1.125rem] rounded-md',
    })
    ->add('border')
    ->add('bg-surface dark:bg-white/10 dark:disabled:bg-white/[7%]')
    ->add('text-ink disabled:text-ink-subtle')
    // Make the placeholder match the text color of standard input placeholders...
    ->add('has-[option.placeholder:checked]:text-zinc-400 dark:has-[option.placeholder:checked]:text-zinc-400')
    // Options on Windows don't inherit dark mode styles, so we need to force them...
    // Matched as descendants rather than children so options inside an <optgroup> are covered too...
    ->add('dark:[&_option]:bg-zinc-700 dark:[&_option]:text-white')
    ->add('disabled:shadow-none')
    ->add($invalid
        ? 'border border-red-500'
        : 'border border-border-strong focus:outline-hidden focus:border-accent focus:ring-2 focus:ring-accent/20'
    )
    ;
@endphp

<select
    {{ $attributes->class($classes) }}
    @if ($invalid) aria-invalid="true" data-invalid @endif
    @isset ($name) name="{{ $name }}" @endisset
    @if (is_numeric($size)) size="{{ $size }}" @endif
    data-flux-control
    data-flux-select-native
    data-flux-group-target
>
    <?php if ($placeholder): ?>
        <option value="" disabled selected class="placeholder">{{ $placeholder }}</option>
    <?php endif; ?>

    {{ $slot }}
</select>

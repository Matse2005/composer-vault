@blaze(fold: true)

<nav {{ $attributes->class('flex flex-col gap-5 overflow-visible min-h-auto') }} data-flux-sidebar-nav>
    {{ $slot }}
</nav>

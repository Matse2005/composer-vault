<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="pt-0! sm:pt-0!">
        <x-flash-message />

        <div class="animate-fade-up [&>:not(:has(>[data-band]:first-child))]:pt-6 sm:[&>:not(:has(>[data-band]:first-child))]:pt-10">
            {{ $slot }}
        </div>
    </flux:main>
</x-layouts::app.sidebar>

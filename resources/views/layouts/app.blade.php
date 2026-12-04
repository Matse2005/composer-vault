<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        <x-flash-message />

        <div class="animate-fade-up">
            {{ $slot }}
        </div>
    </flux:main>
</x-layouts::app.sidebar>

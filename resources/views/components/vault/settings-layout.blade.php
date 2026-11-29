@props(['card' => true])

<div class="w-full space-y-6">
    <header class="space-y-1">
        <h1 class="text-title font-semibold">{{ __('Settings') }}</h1>
        <p class="text-ink-muted">{{ __('Changes apply at once on every server and are written to the audit log.') }}</p>
    </header>

    <div class="flex flex-wrap items-start gap-8">
        <nav aria-label="{{ __('Settings sections') }}" class="flex flex-[0_1_200px] flex-col gap-0.5" data-test="settings-sections">
            @foreach (app(App\Vault\Navigation\SettingsSections::class)->forUser(auth()->user()) as $route => $label)
                @if (request()->routeIs($route))
                    <a href="{{ route($route) }}" wire:navigate aria-current="page" class="block rounded-card bg-accent-soft px-2.5 py-2 font-medium text-accent no-underline">{{ $label }}</a>
                @else
                    <a href="{{ route($route) }}" wire:navigate class="block rounded-card px-2.5 py-2 text-ink no-underline hover:bg-surface-hover">{{ $label }}</a>
                @endif
            @endforeach
        </nav>

        <div @class(['min-w-0 flex-[1_1_560px] space-y-6', 'max-w-3xl rounded-panel border border-border bg-surface p-5 shadow-sm' => $card])>
            {{ $slot }}
        </div>
    </div>
</div>

@props(['card' => true])

<div class="w-full space-y-6">
    <header class="space-y-1">
        <h1 class="text-[26px] font-semibold leading-8 tracking-[-0.02em]">{{ __('Settings') }}</h1>
        <p class="text-ink-muted">{{ __('Changes apply at once on every server and are written to the audit log.') }}</p>
    </header>

    <div class="flex flex-wrap items-start gap-8">
        <nav aria-label="{{ __('Settings sections') }}" class="sticky top-6 flex flex-[0_1_200px] flex-col gap-0.5" data-test="settings-sections">
            @foreach (app(App\Vault\Navigation\SettingsSections::class)->forUser(auth()->user()) as $route => $label)
                @if (request()->routeIs($route))
                    <a href="{{ route($route) }}" wire:navigate aria-current="page" class="relative block rounded-card bg-accent-soft px-3 py-[7px] font-medium text-accent no-underline shadow-[inset_0_0_0_1px_rgb(21_94_117/0.10)] before:absolute before:-start-px before:top-2 before:bottom-2 before:w-[3px] before:rounded-e-full before:bg-accent">{{ $label }}</a>
                @else
                    <a href="{{ route($route) }}" wire:navigate class="block rounded-card px-3 py-[7px] text-ink-muted no-underline transition-colors duration-150 hover:bg-surface-hover hover:text-ink">{{ $label }}</a>
                @endif
            @endforeach
        </nav>

        <div @class(['min-w-0 flex-[1_1_560px] max-w-[760px] space-y-6', 'max-w-[760px] rounded-panel border border-border bg-surface p-5 shadow-panel [&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:grid [&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:grid-cols-1 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:grid-cols-[180px_minmax(0,1fr)] sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:gap-x-6 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))>:not([data-flux-label])]:col-start-2 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))>[data-flux-label]]:col-start-1 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))>[data-flux-label]]:pt-2.5 [&>div:first-child]:-mx-5 [&>div:first-child]:-mt-5 [&>div:first-child]:mb-5 [&>div:first-child]:border-b [&>div:first-child]:border-border [&>div:first-child]:px-5 [&>div:first-child]:py-4' => $card])>
            {{ $slot }}
        </div>
    </div>
</div>

@props(['card' => true, 'heading' => null, 'subheading' => null])

@php
    $sections = app(App\Vault\Navigation\SettingsSections::class)->forUser(auth()->user());

    $sections = ['profile.edit' => __('Profile'), 'security.edit' => __('Security')] + $sections;

    $groups = [
        __('Account') => ['profile.edit' => 'user', 'security.edit' => 'lock-closed'],
        __('General') => ['settings.organisation' => 'building-office', 'settings.sso' => 'identification', 'settings.notifications' => 'bell'],
        __('Security and access') => ['settings.access' => 'shield-check', 'settings.api' => 'command-line', 'settings.policies' => 'document-text', 'settings.approvals' => 'check-badge'],
        __('Data') => ['settings.retention' => 'clock', 'settings.history' => 'queue-list'],
    ];
@endphp

<div class="w-full">
    <x-vault.page-header large :title="__('Settings')" :description="__('Changes apply at once on every server and are written to the audit log.')" />

    <div data-band class="relative -mx-6 grid border-b border-border sm:-mx-10 lg:grid-cols-[280px_minmax(0,1fr)]">
        <nav aria-label="{{ __('Settings sections') }}" class="flex flex-col border-b border-border lg:border-b-0 lg:border-e" data-test="settings-sections">
            <div class="flex items-center gap-3 border-b border-border px-5 py-5">
                <flux:avatar circle :name="auth()->user()->name" :initials="auth()->user()->initials()" />
                <div class="min-w-0 leading-tight">
                    <div class="truncate font-semibold text-ink">{{ auth()->user()->name }}</div>
                    <div class="truncate text-small text-ink-subtle">{{ auth()->user()->email }}</div>
                </div>
            </div>

            @foreach ($groups as $groupTitle => $items)
                @php $visible = array_intersect_key($items, $sections); @endphp
                @continue($visible === [])

                <div class="border-b border-border last:border-b-0">
                    <p class="px-5 py-3 text-xs font-semibold uppercase tracking-wider text-ink-subtle">{{ $groupTitle }}</p>
                    @foreach ($visible as $route => $icon)
                        @if (request()->routeIs($route))
                            <a href="{{ route($route) }}" wire:navigate aria-current="page" class="flex min-h-11 items-center gap-3 bg-surface-hover px-5 font-medium text-ink no-underline shadow-[inset_2px_0_0_var(--vault-accent)]">
                                <flux:icon :name="$icon" class="size-4 text-ink" />{{ $sections[$route] }}
                            </a>
                        @else
                            <a href="{{ route($route) }}" wire:navigate class="flex min-h-11 items-center gap-3 px-5 text-ink-muted no-underline transition-colors duration-150 hover:bg-surface-hover hover:text-ink">
                                <flux:icon :name="$icon" class="size-4 text-ink-subtle" />{{ $sections[$route] }}
                            </a>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </nav>

        @if (filled($heading))
            <div class="flex min-w-0 flex-col">
                <div class="flex flex-col gap-1 border-b border-border px-6 py-8 sm:px-10">
                    <h2 class="text-2xl font-extrabold tracking-[-0.03em] text-ink">{{ $heading }}</h2>
                    @if (filled($subheading))
                        <p class="max-w-3xl text-[15px] text-ink-muted">{{ $subheading }}</p>
                    @endif
                </div>

                {{ $slot }}
            </div>
        @else
        <div @class(['min-w-0 [&>:not(dialog,ui-modal,[data-flux-modal])]:px-6 sm:[&>:not(dialog,ui-modal,[data-flux-modal])]:px-10 [&>:not(dialog,ui-modal,[data-flux-modal])]:py-4 [&>:first-child]:border-b [&>:first-child]:border-border [&>:first-child]:py-8 [&>form]:border-b [&>form]:border-border [&>form]:pt-3 [&>form]:pb-0 [&>form>*]:mb-0! [&>form>*]:py-3 [&>form>*:last-child]:py-0 [&>:first-child_[data-flux-heading]]:text-2xl [&>:first-child_[data-flux-heading]]:font-extrabold [&>:first-child_[data-flux-heading]]:tracking-[-0.03em] [&>:first-child_[data-flux-text]]:mt-2 [&>:first-child_[data-flux-text]]:max-w-3xl [&>:first-child_[data-flux-text]]:text-ink-muted', '[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:grid [&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:grid-cols-1 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:grid-cols-[13rem_minmax(0,1fr)] sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))]:gap-x-6 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))>:not([data-flux-label])]:col-start-2 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))>[data-flux-label]]:col-start-1 sm:[&_[data-flux-field]:not(:has(ui-switch,ui-checkbox,ui-radio))>[data-flux-label]]:pt-3' => $card])>
            {{ $slot }}
        </div>
        @endif
    </div>
</div>

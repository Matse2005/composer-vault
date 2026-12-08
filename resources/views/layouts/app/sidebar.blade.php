<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface text-ink antialiased">
        <div class="min-h-screen w-full bg-surface">
        <flux:sidebar sticky collapsible="mobile" class="print:hidden border-e border-border bg-surface">
            <flux:sidebar.header class="min-h-14 border-b border-border px-5">
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <div class="border-b border-border"><livewire:global-search /></div>

            <flux:sidebar.nav>
                <flux:sidebar.group class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @can('projects.view')
                <flux:sidebar.group :heading="__('Projects')" class="grid">
                    @foreach (app(App\Vault\Navigation\RecentProjects::class)->forUser(auth()->user()) as $recentProject)
                        <flux:sidebar.item icon="folder" :href="route('projects.show', $recentProject)" :current="request()->is('projects/'.$recentProject->id.'*')" wire:navigate data-test="recent-project">{{ $recentProject->name }}</flux:sidebar.item>
                    @endforeach
                    <flux:sidebar.item icon="bars-3" :href="route('projects.index')" :current="request()->routeIs('projects.index', 'projects.create')" wire:navigate>
                        {{ __('All projects') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
                @endcan

                @can('tokens.local')
                <flux:sidebar.group :heading="__('Developer')" class="grid">
                    <flux:sidebar.item icon="key" :href="route('tokens.local')" :current="request()->routeIs('tokens.local')" wire:navigate data-test="local-tokens-link">
                        {{ __('Local sessions') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
                @endcan

                <flux:sidebar.group :heading="__('Activity')" class="grid">
                    @can('logs.view')
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('logs.access')" :current="request()->routeIs('logs.access')" wire:navigate>
                        {{ __('Access log') }}
                    </flux:sidebar.item>
                    @endcan
                    @can('logs.view')
                    <flux:sidebar.item icon="shield-check" :href="route('logs.audit')" :current="request()->routeIs('logs.audit')" wire:navigate>
                        {{ __('Audit log') }}
                    </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                <flux:sidebar.group :heading="__('Administration')" class="grid">
                    @can('admins.view')
                    <flux:sidebar.item icon="users" :href="route('admins.index')" :current="request()->routeIs('admins.*', 'roles.index')" wire:navigate>
                        {{ __('Users') }}
                    </flux:sidebar.item>
                    @endcan
                    @can('roles.manage')
                    <flux:sidebar.item icon="key" :href="route('roles.index')" :current="request()->routeIs('roles.index')" wire:navigate>
                        {{ __('Roles') }}
                    </flux:sidebar.item>
                    @endcan
                    @if ($settingsRoute = app(App\Vault\Navigation\SettingsSections::class)->firstRoute(auth()->user()))
                    <flux:sidebar.item icon="cog-6-tooth" :href="route($settingsRoute)" :current="request()->routeIs('settings.*') && ! request()->routeIs('profile.edit', 'security.edit')" wire:navigate data-test="settings-link">
                        {{ __('Settings') }}
                    </flux:sidebar.item>
                    @endif
                    @can('logs.view')
                    <flux:sidebar.item icon="shield-exclamation" :href="route('security-status')" :current="request()->routeIs('security-status')" wire:navigate>
                        {{ __('Security status') }}
                    </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
                <flux:sidebar.group :heading="__('Compliance')" class="grid">
                    @can('incidents.manage')
                    <flux:sidebar.item icon="exclamation-triangle" :href="route('incidents')" :current="request()->routeIs('incidents')" wire:navigate>
                        {{ __('Incidents') }}
                    </flux:sidebar.item>
                    @endcan
                    @can('compliance.view')
                    <flux:sidebar.item icon="document-chart-bar" :href="route('compliance.report')" :current="request()->routeIs('compliance.report')" wire:navigate>
                        {{ __('Compliance report') }}
                    </flux:sidebar.item>
                    @endcan
                    @can('compliance.view')
                    <flux:sidebar.item icon="clipboard-document-check" :href="route('compliance.access-review')" :current="request()->routeIs('compliance.access-review')" wire:navigate>
                        {{ __('Access review') }}
                    </flux:sidebar.item>
                    @endcan
                    @can('compliance.view')
                    <flux:sidebar.item icon="document-text" :href="route('compliance.data-processing')" :current="request()->routeIs('compliance.data-processing')" wire:navigate>
                        {{ __('Data processing') }}
                    </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.group class="grid">
                <flux:sidebar.item icon="folder-git-2" href="https://github.com/Matse2005/composer-vault" target="_blank">
                    {{ __('Repository') }}
                </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <div class="flex min-h-11 items-center px-5 text-xs font-semibold uppercase tracking-wider text-ink-subtle" data-test="app-version">{{ __('Composer Vault :version', ['version' => config('vault.version')]) }}</div>

            <div class="hidden border-t border-border lg:block"><x-desktop-user-menu :name="auth()->user()->name" /></div>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="print:hidden lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
    </body>
</html>

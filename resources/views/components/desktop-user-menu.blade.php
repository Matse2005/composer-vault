<flux:dropdown position="bottom" align="start">
    @php
        $role = auth()->user()->role;
        $roleLabel = \Illuminate\Support\Str::headline($role instanceof \BackedEnum ? $role->value : (string) $role);
    @endphp

    <button type="button" data-test="sidebar-menu-button" class="flex w-full items-center gap-2.5 rounded-card border border-border bg-surface p-2 text-start shadow-panel transition duration-150 hover:border-border-strong hover:shadow-lift">
        <x-vault.avatar :name="auth()->user()->name" />
        <span class="min-w-0 flex-1">
            <span class="block truncate text-small font-medium leading-4 text-ink">{{ auth()->user()->name }}</span>
            <span class="block truncate text-caption leading-4 text-ink-subtle">{{ $roleLabel }}</span>
        </span>
        <flux:icon.chevrons-up-down class="size-4 text-ink-subtle" />
    </button>

    <flux:menu>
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
        <flux:menu.separator />
        <flux:menu.radio.group>
            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                {{ __('Settings') }}
            </flux:menu.item>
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
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>

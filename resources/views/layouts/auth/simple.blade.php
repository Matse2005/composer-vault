<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface-sunken text-ink antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 p-4 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 font-semibold" wire:navigate>
                    <span class="flex size-8 items-center justify-center rounded-card bg-accent text-accent-foreground">
                        <flux:icon.key class="size-[18px]" />
                    </span>
                    <span class="text-heading">{{ config('app.name', 'Composer Vault') }}</span>
                </a>
                <div class="flex flex-col gap-6 rounded-panel border border-border bg-surface p-6 shadow-sm">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
    </body>
</html>

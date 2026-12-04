<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-surface-sunken text-ink antialiased bg-[image:radial-gradient(700px_380px_at_50%_-80px,rgb(21_94_117/0.14),transparent_70%),var(--vault-dots-soft)] bg-[length:auto,18px_18px]">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 p-4 md:p-10">
            <div class="flex w-full max-w-[400px] flex-col gap-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 font-semibold" wire:navigate>
                    <span class="flex size-9 items-center justify-center rounded-[11px] bg-[image:var(--vault-brand-gradient)] text-accent-foreground shadow-[inset_0_1px_0_rgb(255_255_255/0.28),0_4px_12px_-2px_rgb(21_94_117/0.5)]">
                        <flux:icon.key class="size-5" />
                    </span>
                    <span class="text-heading tracking-tight">{{ config('app.name', 'Composer Vault') }}</span>
                </a>
                <div class="flex flex-col gap-4 rounded-panel border border-border bg-surface p-7 shadow-overlay animate-fade-up">
                    {{ $slot }}
                </div>
                <p class="text-center text-caption text-ink-subtle" data-test="auth-version">{{ parse_url(config('app.url'), PHP_URL_HOST) }}, {{ __('version :version', ['version' => config('vault.version')]) }}</p>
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

@props([
    'optionsRoute' => 'passkey.login-options',
    'submitRoute' => 'passkey.login',
    'label' => __('Sign in with a passkey'),
    'loadingLabel' => __('Authenticating...'),
    'separator' => __('Or continue with email'),
    'showSeparator' => true,
])

@assets
@vite('resources/js/passkeys.js')
@endassets

{{-- The component logic is registered as Alpine.data('passkeyVerify') in resources/js/alpine-components.js. --}}
<div
    x-data="passkeyVerify"
    data-options-url="{{ route($optionsRoute) }}"
    data-submit-url="{{ route($submitRoute) }}"
>
    <template x-if="supported">
        <div>
            <div class="grid gap-2">
                <flux:button
                    variant="outline"
                    icon="finger-print"
                    class="w-full"
                    x-on:click="verify()"
                    x-bind:disabled="loading"
                >
                    <span x-show="!loading">{{ $label }}</span>
                    <span x-show="loading" x-cloak>{{ $loadingLabel }}</span>
                </flux:button>
                <p x-show="error" x-text="error" x-cloak
                   class="text-sm text-center text-danger"></p>
            </div>

            @if ($showSeparator)
                <div class="relative my-6">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-border"></div>
                    </div>
                    <div class="relative flex justify-center text-xs uppercase">
                        <span class="px-2 text-ink-subtle bg-white">
                            {{ $separator }}
                        </span>
                    </div>
                </div>
            @endif
        </div>
    </template>
</div>

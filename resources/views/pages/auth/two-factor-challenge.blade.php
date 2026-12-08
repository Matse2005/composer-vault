<x-layouts::auth :title="__('Two-factor authentication')">
    <div class="flex flex-col gap-6">
        @if ($method === 'code')
            {{-- The component logic is registered as Alpine.data('twoFactorChallenge') in resources/js/alpine-components.js. --}}
            <div
                class="relative w-full h-auto"
                x-cloak
                x-data="twoFactorChallenge"
                data-recovery-open="{{ $errors->has('recovery_code') ? 'true' : 'false' }}"
            >
                <div x-show="!showRecoveryInput">
                    <x-auth-header
                        :title="__('Authentication code')"
                        :description="__('Enter the authentication code provided by your authenticator application.')"
                    />
                </div>

                <div x-show="showRecoveryInput">
                    <x-auth-header
                        :title="__('Recovery code')"
                        :description="__('Please confirm access to your account by entering one of your emergency recovery codes.')"
                    />
                </div>

                <form method="POST" action="{{ route('two-factor.login.store') }}">
                    @csrf

                    <div class="space-y-5 text-center">
                        <div x-show="!showRecoveryInput">
                            <div class="flex items-center justify-center my-5" x-ref="otp">
                                <flux:otp
                                    x-model="code"
                                    length="6"
                                    name="code"
                                    label="OTP Code"
                                    label:sr-only
                                    class="mx-auto"
                                 />
                            </div>
                        </div>

                        <div x-show="showRecoveryInput">
                            <div class="my-5">
                                <flux:input
                                    type="text"
                                    name="recovery_code"
                                    :aria-label="__('Recovery code')"
                                    x-ref="recovery_code"
                                    x-bind:required="showRecoveryInput"
                                    autocomplete="one-time-code"
                                    x-model="recovery_code"
                                />
                            </div>

                            @error('recovery_code')
                                <flux:text color="red">
                                    {{ $message }}
                                </flux:text>
                            @enderror
                        </div>

                        <flux:button
                            variant="primary"
                            type="submit"
                            class="w-full"
                        >
                            {{ __('Continue') }}
                        </flux:button>
                    </div>

                    <div class="mt-5 space-x-0.5 text-sm leading-5 text-center">
                        <span class="opacity-50">{{ __('or you can') }}</span>
                        <div class="inline font-medium underline cursor-pointer opacity-80">
                            <span x-show="!showRecoveryInput" @click="toggleInput()">{{ __('login using a recovery code') }}</span>
                            <span x-show="showRecoveryInput" @click="toggleInput()">{{ __('login using an authentication code') }}</span>
                        </div>
                    </div>
                </form>
    
            @if ($canUsePasskey)
                <div class="mt-5 text-sm leading-5 text-center">
                    <a href="{{ route('two-factor.login', ['method' => 'passkey']) }}" class="font-medium underline opacity-80" wire:navigate data-test="use-passkey">{{ __('Use a passkey instead') }}</a>
                </div>
            @endif
        </div>

        @else
            <div class="flex flex-col gap-6" data-test="passkey-challenge">
                <x-auth-header
                    :title="__('Verify with your passkey')"
                    :description="__('Confirm it is you with the passkey of your account. You will be asked for your fingerprint, face or device PIN.')"
                />

                <x-passkey-verify
                    optionsRoute="two-factor.passkey.options"
                    submitRoute="two-factor.passkey.verify"
                    :label="__('Verify with a passkey')"
                    :show-separator="false"
                />

                @if ($canUseCode)
                    <div class="text-sm leading-5 text-center">
                        <a href="{{ route('two-factor.login', ['method' => 'code']) }}" class="font-medium underline opacity-80" wire:navigate data-test="use-code">{{ __('Use an authentication code instead') }}</a>
                    </div>
                @endif

                <div class="text-sm leading-5 text-center">
                    <a href="{{ route('login') }}" class="opacity-60 underline" wire:navigate>{{ __('Back to log in') }}</a>
                </div>
            </div>
        @endif
    </div>
</x-layouts::auth>

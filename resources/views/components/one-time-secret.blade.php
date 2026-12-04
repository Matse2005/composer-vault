@props([
    'value',
    'line' => null,
    'title',
    'note' => null,
    'closeMethod' => 'closeTokenModal',
    'closeLabel' => null,
])

{{-- A value that is shown once. The modal cannot be closed by clicking outside, by Escape or by a close button: the
     only way out is the button below, which makes the component forget the value. --}}
<flux:modal name="one-time-secret" :dismissible="false" :closable="false" :escapable="false" class="w-full md:w-[38rem]" data-test="one-time-secret">
    <div class="space-y-5">
        <div class="flex items-start gap-3">
            <span class="flex size-9 flex-none items-center justify-center rounded-full bg-success-soft text-success">
                <flux:icon.check class="size-5" />
            </span>
            <div class="space-y-1">
                <flux:heading size="lg">{{ $title }}</flux:heading>
                <flux:text>{{ $note ?? __('This token is shown once. Store it now.') }}</flux:text>
            </div>
        </div>

        <div class="flex items-center gap-2 rounded-card bg-surface-sunken p-2" x-data="copyToClipboard" data-text="{{ $value }}">
            <flux:input readonly :value="$value" :aria-label="$title" class="font-mono" data-test="one-time-secret-value" />
            <flux:button type="button" icon="clipboard-document" x-on:click="copy()" :aria-label="__('Copy')">
                <span x-show="!copied">{{ __('Copy') }}</span>
                <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
            </flux:button>
        </div>

        @if ($line)
            <div class="space-y-1.5 rounded-card bg-surface-sunken p-2">
                <flux:text class="px-1 text-small">{{ __('Ready to paste into the .env file of the server:') }}</flux:text>
                <flux:input readonly :value="$line" :aria-label="__('Line for the .env file')" class="font-mono" data-test="one-time-secret-line" />
            </div>
        @endif

        <div class="flex justify-end">
            <flux:button variant="primary" wire:click="{{ $closeMethod }}">{{ $closeLabel ?? __('I have stored it') }}</flux:button>
        </div>
    </div>
</flux:modal>

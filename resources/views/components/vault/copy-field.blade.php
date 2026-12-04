@props(['value', 'label' => null, 'multiline' => false])

<div {{ $attributes->class('space-y-1.5') }} x-data="copyFromRef">
    @if ($label)
        <div class="font-medium">{{ $label }}</div>
    @endif
    <div class="flex items-center gap-2 rounded-card border border-border bg-surface-sunken py-1.5 pe-1.5 ps-3">
        @if ($multiline)
            <pre x-ref="value" class="min-w-0 flex-1 overflow-x-auto py-1 font-mono text-small text-ink" data-test="copy-value">{{ $value }}</pre>
        @else
            <code x-ref="value" class="min-w-0 flex-1 overflow-x-auto whitespace-nowrap font-mono text-small text-ink" data-test="copy-value">{{ $value }}</code>
        @endif
        <flux:button size="sm" variant="ghost" icon="clipboard" x-on:click="copy()" type="button">
            <span x-show="!copied">{{ __('Copy') }}</span>
            <span x-show="copied" x-cloak role="status">{{ __('Copied') }}</span>
        </flux:button>
    </div>
</div>

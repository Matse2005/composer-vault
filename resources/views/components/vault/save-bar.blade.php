<div {{ $attributes->class('-mx-5 -mb-5 mt-6 flex items-center justify-end gap-3 rounded-b-panel border-t border-border bg-surface-sunken px-5 py-3') }} data-test="save-bar">
    <span wire:dirty class="me-auto text-small text-ink-muted">{{ __('Unsaved changes') }}</span>
    <flux:button variant="primary" type="submit">{{ $slot->isEmpty() ? __('Save') : $slot }}</flux:button>
</div>

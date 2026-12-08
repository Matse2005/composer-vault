<div {{ $attributes->class('sticky bottom-20 z-10 -mx-6 mt-3 flex items-center justify-end gap-3 border-t border-border bg-surface/95 px-6 py-3 backdrop-blur sm:-mx-10 sm:px-10 lg:bottom-0') }} data-test="save-bar">
    <span wire:dirty class="me-auto text-small text-ink-muted">{{ __('Unsaved changes') }}</span>
    <flux:button variant="primary" type="submit">{{ $slot->isEmpty() ? __('Save') : $slot }}</flux:button>
</div>

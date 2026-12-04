<flux:field>
    <flux:label>{{ __('Name') }}</flux:label>
    <flux:input wire:model.live.debounce.300ms="name" type="text" required autofocus />
    <flux:error name="name" />
</flux:field>

<flux:field>
    <flux:label>{{ __('Slug') }}</flux:label>
    <flux:input wire:model.live.debounce.300ms="slug" type="text" required />
    <flux:text class="mt-1">{{ __('Used in the API and in composer.json. Lowercase letters, digits and hyphens, starting with a letter.') }}</flux:text>
    <flux:error name="slug" />
</flux:field>

<flux:field>
    <flux:label>{{ __('Notes') }}</flux:label>
    <flux:textarea wire:model="notes" rows="4" />
    <flux:error name="notes" />
</flux:field>

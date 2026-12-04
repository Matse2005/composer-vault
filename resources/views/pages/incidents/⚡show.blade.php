<?php

use App\Actions\Vault\SaveIncident;
use App\Models\Incident;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Incident')] class extends Component {
    #[Locked]
    public string $incidentId = '';

    public string $title = '';

    public string $detectedAt = '';

    public string $notes = '';

    public function mount(Incident $incident): void
    {
        $this->incidentId = $incident->id;
        $this->title = $incident->title;
        $this->detectedAt = $incident->detected_at->format('Y-m-d\TH:i');
        $this->notes = (string) $incident->notes;
    }

    #[Computed]
    public function incident(): Incident
    {
        return Incident::query()->findOrFail($this->incidentId);
    }

    public function save(SaveIncident $saveIncident): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'detectedAt' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $saveIncident->handle($this->incident, $this->title, Carbon::parse($this->detectedAt), $this->incident->closed_at, $this->notes, auth()->user());

        unset($this->incident);
        Flux::toast(__('Incident saved.'));
    }

    public function close(SaveIncident $saveIncident): void
    {
        $saveIncident->handle($this->incident, $this->incident->title, $this->incident->detected_at, now(), $this->incident->notes, auth()->user());

        unset($this->incident);
        Flux::modals()->close();
        Flux::toast(__('Incident closed.'));
    }
}; ?>

<section class="w-full space-y-6">
    <x-vault.page-header :title="$this->incident->title" :description="__('Detected :time', ['time' => $this->incident->detected_at->format('Y-m-d H:i')])">
        <x-slot:breadcrumbs>
            <flux:breadcrumbs>
                <flux:breadcrumbs.item :href="route('incidents')" wire:navigate>{{ __('Incidents') }}</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>{{ $this->incident->title }}</flux:breadcrumbs.item>
            </flux:breadcrumbs>
        </x-slot:breadcrumbs>
        <x-slot:actions>
            <flux:badge :color="$this->incident->closed_at ? 'zinc' : 'red'" data-test="incident-status">{{ $this->incident->closed_at ? __('Closed') : __('Open') }}</flux:badge>
            @unless ($this->incident->closed_at)
                <flux:modal.trigger name="close-incident"><flux:button>{{ __('Close incident') }}</flux:button></flux:modal.trigger>
            @endunless
        </x-slot:actions>
    </x-vault.page-header>

    <div class="flex flex-wrap items-start gap-6">
        <form wire:submit="save" class="min-w-0 flex-[2_1_480px] space-y-5 rounded-panel border border-border bg-surface p-5 shadow-panel">
            <flux:heading size="lg" level="2">{{ __('Edit incident') }}</flux:heading>
            <flux:input wire:model="title" :label="__('Title')" required />
            <flux:input wire:model="detectedAt" type="datetime-local" :label="__('Detected at')" required />
            <flux:textarea wire:model="notes" rows="6" :label="__('Notes')" :description="__('Notes are not written to the audit log. Keep names out of them when you can.')" />
            <flux:error name="title" /><flux:error name="detectedAt" />
            <div class="flex justify-end">
                <flux:button type="submit" variant="primary">{{ __('Save incident') }}</flux:button>
            </div>
        </form>

        <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-6">
            <section class="space-y-3 rounded-panel border border-border bg-surface p-5 shadow-panel" data-test="reference-times">
                <flux:heading size="lg" level="2">{{ __('Reference times') }}</flux:heading>
                <ul class="space-y-1 text-small">
                    @foreach ($this->incident->referenceTimes() as $label => $time)
                        <li class="flex items-center justify-between gap-3">
                            <span>{{ __($label) }}: <span class="font-mono text-caption">{{ $time->format('Y-m-d H:i') }}</span></span>
                            <flux:badge size="sm" :color="$time->isPast() ? 'zinc' : 'amber'">{{ $time->isPast() ? __('Past') : __('Ahead') }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
                <flux:text class="text-xs">
                    {{ __('These are counted from the time of detection, as points to check your reporting duties against. Whether and to whom an incident must be reported is decided by your company and the applicable law. The time limits were not checked against the text of the directive by this software, so confirm them yourself.') }}
                </flux:text>
            </section>

            <section class="space-y-3 rounded-panel border border-border bg-surface p-5 shadow-panel">
                <flux:heading size="lg" level="2">{{ __('Timeline export') }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" :href="route('incidents.timeline', [$this->incident, 'json'])" icon="arrow-down-tray">{{ __('Timeline as JSON') }}</flux:button>
                    <flux:button size="sm" :href="route('incidents.timeline', [$this->incident, 'csv'])" icon="arrow-down-tray">{{ __('Timeline as CSV') }}</flux:button>
                </div>
            </section>
        </div>
    </div>

    <flux:modal name="close-incident" class="w-full md:w-[30rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Close this incident?') }}</flux:heading>
                <flux:text class="mt-2">{{ __('The closing time is set to now.') }}</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button wire:click="close" variant="primary">{{ __('Close incident') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</section>

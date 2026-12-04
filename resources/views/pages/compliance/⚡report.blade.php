<?php

use App\Vault\Compliance\ComplianceReport;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Compliance report')] class extends Component {
    /**
     * @return list<array{control: string, status: App\Enums\ControlStatus, evidence: string, supports: string}>
     */
    public function controls(): array
    {
        return app(ComplianceReport::class)->controls();
    }

    /**
     * @return array<string, string>
     */
    public function sources(): array
    {
        return app(ComplianceReport::class)->settingSources();
    }

    /**
     * The number of controls per status.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $statuses = array_map(fn (array $row): string => $row['status']->value, $this->controls());

        return [
            'in_place' => count(array_keys($statuses, 'in_place', true)),
            'partly' => count(array_keys($statuses, 'partly', true)),
            'not_in_place' => count(array_keys($statuses, 'not_in_place', true)),
        ];
    }
}; ?>

<section class="w-full space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <h1 class="text-[26px] font-semibold leading-8 tracking-[-0.02em]">{{ __('Compliance report') }}</h1>
            <p class="text-ink-muted" data-test="disclaimer">{{ \App\Vault\Compliance\ComplianceReport::DISCLAIMER }}</p>
            <p class="text-small text-ink-subtle">{{ __('Composer Vault :version, :date. The topics are named without article numbers because this software did not check the article texts.', ['version' => config('vault.version'), 'date' => now()->format('Y-m-d')]) }}</p>
        </div>
        <flux:button class="print:hidden" icon="printer" x-on:click="window.print()">{{ __('Print') }}</flux:button>
    </header>

    @php($counts = $this->counts())
    <div class="grid gap-4 sm:grid-cols-3" data-test="control-tiles">
        <x-vault.stat-tile icon="check-circle" :label="__('In place')" :value="$counts['in_place']" value-test="in-place-count" />
        <x-vault.stat-tile icon="exclamation-circle" :label="__('Partly')" :value="$counts['partly']" value-test="partly-count" />
        <x-vault.stat-tile icon="x-circle" :label="__('Not in place')" :value="$counts['not_in_place']" value-test="not-in-place-count" :danger="$counts['not_in_place'] > 0" />
    </div>

    <section class="overflow-hidden rounded-panel border border-border bg-surface shadow-panel" data-test="controls">
        @foreach ($this->controls() as $row)
            <div wire:key="control-{{ $loop->index }}" class="flex flex-wrap items-start gap-3 border-b border-border px-4 py-3 last:border-b-0">
                <div class="w-28 flex-none">
                    <flux:badge size="sm" :color="match ($row['status']->value) { 'in_place' => 'green', 'partly' => 'amber', default => 'red' }">{{ __($row['status']->label()) }}</flux:badge>
                </div>
                <div class="min-w-0 flex-1 space-y-0.5">
                    <div class="font-medium">{{ __($row['control']) }}</div>
                    <div class="text-small text-ink-muted">{{ $row['evidence'] }}</div>
                    <div class="text-caption text-ink-subtle">{{ __($row['supports']) }}</div>
                </div>
            </div>
        @endforeach
    </section>

    <div class="space-y-2">
        <flux:heading size="lg" level="2">{{ __('Where the settings come from') }}</flux:heading>
        <flux:text class="text-xs">{{ __('For each security-relevant setting: set by the environment, by the dashboard, or at its default.') }}</flux:text>
        <ul class="grid gap-x-8 gap-y-1 text-sm sm:grid-cols-2">
            @foreach ($this->sources() as $key => $source)
                <li wire:key="source-{{ $key }}" class="flex justify-between border-b border-border py-1"><span class="font-mono text-xs">{{ $key }}</span><span>{{ __($source) }}</span></li>
            @endforeach
        </ul>
    </div>
</section>

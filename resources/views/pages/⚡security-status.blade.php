<?php

use App\Vault\Health\HealthRunner;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security status')] class extends Component {
    /**
     * The latest stored run, or null when no check has run yet.
     *
     * @return array{finished_at: DateTimeInterface, rows: array<int, array{name: string, label: string, status: string, summary: string, fix: string}>}|null
     */
    #[Computed]
    public function report(): ?array
    {
        return app(HealthRunner::class)->latest();
    }

    /**
     * The checks with the failed and the warning ones first.
     *
     * @return array<int, array{name: string, label: string, status: string, summary: string, fix: string}>
     */
    #[Computed]
    public function rows(): array
    {
        $rows = $this->report['rows'] ?? [];

        usort($rows, fn (array $a, array $b): int => $this->rank($a['status']) <=> $this->rank($b['status']));

        return $rows;
    }

    /**
     * The number of checks per group: passed, warnings and failed.
     *
     * @return array{passed: int, warnings: int, failed: int}
     */
    #[Computed]
    public function counts(): array
    {
        $statuses = array_column($this->report['rows'] ?? [], 'status');

        return [
            'passed' => count(array_filter($statuses, fn (string $status): bool => $status === 'ok')),
            'warnings' => count(array_filter($statuses, fn (string $status): bool => $status === 'warning')),
            'failed' => count(array_filter($statuses, fn (string $status): bool => in_array($status, ['failed', 'crashed'], true))),
        ];
    }

    /**
     * Run every check now, including the audit chain, and show the new results.
     */
    public function runChecks(HealthRunner $runner): void
    {
        $runner->runFresh();

        unset($this->report, $this->rows, $this->counts);
    }

    public function statusColor(string $status): string
    {
        return match ($status) {
            'ok' => 'green',
            'warning' => 'amber',
            'failed', 'crashed' => 'red',
            default => 'zinc',
        };
    }

    private function rank(string $status): int
    {
        return match ($status) {
            'failed', 'crashed' => 0,
            'warning' => 1,
            'ok' => 3,
            default => 2,
        };
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Security status')">
        <x-slot:actions>
            <flux:button wire:click="runChecks" icon="arrow-path" wire:loading.attr="disabled" wire:target="runChecks">
                {{ __('Run all checks now') }}
            </flux:button>
        </x-slot:actions>
    </x-vault.page-header>

    @if ($this->report === null)
        <x-vault.band>
            <x-vault.empty-state icon="shield-check" :title="__('No checks have run yet')" :text="__('No checks have run yet. Run them now, or wait for the scheduler.')" />
        </x-vault.band>
    @else
        <x-vault.band class="p-0!">
            <div class="px-6 py-4 sm:px-10">
                <flux:text data-test="finished-at" title="{{ $this->report['finished_at']->format('Y-m-d H:i:s') }}">
                    {{ __('Last run :time', ['time' => $this->report['finished_at']->diffForHumans()]) }}.
                    {{ __('The results of the health checks. Run them from the console with') }} <span class="font-mono text-caption">vault:doctor</span>.
                </flux:text>
            </div>
        </x-vault.band>

        <x-vault.band class="p-0!">
            <div class="grid gap-px bg-border sm:grid-cols-3" data-test="check-tiles">
                <x-vault.stat-tile icon="check-circle" :label="__('Passed')" :value="$this->counts['passed']" value-test="passed-count" />
                <x-vault.stat-tile icon="exclamation-triangle" :label="__('Warnings')" :value="$this->counts['warnings']" value-test="warning-count" />
                <x-vault.stat-tile icon="x-circle" :label="__('Failed')" :value="$this->counts['failed']" value-test="failed-count" :danger="$this->counts['failed'] > 0" />
            </div>
        </x-vault.band>

        <x-vault.band class="p-0!" data-test="checks">
            @foreach ($this->rows as $row)
                <div wire:key="check-{{ $row['name'] }}" class="flex flex-wrap items-start gap-3 border-b border-border px-6 py-4 last:border-b-0 sm:px-10">
                    <div class="w-24 flex-none"><flux:badge size="sm" :color="$this->statusColor($row['status'])">{{ $row['status'] }}</flux:badge></div>
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <div class="font-medium">{{ $row['label'] }}</div>
                        <div class="text-small text-ink-muted">{{ $row['summary'] }}</div>
                        @if ($row['fix'] !== '')
                            <div class="text-small text-warning">{{ __('Fix: :fix', ['fix' => $row['fix']]) }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-vault.band>
    @endif
</section>

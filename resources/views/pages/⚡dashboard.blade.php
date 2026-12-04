<?php

use App\Enums\AccessResult;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\Credential;
use App\Models\Incident;
use App\Models\Project;
use App\Vault\Health\AccessReviewCheck;
use App\Vault\Health\HealthRunner;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function projectCount(): int
    {
        return Project::query()->visibleTo(auth()->user())->count();
    }

    #[Computed]
    public function credentialCount(): int
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(Credential::query(), auth()->user())->count();
    }

    #[Computed]
    public function activeTokenCount(): int
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(AccessToken::query()->active(), auth()->user())->count();
    }

    #[Computed]
    public function expiringTokenCount(): int
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(AccessToken::query()->active()->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(7)), auth()->user())->count();
    }

    #[Computed]
    public function successfulRequestCount(): int
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(AccessLog::query(), auth()->user())
            ->where('result', AccessResult::Ok->value)
            ->where('created_at', '>=', now()->subDay())
            ->count();
    }

    /**
     * Requests per hour over the last 24 hours, oldest hour first, for the small charts on the tiles.
     *
     * @return array{ok: array<int, int>, refused: array<int, int>}
     */
    #[Computed]
    public function hourlyRequests(): array
    {
        $start = now()->subHours(23)->startOfHour();
        $series = ['ok' => array_fill(0, 24, 0), 'refused' => array_fill(0, 24, 0)];

        \App\Vault\Authorization\ProjectVisibility::limit(AccessLog::query(), auth()->user())
            ->where('created_at', '>=', $start)
            ->get(['result', 'created_at'])
            ->each(function (AccessLog $log) use ($start, &$series): void {
                $hour = (int) $start->diffInHours($log->created_at->copy()->startOfHour());

                if ($hour >= 0 && $hour < 24) {
                    $series[$log->result === AccessResult::Ok ? 'ok' : 'refused'][$hour]++;
                }
            });

        return $series;
    }

    #[Computed]
    public function failedRequestCount(): int
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(AccessLog::query(), auth()->user())
            ->where('result', '!=', AccessResult::Ok->value)
            ->where('created_at', '>=', now()->subDay())
            ->count();
    }

    /**
     * The number of checks of the latest run that did not pass, or null when no check has run yet.
     */
    #[Computed]
    public function healthProblemCount(): ?int
    {
        $latest = app(HealthRunner::class)->latest();

        return $latest === null ? null : HealthRunner::problemCount($latest['rows']);
    }

    /**
     * One line about the latest health run.
     */
    #[Computed]
    public function healthSummary(): string
    {
        $problems = $this->healthProblemCount;

        if ($problems === null) {
            return __('No health results yet, see Security status');
        }

        return $problems === 0
            ? __('All checks pass')
            : trans_choice(':count problem, see Security status|:count problems, see Security status', $problems);
    }

    /**
     * @return Collection<int, Incident>
     */
    #[Computed]
    public function openIncidents(): Collection
    {
        return Incident::query()->whereNull('closed_at')->orderByDesc('detected_at')->limit(5)->get();
    }

    #[Computed]
    public function accessReviewDue(): bool
    {
        return app(AccessReviewCheck::class)->run()->status->value === 'warning';
    }

    /**
     * @return Collection<int, AccessLog>
     */
    #[Computed]
    public function recentFailures(): Collection
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(AccessLog::query(), auth()->user())
            ->with(['accessToken:id,token_prefix', 'project:id,slug'])
            ->where('result', '!=', AccessResult::Ok->value)
            ->latest('created_at')
            ->latest('id')
            ->limit(10)
            ->get();
    }
}; ?>

<section class="w-full space-y-6">
    <header class="space-y-1">
        <h1 class="text-[26px] font-semibold leading-8 tracking-[-0.02em]">{{ __('Dashboard') }}</h1>
        <p class="text-ink-muted">{{ __('What happened in the last 24 hours across all projects.') }}</p>
    </header>

    @if ($this->healthProblemCount)
        <flux:callout variant="warning" icon="exclamation-triangle" data-test="health-callout">
            <flux:callout.heading>{{ trans_choice(':count check needs attention|:count checks need attention', $this->healthProblemCount) }}</flux:callout.heading>
            <flux:callout.text>
                <flux:link :href="route('security-status')" wire:navigate>{{ __('Open Security status') }}</flux:link>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));" data-test="stat-tiles">
        <x-vault.stat-tile icon="folder" :href="route('projects.index')" :label="__('Projects')" :value="$this->projectCount" value-test="project-count">
            <span data-test="credential-count">{{ $this->credentialCount }}</span> {{ __('credentials in total') }}
        </x-vault.stat-tile>
        <x-vault.stat-tile icon="key" :href="route('projects.index')" :label="__('Active tokens')" :value="$this->activeTokenCount" value-test="active-token-count">
            <span data-test="expiring-token-count">{{ $this->expiringTokenCount }}</span> {{ __('expire within 7 days') }}
        </x-vault.stat-tile>
        <x-vault.stat-tile icon="arrow-down-tray" :series="$this->hourlyRequests['ok']" :href="route('logs.access')" :label="__('Successful fetches (24 hours)')" :value="$this->successfulRequestCount" value-test="successful-request-count" />
        <x-vault.stat-tile icon="shield-exclamation" :series="$this->hourlyRequests['refused']" :href="route('logs.access')" :label="__('Refused requests (24 hours)')" :value="$this->failedRequestCount" value-test="failed-request-count" :danger="$this->failedRequestCount > 0" />
    </div>

    <div class="flex items-center gap-2.5 rounded-card border border-border bg-surface px-4 py-2.5 text-small text-ink-muted shadow-panel">
        <flux:icon.shield-check class="size-4 text-accent" />
        <flux:link :href="route('security-status')" wire:navigate data-test="health-summary" class="text-small">{{ $this->healthSummary }}</flux:link>
    </div>

    @can('incidents.manage')
        @if ($this->openIncidents->isNotEmpty())
            <x-vault.panel :title="__('Open incidents')" flush data-test="open-incidents">
                @foreach ($this->openIncidents as $incident)
                    <div wire:key="incident-{{ $incident->id }}" class="flex items-center justify-between gap-3 border-b border-border px-5 py-3 last:border-b-0">
                        <flux:link :href="route('incidents')" wire:navigate>{{ $incident->title }}</flux:link>
                        <span class="text-small text-ink-subtle" title="{{ $incident->detected_at }}">{{ __('Detected :time', ['time' => $incident->detected_at->diffForHumans()]) }}</span>
                    </div>
                @endforeach
            </x-vault.panel>
        @endif
    @endcan

    @can('compliance.manage')
        @if ($this->accessReviewDue)
            <flux:callout variant="warning" icon="clipboard-document-check" data-test="access-review-due">
                <flux:callout.heading>{{ __('Access review due') }}</flux:callout.heading>
                <flux:callout.text>
                    <flux:link :href="route('compliance.access-review')" wire:navigate>{{ __('Open the access review') }}</flux:link>
                </flux:callout.text>
            </flux:callout>
        @endif
    @endcan

    <x-vault.panel :title="__('Recent failed API requests')" flush data-test="recent-failures">
        <x-slot:actions>
            <flux:link :href="route('logs.access')" wire:navigate class="text-small">{{ __('Open access log') }}</flux:link>
        </x-slot:actions>

        @if ($this->recentFailures->isEmpty())
            <flux:text class="p-5">{{ __('No failed API requests.') }}</flux:text>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-start [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-4 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-4 [&_td]:py-3 [&_thead]:bg-surface-sunken">
                    <thead>
                        <tr>
                            <th class="text-start">{{ __('Result') }}</th>
                            <th class="text-start">{{ __('Project') }}</th>
                            <th class="text-start">{{ __('Token') }}</th>
                            <th class="text-start">{{ __('IP') }}</th>
                            <th class="text-start">{{ __('Time') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($this->recentFailures as $log)
                            <tr wire:key="failure-{{ $log->id }}">
                                <td><span class="inline-flex rounded-control bg-danger-soft px-2 py-0.5 font-mono text-caption text-danger">{{ $log->result->value }}</span></td>
                                <td class="font-mono text-small">{{ $log->project?->slug ?? $log->requested_slug ?? '-' }}</td>
                                <td class="font-mono text-small">{{ $log->accessToken?->token_prefix ?? '-' }}</td>
                                <td class="font-mono text-small">{{ $log->ip }}</td>
                                <td class="text-ink-subtle" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-vault.panel>
</section>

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

<section class="w-full">
    <x-vault.page-header :title="__('Dashboard')" :description="__('What happened in the last 24 hours across all projects.')" />

    @if ($this->healthProblemCount)
        <x-vault.band class="p-0!" data-test="health-callout">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 px-6 py-4 sm:px-10">
                <flux:icon.exclamation-triangle class="size-5 text-warning" />
                <span class="font-semibold">{{ trans_choice(':count check needs attention|:count checks need attention', $this->healthProblemCount) }}</span>
                <flux:link :href="route('security-status')" wire:navigate>{{ __('Open Security status') }}</flux:link>
            </div>
        </x-vault.band>
    @endif

    <x-vault.band class="p-0!">
        <div class="grid gap-px bg-border" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));" data-test="stat-tiles">
            <x-vault.stat-tile icon="folder" :href="route('projects.index')" :label="__('Projects')" :value="$this->projectCount" value-test="project-count">
                <span data-test="credential-count">{{ $this->credentialCount }}</span> {{ __('credentials in total') }}
            </x-vault.stat-tile>
            <x-vault.stat-tile icon="key" :href="route('projects.index')" :label="__('Active tokens')" :value="$this->activeTokenCount" value-test="active-token-count">
                <span data-test="expiring-token-count">{{ $this->expiringTokenCount }}</span> {{ __('expire within 7 days') }}
            </x-vault.stat-tile>
            <x-vault.stat-tile icon="arrow-down-tray" :series="$this->hourlyRequests['ok']" :href="route('logs.access')" :label="__('Successful fetches (24 hours)')" :value="$this->successfulRequestCount" value-test="successful-request-count" />
            <x-vault.stat-tile icon="shield-exclamation" :series="$this->hourlyRequests['refused']" :href="route('logs.access')" :label="__('Refused requests (24 hours)')" :value="$this->failedRequestCount" value-test="failed-request-count" :danger="$this->failedRequestCount > 0" />
        </div>
    </x-vault.band>

    <x-vault.band class="p-0!">
        <div class="flex items-center gap-3 px-6 py-4 text-small text-ink-muted sm:px-10">
            <flux:icon.shield-check class="size-4 text-accent" />
            <flux:link :href="route('security-status')" wire:navigate data-test="health-summary" class="text-small">{{ $this->healthSummary }}</flux:link>
        </div>
    </x-vault.band>

    @can('incidents.manage')
        @if ($this->openIncidents->isNotEmpty())
            <x-vault.band class="p-0!">
                <x-vault.project-panel :title="__('Open incidents')" class="border-b-0" data-test="open-incidents">
                    @foreach ($this->openIncidents as $incident)
                        <div wire:key="incident-{{ $incident->id }}" class="flex items-center justify-between gap-3 border-b border-border px-6 py-3 last:border-b-0 sm:px-10">
                            <flux:link :href="route('incidents')" wire:navigate>{{ $incident->title }}</flux:link>
                            <span class="text-small text-ink-subtle" title="{{ $incident->detected_at }}">{{ __('Detected :time', ['time' => $incident->detected_at->diffForHumans()]) }}</span>
                        </div>
                    @endforeach
                </x-vault.project-panel>
            </x-vault.band>
        @endif
    @endcan

    @can('compliance.manage')
        @if ($this->accessReviewDue)
            <x-vault.band class="p-0!" data-test="access-review-due">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 px-6 py-4 sm:px-10">
                    <flux:icon.clipboard-document-check class="size-5 text-warning" />
                    <span class="font-semibold">{{ __('Access review due') }}</span>
                    <flux:link :href="route('compliance.access-review')" wire:navigate>{{ __('Open the access review') }}</flux:link>
                </div>
            </x-vault.band>
        @endif
    @endcan

    <x-vault.band class="p-0!">
        <x-vault.project-panel :title="__('Recent failed API requests')" class="border-b-0" data-test="recent-failures">
            <x-slot:actions>
                <flux:link :href="route('logs.access')" wire:navigate class="text-small">{{ __('Open access log') }}</flux:link>
            </x-slot:actions>

            @if ($this->recentFailures->isEmpty())
                <flux:text class="px-6 py-5 sm:px-10">{{ __('No failed API requests.') }}</flux:text>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-start [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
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
                                    <td><span class="inline-flex rounded-sm bg-danger-soft px-2 py-0.5 font-mono text-caption text-danger">{{ $log->result->value }}</span></td>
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
        </x-vault.project-panel>
    </x-vault.band>
</section>

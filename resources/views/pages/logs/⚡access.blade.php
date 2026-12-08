<?php

use App\Enums\AccessResult;
use App\Models\AccessLog;
use App\Models\AccessToken;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Access log')] class extends Component {
    use WithPagination;

    #[Url]
    public string $result = '';

    #[Url]
    public string $token = '';

    #[Url]
    public string $project = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function clearFilters(): void
    {
        $this->reset('result', 'token', 'project', 'from', 'to', 'search');
        $this->resetPage();
    }

    /**
     * The active filters, for the removable chips above the table.
     *
     * @return array<int, array{property: string, label: string}>
     */
    #[Computed]
    public function chips(): array
    {
        $chips = [];

        if (trim($this->search) !== '') {
            $chips[] = ['property' => 'search', 'label' => __('Search: :value', ['value' => $this->search])];
        }
        if (AccessResult::tryFrom($this->result) !== null) {
            $chips[] = ['property' => 'result', 'label' => __('Result: :value', ['value' => $this->result])];
        }
        if ($this->project !== '' && ($project = $this->projects->firstWhere('id', $this->project))) {
            $chips[] = ['property' => 'project', 'label' => __('Project: :value', ['value' => $project->slug])];
        }
        if ($this->token !== '' && ($token = $this->tokens->firstWhere('id', $this->token))) {
            $chips[] = ['property' => 'token', 'label' => __('Token: :value', ['value' => $token->name])];
        }
        if ($this->day($this->from) !== null) {
            $chips[] = ['property' => 'from', 'label' => __('From :value', ['value' => $this->from])];
        }
        if ($this->day($this->to) !== null) {
            $chips[] = ['property' => 'to', 'label' => __('To :value', ['value' => $this->to])];
        }

        return $chips;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['result', 'token', 'project', 'from', 'to', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Read a Y-m-d day, or null when the value is not a real date.
     */
    private function day(string $value): ?CarbonImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    /**
     * @return LengthAwarePaginator<int, AccessLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $result = AccessResult::tryFrom($this->result);
        $from = $this->day($this->from);
        $to = $this->day($this->to);

        return \App\Vault\Authorization\ProjectVisibility::limit(AccessLog::query(), auth()->user())
            ->with(['accessToken:id,project_id,token_prefix', 'project:id,slug'])
            ->when(trim($this->search) !== '', function ($query): void {
                $term = '%'.strtr(trim($this->search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

                $query->where(fn ($query) => $query
                    ->whereRaw("lower(ip) like lower(?) escape '!'", [$term])
                    ->orWhereRaw("lower(user_agent) like lower(?) escape '!'", [$term])
                    ->orWhereIn('access_token_id', AccessToken::query()->whereRaw("lower(token_prefix) like lower(?) escape '!'", [$term])->select('id')));
            })
            ->when($result !== null, fn ($query) => $query->where('result', $result->value))
            ->when($this->token !== '', fn ($query) => $query->where('access_token_id', $this->token))
            ->when($this->project !== '', fn ($query) => $query->where('project_id', $this->project))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to->endOfDay()))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25);
    }

    /**
     * @return Collection<int, AccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return \App\Vault\Authorization\ProjectVisibility::limit(AccessToken::query(), auth()->user())->orderBy('name')->get(['id', 'name', 'token_prefix']);
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'slug']);
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Access log')" :description="__('Every API request from a server, newest first.')" />

    <div class="-mx-6 grid gap-4 border-b border-border px-6 py-4 sm:-mx-10 sm:grid-cols-2 sm:px-10 xl:grid-cols-7">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :aria-label="__('Search the access log')" :placeholder="__('IP, token prefix or user agent')" clearable class="xl:col-span-2" />

        <flux:select wire:model.live="result" :aria-label="__('Filter on result')">
            <flux:select.option value="">{{ __('All results') }}</flux:select.option>
            @foreach (AccessResult::cases() as $case)
                <flux:select.option value="{{ $case->value }}">{{ $case->value }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="token" :aria-label="__('Filter on token')">
            <flux:select.option value="">{{ __('All tokens') }}</flux:select.option>
            @foreach ($this->tokens as $tokenOption)
                <flux:select.option value="{{ $tokenOption->id }}">{{ $tokenOption->name }} (cv_{{ $tokenOption->token_prefix }}...)</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="project" :aria-label="__('Filter on project')">
            <flux:select.option value="">{{ __('All projects') }}</flux:select.option>
            @foreach ($this->projects as $projectOption)
                <flux:select.option value="{{ $projectOption->id }}">{{ $projectOption->name }} ({{ $projectOption->slug }})</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model.live="from" type="date" :aria-label="__('From')" />
        <flux:input wire:model.live="to" type="date" :aria-label="__('To')" />
    </div>

    <x-vault.filter-chips :chips="$this->chips" />

    <div class="-mx-6 overflow-hidden border-b border-border bg-surface sm:-mx-10" data-test="log-panel"><div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-start text-small [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
            <thead>
                <tr class="bg-surface-sunken text-caption text-ink-subtle">
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Time') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Result') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Token') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Project') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('IP') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('User agent') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($this->logs as $log)
                    <tr wire:key="log-{{ $log->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-ink-muted" title="{{ $log->created_at }}">{{ $log->created_at->diffForHumans() }}</td>
                        <td class="px-4 py-3"><span class="inline-flex rounded-control px-2 py-0.5 font-mono text-caption {{ $log->result->value === 'ok' ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger' }}">{{ $log->result->value }}</span></td>
                        <td class="px-4 py-3 font-mono text-caption">
                            @if ($log->accessToken)
                                @can('tokens.manage')
                                    <flux:link :href="route('tokens.show', [$log->accessToken->project_id, $log->accessToken])" wire:navigate>cv_{{ $log->accessToken->token_prefix }}...</flux:link>
                                @else
                                    cv_{{ $log->accessToken->token_prefix }}...
                                @endcan
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-caption">{{ $log->project?->slug ?? $log->requested_slug ?? '-' }}</td>
                        <td class="px-4 py-3 font-mono text-caption">{{ $log->ip }}</td>
                        <td class="max-w-[240px] truncate px-4 py-3 text-ink-subtle" title="{{ $log->user_agent }}">{{ Str::limit((string) $log->user_agent, 60) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-ink-muted" data-test="table-empty">
                            {{ __('No requests match. The API writes one row for every request to the composer-auth endpoint.') }}
                            @if (count($this->chips) > 0)
                                <button type="button" wire:click="clearFilters" class="ms-1 underline">{{ __('Clear filters') }}</button>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
        <x-vault.pagination-bar :paginator="$this->logs" class="border-t border-border px-6 py-3 sm:px-10" />
    </div>
</section>

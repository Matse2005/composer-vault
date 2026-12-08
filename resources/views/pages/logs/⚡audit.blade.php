<?php

use App\Enums\AuditAction;
use App\Models\AccessToken;
use App\Models\AuditEntry;
use App\Models\Credential;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use App\Vault\Audit\AuditChainVerifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Audit log')] class extends Component {
    use WithPagination;

    #[Url]
    public string $action = '';

    /** An admin id, "system" for entries without a causer, or empty for everyone. */
    #[Url]
    public string $actor = '';

    #[Url]
    public string $subjectType = '';

    public ?string $verification = null;

    public function clearFilters(): void
    {
        $this->reset('action', 'actor', 'subjectType');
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

        if (AuditAction::tryFrom($this->action) !== null) {
            $chips[] = ['property' => 'action', 'label' => __('Action: :value', ['value' => $this->action])];
        }
        if ($this->actor === 'system') {
            $chips[] = ['property' => 'actor', 'label' => __('User: :value', ['value' => __('System')])];
        } elseif (ctype_digit($this->actor) && ($admin = $this->admins->firstWhere('id', (int) $this->actor))) {
            $chips[] = ['property' => 'actor', 'label' => __('User: :value', ['value' => $admin->name])];
        }
        if (isset($this->subjectTypes()[$this->subjectType])) {
            $chips[] = ['property' => 'subjectType', 'label' => __('Subject: :value', ['value' => $this->subjectType])];
        }

        return $chips;
    }

    public bool $chainBroken = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['action', 'actor', 'subjectType'], true)) {
            $this->resetPage();
        }
    }

    /**
     * The subject types that can be filtered on, by short name.
     *
     * @return array<string, class-string<Model>>
     */
    public function subjectTypes(): array
    {
        return [
            'Project' => Project::class,
            'Credential' => Credential::class,
            'AccessToken' => AccessToken::class,
            'Invitation' => Invitation::class,
            'User' => User::class,
        ];
    }

    /**
     * @return LengthAwarePaginator<int, AuditEntry>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        $action = AuditAction::tryFrom($this->action);
        $subjectClass = $this->subjectTypes()[$this->subjectType] ?? null;

        return \App\Vault\Authorization\ProjectVisibility::limitAuditEntries(AuditEntry::query(), auth()->user())
            ->with(['causer', 'subject'])
            ->where('log_name', 'audit')
            ->when($action !== null, fn ($query) => $query->where('event', $action->value))
            ->when($this->actor === 'system', fn ($query) => $query->whereNull('causer_id'))
            ->when(ctype_digit($this->actor), fn ($query) => $query->where('causer_type', User::class)->where('causer_id', (int) $this->actor))
            ->when($subjectClass !== null, fn ($query) => $query->where('subject_type', $subjectClass))
            ->orderByDesc('sequence')
            ->paginate(25);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function admins(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Run the hash chain verifier and show the outcome. The page only reads: it never changes an entry.
     */
    public function verifyChain(AuditChainVerifier $verifier): void
    {
        $brokenAt = $verifier->verify();

        $this->chainBroken = $brokenAt !== null;
        $this->verification = $brokenAt === null
            ? __('Chain intact (:count)', ['count' => AuditEntry::query()->count().' '.Str::plural('entry', AuditEntry::query()->count())])
            : __('Chain broken at entry :sequence', ['sequence' => $brokenAt]);
    }

    /**
     * A readable name for the subject of an entry: its current name when it still exists, otherwise the label that
     * was stored with the entry.
     */
    public function subjectLabel(AuditEntry $entry): string
    {
        $subject = $entry->subject;

        return match (true) {
            $subject instanceof Project => $subject->slug,
            $subject instanceof Credential, $subject instanceof AccessToken, $subject instanceof User => $subject->name,
            $subject instanceof Invitation => __('Invitation'),
            default => (string) ($entry->properties['subject_label'] ?? $entry->subject_id),
        };
    }

    /**
     * The page of an existing subject, or null when there is none.
     */
    public function subjectUrl(?Model $subject): ?string
    {
        $user = auth()->user();
        $canProjects = $user?->can('projects.manage') === true;
        $canCredentials = $user?->can('credentials.manage') === true;
        $canTokens = $user?->can('tokens.manage') === true;
        $canManageAdmins = $user?->can('admins.view') === true;

        return match (true) {
            $subject instanceof Project && $canProjects => route('projects.show', $subject),
            $subject instanceof Credential && $canCredentials => route('projects.show', $subject->project_id),
            $subject instanceof AccessToken && $canTokens => route('tokens.show', [$subject->project_id, $subject]),
            ($subject instanceof Invitation || $subject instanceof User) && $canManageAdmins => route('admins.index'),
            default => null,
        };
    }
}; ?>

<section class="w-full">
    <x-vault.page-header :title="__('Audit log')" :description="__('Every change made by a user, in order. Entries are chained, so edits and deletions are detected.')">
        <x-slot:actions>
            <flux:button wire:click="verifyChain" icon="shield-check">{{ __('Verify chain') }}</flux:button>
        </x-slot:actions>
    </x-vault.page-header>

    @if ($verification)
        <div class="-mx-6 border-b border-border px-6 py-3 sm:-mx-10 sm:px-10">
        <flux:callout :variant="$chainBroken ? 'danger' : 'success'" :icon="$chainBroken ? 'x-circle' : 'check-circle'" data-test="chain-verification">
            <flux:callout.heading>{{ $verification }}</flux:callout.heading>
        </flux:callout>
        </div>
    @endif

    <div class="-mx-6 grid gap-4 border-b border-border px-6 py-4 sm:-mx-10 sm:grid-cols-3 sm:px-10">
        <flux:select wire:model.live="action" :aria-label="__('Filter on action')">
            <flux:select.option value="">{{ __('All actions') }}</flux:select.option>
            @foreach (AuditAction::cases() as $case)
                <flux:select.option value="{{ $case->value }}">{{ $case->value }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="actor" :aria-label="__('Filter on user')">
            <flux:select.option value="">{{ __('Everyone') }}</flux:select.option>
            <flux:select.option value="system">{{ __('System') }}</flux:select.option>
            @foreach ($this->admins as $admin)
                <flux:select.option value="{{ $admin->id }}">{{ $admin->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="subjectType" :aria-label="__('Filter on subject')">
            <flux:select.option value="">{{ __('All subjects') }}</flux:select.option>
            @foreach (array_keys($this->subjectTypes()) as $type)
                <flux:select.option value="{{ $type }}">{{ $type }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <x-vault.filter-chips :chips="$this->chips" />

    <div class="-mx-6 overflow-hidden border-b border-border bg-surface sm:-mx-10" data-test="log-panel"><div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-start text-small [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
            <thead>
                <tr class="bg-surface-sunken text-caption text-ink-subtle">
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">#</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Time') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Actor') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Action') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Subject') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('IP') }}</th>
                </tr>
            </thead>
            @forelse ($this->entries as $entry)
                <tbody wire:key="entry-{{ $entry->id }}" x-data="toggleRow" class="border-t border-border">
                    <tr class="cursor-pointer hover:bg-surface-hover" x-on:click="toggle()">
                        <td class="px-4 py-3 font-mono text-caption">#{{ $entry->sequence }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-ink-muted" title="{{ $entry->created_at }}">{{ $entry->created_at->diffForHumans() }}</td>
                        <td class="px-4 py-3">{{ $entry->causer?->name ?? __('System') }}</td>
                        <td class="px-4 py-3"><span class="inline-flex rounded-control bg-surface-hover px-2 py-0.5 font-mono text-caption">{{ $entry->event }}</span></td>
                        <td class="px-4 py-3">
                            @php($subjectUrl = $this->subjectUrl($entry->subject))
                            @if ($entry->subject_type)
                                <span class="text-ink-subtle">{{ class_basename($entry->subject_type) }}</span>
                                @if ($subjectUrl)
                                    <flux:link :href="$subjectUrl" wire:navigate>{{ $this->subjectLabel($entry) }}</flux:link>
                                @else
                                    {{ $this->subjectLabel($entry) }}
                                @endif
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-caption">{{ $entry->ip ?? '-' }}</td>
                    </tr>
                    <tr x-show="open" x-cloak>
                        <td colspan="6" class="bg-surface-sunken px-4 py-3">
                            <dl class="grid gap-x-6 gap-y-1 text-small sm:grid-cols-[12rem_1fr]" data-test="entry-changes">
                                @forelse ((array) $entry->properties as $key => $value)
                                    <dt class="font-mono text-caption text-ink-muted">{{ $key }}</dt>
                                    <dd class="font-mono text-caption">{{ is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</dd>
                                @empty
                                    <dd class="text-ink-muted sm:col-span-2">{{ __('No details were stored with this entry.') }}</dd>
                                @endforelse
                            </dl>
                        </td>
                    </tr>
                </tbody>
            @empty
                <tbody>
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-ink-muted" data-test="table-empty">
                            {{ __('No audit entries match. Every change made in the admin interface is recorded here.') }}
                            @if (count($this->chips) > 0)
                                <button type="button" wire:click="clearFilters" class="ms-1 underline">{{ __('Clear filters') }}</button>
                            @endif
                        </td>
                    </tr>
                </tbody>
            @endforelse
        </table>
        </div>
        <x-vault.pagination-bar :paginator="$this->entries" class="border-t border-border px-6 py-3 sm:px-10" />
    </div>
</section>

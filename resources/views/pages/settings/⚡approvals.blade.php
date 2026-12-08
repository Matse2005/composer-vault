<?php

use App\Actions\Vault\DecidePendingChange;
use App\Exceptions\Vault\ApprovalRefusedException;
use App\Models\PendingChange;
use App\Vault\Settings\ChangeApproval;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Approvals')] class extends Component {
    /**
     * @return Collection<int, PendingChange>
     */
    #[Computed]
    public function pending(): Collection
    {
        return PendingChange::query()->with('proposer:id,name')->where('status', 'pending')->where('expires_at', '>', now())->orderBy('expires_at')->get();
    }

    /**
     * @return Collection<int, PendingChange>
     */
    #[Computed]
    public function decided(): Collection
    {
        return PendingChange::query()->with('proposer:id,name')->where(fn ($query) => $query->where('status', '!=', 'pending')->orWhere('expires_at', '<=', now()))->latest()->limit(20)->get();
    }

    public function oneOwnerOnly(): bool
    {
        return app(ChangeApproval::class)->isOnWithOneOwner();
    }

    public function describe(PendingChange $change): string
    {
        return match ($change->kind) {
            'setting' => __('Setting :key', ['key' => $change->subject]).': '.(is_scalar($change->payload['value'] ?? null) ? json_encode($change->payload['value']) : '...'),
            'secret' => __('A new value for the secret :key (never shown)', ['key' => $change->subject]),
            'role' => __('The permissions of a role: :permissions', ['permissions' => implode(', ', (array) ($change->payload['permissions'] ?? []))]),
            'owner' => __('Giving the Owner role to admin #:id', ['id' => $change->subject]),
            default => $change->kind,
        };
    }

    public function approve(string $id, DecidePendingChange $decide): void
    {
        $this->decide(fn () => $decide->approve(PendingChange::query()->findOrFail($id), auth()->user()), __('Change approved and applied.'));
    }

    public function reject(string $id, DecidePendingChange $decide): void
    {
        $this->decide(fn () => $decide->reject(PendingChange::query()->findOrFail($id), auth()->user()), __('Change rejected.'));
    }

    private function decide(\Closure $action, string $message): void
    {
        $this->resetErrorBag();

        try {
            $action();
        } catch (ApprovalRefusedException $exception) {
            $this->addError('decision', $exception->getMessage());

            return;
        }

        unset($this->pending, $this->decided);
        Flux::toast($message);
    }
}; ?>

<x-vault.settings-layout :heading="__('Approvals')" :subheading="__('Critical changes wait here for an Owner other than the one who proposed them. A change that nobody decides within 24 hours expires.')">
    @if ($this->oneOwnerOnly())
        <div class="px-6 pt-4 sm:px-10">
            <flux:callout variant="secondary" icon="information-circle"><flux:callout.text>{{ __('Approval is on, but only one Owner is active, so changes apply directly. Invite a second Owner to use approvals.') }}</flux:callout.text></flux:callout>
        </div>
    @endif

    <div class="px-6 sm:px-10"><flux:error name="decision" /></div>

    <x-vault.settings-group>
        <x-vault.settings-row :label="__('Waiting')">
            <div class="flex w-full flex-col gap-3">
                @forelse ($this->pending as $change)
                    <div wire:key="pending-{{ $change->id }}" class="flex flex-wrap items-center justify-between gap-3 border border-border bg-surface px-4 py-3">
                        <div>
                            <div class="font-medium">{{ $this->describe($change) }}</div>
                            <div class="text-sm text-ink-muted">{{ __('Proposed by :name, expires :time', ['name' => $change->proposer?->name ?? __('a removed admin'), 'time' => $change->expires_at->diffForHumans()]) }}</div>
                        </div>
                        <div class="flex gap-2">
                            @if ($change->proposed_by !== auth()->id())
                                <flux:button size="sm" variant="primary" wire:click="approve('{{ $change->id }}')">{{ __('Approve') }}</flux:button>
                            @endif
                            <flux:button size="sm" wire:click="reject('{{ $change->id }}')">{{ $change->proposed_by === auth()->id() ? __('Withdraw') : __('Reject') }}</flux:button>
                        </div>
                    </div>
                @empty
                    <flux:text>{{ __('Nothing is waiting.') }}</flux:text>
                @endforelse
            </div>
        </x-vault.settings-row>
    </x-vault.settings-group>

    <x-vault.settings-group class="border-b-0">
        <x-vault.settings-row :label="__('Recently decided')">
            <div class="flex w-full flex-col gap-2">
                @forelse ($this->decided as $change)
                    <div wire:key="decided-{{ $change->id }}" class="flex justify-between border border-border px-4 py-2 text-sm">
                        <span>{{ $this->describe($change) }}</span>
                        <span>{{ $change->status === 'pending' ? __('expired') : __($change->status) }}</span>
                    </div>
                @empty
                    <flux:text>{{ __('No change was decided yet.') }}</flux:text>
                @endforelse
            </div>
        </x-vault.settings-row>
    </x-vault.settings-group>
</x-vault.settings-layout>
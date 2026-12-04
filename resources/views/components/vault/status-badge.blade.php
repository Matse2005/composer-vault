@props(['status', 'label' => null])

@php
    $map = [
        'active' => ['bg-success-soft text-success', 'check-circle', 'Active'],
        'ok' => ['bg-success-soft text-success', 'check-circle', 'OK'],
        'warning' => ['bg-warning-soft text-warning', 'exclamation-triangle', 'Warning'],
        'revoked' => ['bg-danger-soft text-danger', 'x-circle', 'Revoked'],
        'failed' => ['bg-danger-soft text-danger', 'x-circle', 'Failed'],
        'error' => ['bg-danger-soft text-danger', 'x-circle', 'Error'],
        'expired' => ['bg-surface-hover text-ink-muted', 'minus-circle', 'Expired'],
        'unknown' => ['bg-surface-hover text-ink-muted', 'question-mark-circle', 'Unknown'],
    ];
    [$classes, $icon, $text] = $map[$status] ?? $map['unknown'];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-caption font-medium ring-1 ring-inset ring-current/15', $classes]) }}>
    <flux:icon :name="$icon" class="size-3.5" />{{ $label ?? __($text) }}
</span>

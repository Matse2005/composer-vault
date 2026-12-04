@props(['empty' => null])

<div {{ $attributes->class('overflow-x-auto rounded-panel border border-border bg-surface shadow-panel') }}>
    <table class="w-full text-start text-small [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-4 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-4 [&_td]:py-3 [&_thead]:bg-surface-sunken">
        @isset($head)
            <thead class="bg-surface-sunken text-ink-muted">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody class="divide-y divide-border">
            @if ($slot->isEmpty() && $empty)
                <tr><td class="px-4 py-6 text-center text-ink-muted" data-test="table-empty">{{ $empty }}</td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>

@isset($pagination)
    <div class="mt-4">{{ $pagination }}</div>
@endisset
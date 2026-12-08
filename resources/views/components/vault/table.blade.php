@props(['empty' => null])

<div {{ $attributes->class('-mx-6 overflow-x-auto border-b border-border bg-surface sm:-mx-10') }}>
    <table class="w-full text-start text-small [&_th]:px-5 [&_th]:py-2.5 [&_th]:text-start [&_th]:text-caption [&_th]:font-semibold [&_th]:text-ink-muted [&_td]:px-5 [&_td]:py-3 [&_thead]:bg-surface-sunken [&_td:first-child]:ps-6 [&_th:first-child]:ps-6 sm:[&_td:first-child]:ps-10 sm:[&_th:first-child]:ps-10">
        @isset($head)
            <thead class="bg-surface-sunken text-ink-muted">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody class="divide-y divide-border">
            @if ($slot->isEmpty() && $empty)
                <tr><td class="px-5 py-6 text-center text-ink-muted" data-test="table-empty">{{ $empty }}</td></tr>
            @else
                {{ $slot }}
            @endif
        </tbody>
    </table>
</div>

@isset($pagination)
    <div class="-mx-6 border-b border-border px-6 py-3 sm:-mx-10 sm:px-10">{{ $pagination }}</div>
@endisset

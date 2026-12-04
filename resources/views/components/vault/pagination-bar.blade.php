@props(['paginator'])

<div {{ $attributes->class('flex flex-wrap items-center justify-between gap-3') }}>
    <flux:text data-test="showing">{{ __('Showing :from to :to of :total', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}</flux:text>
    <flux:pagination :paginator="$paginator" class="border-t-0 pt-0 [&>div:first-child]:hidden" />
</div>

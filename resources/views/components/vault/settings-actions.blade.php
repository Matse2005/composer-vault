<div {{ $attributes }}>
    <div class="grid max-w-4xl gap-x-10 px-6 pb-3 pt-4 sm:grid-cols-[minmax(0,13rem)_minmax(0,1fr)] sm:px-10">
        <div class="flex items-center gap-4 sm:col-start-2">
            {{ $slot }}
        </div>
    </div>
</div>

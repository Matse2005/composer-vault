@props(['name', 'size' => 'md'])

@php
    $palette = [
        'bg-[#e2f0f4] text-[#155e75]',
        'bg-[#efe8fb] text-[#6d28d9]',
        'bg-[#fdeee3] text-[#c2410c]',
        'bg-[#e9f6ee] text-[#15803d]',
        'bg-[#fdecf3] text-[#be185d]',
        'bg-[#eaeefb] text-[#3730a3]',
    ];
    $tint = $palette[crc32((string) $name) % count($palette)];
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $dimension = match ($size) {
        'sm' => 'size-6 text-[10px]',
        'lg' => 'size-10 text-small',
        default => 'size-8 text-caption',
    };
@endphp

<span {{ $attributes->class(['inline-flex flex-none items-center justify-center rounded-full font-semibold ring-1 ring-inset ring-black/5', $tint, $dimension]) }} aria-hidden="true">{{ $initials }}</span>

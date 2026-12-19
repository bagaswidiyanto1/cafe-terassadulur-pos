@props(['color' => 'bg-surface-2 text-text-2'])
<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-3 py-1 text-sm font-bold $color"]) }}>
    {{ $slot }}
</span>

@props(['label', 'value', 'pill' => null, 'pillColor' => 'text-ok bg-ok-soft'])
<div {{ $attributes->merge(['class' => 'bg-surface border border-border rounded-2xl p-4 shadow-sm']) }}>
    <div class="text-text-2 text-sm">{{ $label }}</div>
    <div class="text-3xl font-extrabold leading-tight mt-1">{{ $value }}</div>
    @if ($pill)
        <div class="mt-2 inline-flex items-center text-xs font-bold rounded-full px-2 py-1 {{ $pillColor }}">
            {{ $pill }}</div>
    @endif
</div>

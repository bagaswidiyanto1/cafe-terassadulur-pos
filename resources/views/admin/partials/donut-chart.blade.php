@props(['items' => []])

@php
    $total = max(1, collect($items)->sum('value'));
    $C = 2 * M_PI * 42;
    $offset = 0;
@endphp

<div class="flex items-center gap-4 flex-nowrap">
    <svg viewBox="0 0 120 120" style="width:150px;height:150px;flex:none;transform:rotate(-90deg)" role="img">
        <circle cx="60" cy="60" r="42" fill="none" stroke="var(--color-surface-2)" stroke-width="18" />
        @foreach ($items as $it)
            @php $len = $it['value'] / $total * $C; @endphp
            <circle cx="60" cy="60" r="42" fill="none" stroke="{{ $it['color'] }}" stroke-width="18"
                stroke-dasharray="{{ $len }} {{ $C - $len }}" stroke-dashoffset="{{ -$offset }}">
                <title>{{ $it['label'] }}: {{ rupiah($it['value']) }}</title>
            </circle>
            @php $offset += $len; @endphp
        @endforeach
    </svg>

    <div class="flex-1 min-w-0">
        @forelse($items as $it)
            <div class="flex items-center gap-2 min-h-[34px]">
                <i class="w-3 h-3 rounded-sm shrink-0" style="background: {{ $it['color'] }}"></i>
                <div class="flex-1 min-w-0">
                    <div class="truncate">{{ $it['label'] }}</div>
                    <div class="text-xs text-text-2 money">{{ rupiah($it['value']) }}</div>
                </div>
                <b class="n">{{ round(($it['value'] / $total) * 100) }}%</b>
            </div>
        @empty
            <div class="text-sm text-text-2">Belum ada data.</div>
        @endforelse
    </div>
</div>

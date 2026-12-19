@props(['values' => [], 'labels' => []])

@php
    $w = 480;
    $h = 200;
    $max = max(1, collect($values)->max());
    $n = max(1, count($values));
    $bw = ($w - 34) / $n;
@endphp

<svg viewBox="0 0 {{ $w }} {{ $h }}" style="width:100%;height:auto" role="img"
    aria-label="Grafik batang">
    @foreach ($values as $i => $v)
        @php $bh = $v / $max * ($h - 34); @endphp
        <rect x="{{ 34 + $i * $bw + 2 }}" y="{{ $h - 26 - $bh }}" width="{{ max(2, $bw - 4) }}"
            height="{{ max(2, $bh) }}" rx="4"
            fill="{{ $v == $max && $v > 0 ? 'var(--color-highlight)' : 'var(--color-primary)' }}"
            opacity="{{ $v ? 1 : 0.25 }}">
            <title>{{ $labels[$i] ?? $i }}: {{ $v }} transaksi</title>
        </rect>
        @if ($i % 3 === 0)
            <text x="{{ 34 + $i * $bw + $bw / 2 }}" y="{{ $h - 8 }}" text-anchor="middle" font-size="13"
                fill="var(--color-text-2)">{{ $labels[$i] ?? $i }}</text>
        @endif
    @endforeach
    <text x="30" y="14" text-anchor="end" font-size="13" fill="var(--color-text-2)">{{ $max }}</text>
</svg>

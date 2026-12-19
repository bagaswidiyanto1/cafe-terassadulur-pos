@props(['points' => [], 'height' => 230, 'dark' => true])

@php
    $w = 760;
    $h = $height;
    $max = max(1, collect($points)->max('value') ?? 1);
    $n = max(1, count($points) - 1);

    $left = 62;
    $right = 18;
    $top = 14;
    $bottom = 30;

    $coords = [];
    foreach ($points as $i => $p) {
        $x = $left + ($n > 0 ? ($i / $n) * ($w - $left - $right) : ($w - $left - $right) / 2);
        $y = $top + ($h - $top - $bottom) - ($p['value'] / $max) * ($h - $top - $bottom);
        $coords[] = [$x, $y];
    }
    $path = collect($coords)->map(fn($c) => $c[0] . ',' . $c[1])->implode(' ');
    $areaPath =
        'M' .
        $coords[0][0] .
        ',' .
        ($h - $bottom) .
        ' L' .
        str_replace(' ', ' L', $path) .
        ' L' .
        end($coords)[0] .
        ',' .
        ($h - $bottom) .
        ' Z';
@endphp

<svg viewBox="0 0 {{ $w }} {{ $h }}" style="width:100%;height:auto"
    preserveAspectRatio="xMidYMid meet" role="img" aria-label="Grafik omzet">
    @for ($k = 0; $k <= 2; $k++)
        @php $gy = $top + ($h - $top - $bottom) - ($k / 2) * ($h - $top - $bottom); @endphp
        <line x1="{{ $left }}" x2="{{ $w - $right }}" y1="{{ $gy }}" y2="{{ $gy }}"
            stroke="rgba(255,255,255,.14)" />
        <text x="{{ $left - 6 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="13" fill="#CFC0B1">
            {{ $k === 0 ? '0' : shortNumber(($max * $k) / 2) }}
        </text>
    @endfor

    <path d="{{ $areaPath }}" fill="#F8C862" opacity=".22" />
    <polyline points="{{ $path }}" fill="none" stroke="#F8C862" stroke-width="3" stroke-linejoin="round"
        stroke-linecap="round" />

    @foreach ($points as $i => $p)
        <circle cx="{{ $coords[$i][0] }}" cy="{{ $coords[$i][1] }}" r="5" fill="#F8C862">
            <title>{{ $p['label'] }} · {{ rupiah($p['value']) }} · {{ $p['count'] }} transaksi</title>
        </circle>
        @if ($i % max(1, ceil(count($points) / 7)) === 0)
            @php $tx = min($w - 28, max(28, $coords[$i][0])); @endphp
            <text x="{{ $tx }}" y="{{ $h - 8 }}" text-anchor="middle" font-size="13" fill="#CFC0B1">
                {{ $p['label'] }}
            </text>
        @endif
    @endforeach
</svg>

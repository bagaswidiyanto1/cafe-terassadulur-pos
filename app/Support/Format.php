<?php

namespace App\Support;

use Carbon\Carbon;

class Format
{
    public static function rupiah(int|float|null $amount): string
    {
        return 'Rp ' . number_format($amount ?? 0, 0, ',', '.');
    }

    public static function tanggal(?Carbon $date, string $format = 'd M Y'): string
    {
        if (!$date) return '-';
        $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $date = $date->copy()->locale('id');
        return $date->format('d') . ' ' . $bulan[$date->month - 1] . ' ' . $date->format('Y');
    }
}

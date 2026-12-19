<?php

use App\Models\ActivityLog;
use Illuminate\Support\Str;

if (! function_exists('logActivity')) {
    /**
     * Catat aksi ke activity_logs beserta snapshot sebelum & sesudah (opsional).
     */
    function logActivity(
        string $action,
        ?string $subject = null,
        ?string $reason = null,
        ?int $userId = null,
        ?array $before = null,
        ?array $after = null
    ): void {
        ActivityLog::create([
            'user_id'    => $userId ?? auth()->id(),
            'action'     => $action,
            'subject'    => $subject,
            'reason'     => $reason,
            'before'     => $before,
            'after'      => $after,
            'created_at' => now(),
        ]);
    }
}

if (! function_exists('rupiah')) {
    /** Format integer ke "Rp 48.333". */
    function rupiah($n): string
    {
        return 'Rp ' . number_format((int) $n, 0, ',', '.');
    }
}

if (! function_exists('shortNumber')) {
    /** 917000 -> "917 rb", 1_500_000 -> "1,5 jt". Untuk label grafik. */
    function shortNumber($n): string
    {
        $n = (int) $n;
        if ($n >= 1_000_000_000) return number_format($n / 1_000_000_000, 1, ',', '.') . ' M';
        if ($n >= 1_000_000)     return number_format($n / 1_000_000, $n >= 10_000_000 ? 0 : 1, ',', '.') . ' jt';
        if ($n >= 1_000)         return number_format($n / 1_000, 0, ',', '.') . ' rb';
        return (string) $n;
    }
}

if (! function_exists('uuid_str')) {
    function uuid_str(): string
    {
        return (string) Str::uuid();
    }
}

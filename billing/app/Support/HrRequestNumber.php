<?php

namespace App\Support;

/**
 * Nomor pengajuan HR: PREFIX-YYYY-NNNN (reset tiap tahun). Mulai dari nomor TERTINGGI
 * yang ada (bukan count()+1 — nomor terhapus tidak terbit ulang), lalu loop sampai unik.
 * Index unique di kolom adalah pengaman terakhir untuk request bersamaan.
 */
class HrRequestNumber
{
    public static function next(string $modelClass, string $prefix, string $column = 'request_number'): string
    {
        $base = $prefix . '-' . now()->format('Y') . '-';
        $last = $modelClass::where($column, 'like', $base . '%')->orderByDesc($column)->value($column);
        $n = $last ? ((int) substr($last, strlen($base))) + 1 : 1;

        while ($modelClass::where($column, $candidate = $base . str_pad((string) $n, 4, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }
        return $candidate;
    }
}

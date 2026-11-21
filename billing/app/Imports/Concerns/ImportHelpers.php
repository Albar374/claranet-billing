<?php

namespace App\Imports\Concerns;

use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Helper parsing baris import (ToCollection + WithHeadingRow). Nilai sel bisa string, angka,
 * atau serial tanggal/jam Excel — semua method di sini toleran terhadap ketiganya.
 */
trait ImportHelpers
{
    /** ya/tidak, yes/no, 1/0, true/false, aktif/nonaktif. Kosong / tak dikenal → $default. */
    public function bool(mixed $v, bool $default = true): bool
    {
        if (is_bool($v)) return $v;
        if (is_int($v) || is_float($v)) return $v != 0;
        $s = mb_strtolower(trim((string) $v));
        if ($s === '') return $default;
        if (in_array($s, ['ya', 'y', 'yes', '1', 'true', 'aktif', 'active', 'on', 'benar'], true)) return true;
        if (in_array($s, ['tidak', 't', 'no', 'n', '0', 'false', 'nonaktif', 'non-aktif', 'non aktif', 'tidak aktif', 'inactive', 'off', 'salah'], true)) return false;
        return $default;
    }

    /** Nilai kolom pertama (dari $keys) yang terisi, di-trim. '' bila semua kosong. */
    public function str(array $row, string ...$keys): string
    {
        foreach ($keys as $k) {
            if (!array_key_exists($k, $row) || $row[$k] === null) continue;
            $v = $row[$k];
            if (is_float($v) && floor($v) == $v && abs($v) < 1e15) $v = (string) (int) $v; // 12.0 → "12"
            $v = trim((string) $v);
            if ($v !== '') return $v;
        }
        return '';
    }

    /**
     * Angka dari "1.500.000", "1,5", "Rp 1.500.000,50", "1,500,000.50", 1500000. Kosong / tak valid → null.
     * Aturan: bila ada '.' dan ',' → yang terakhir = desimal. Hanya '.' berulang / pola ribuan (x.xxx) → ribuan.
     * Hanya ',' → desimal (kecuali pola ribuan x,xxx,xxx berulang).
     */
    public function num(mixed $v): ?float
    {
        if ($v === null || $v === '') return null;
        if (is_int($v) || is_float($v)) return (float) $v;
        if (is_bool($v)) return $v ? 1.0 : 0.0;

        $s = preg_replace('/[^0-9.,\-]/', '', (string) $v);
        if ($s === '' || $s === '-' || !preg_match('/\d/', $s)) return null;
        $neg = str_starts_with($s, '-');
        $s = str_replace('-', '', $s);

        $hasDot = str_contains($s, '.');
        $hasComma = str_contains($s, ',');
        if ($hasDot && $hasComma) {
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace(',', '.', str_replace('.', '', $s));   // 1.500.000,50
            } else {
                $s = str_replace(',', '', $s);                           // 1,500,000.50
            }
        } elseif ($hasDot) {
            if (substr_count($s, '.') > 1 || preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
                $s = str_replace('.', '', $s);                           // 1.500.000 / 1.500
            }
        } elseif ($hasComma) {
            if (substr_count($s, ',') > 1) {
                $s = str_replace(',', '', $s);                           // 1,500,000
            } else {
                $s = str_replace(',', '.', $s);                          // 1,5
            }
        }

        if (!is_numeric($s)) return null;
        return $neg ? -(float) $s : (float) $s;
    }

    /** Tanggal 'Y-m-d' dari serial Excel, 'd/m/Y', 'd-m-Y', 'Y-m-d', atau teks yang dikenali Carbon. Tak valid → null. */
    public function date(mixed $v): ?string
    {
        if ($v === null || $v === '') return null;
        if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d');

        if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^\d+(\.\d+)?$/', trim($v)))) {
            $n = (float) $v;
            if ($n < 1 || $n > 2958465) return null; // di luar rentang tanggal Excel
            try {
                return ExcelDate::excelToDateTimeObject($n)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $s = trim((string) $v);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $s, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})/', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($y < 100) $y += 2000;
        } else {
            try {
                return \Illuminate\Support\Carbon::parse($s)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** Jam 'H:i' dari serial Excel (0.333 = 08:00), "08.00", "8:00", "08:00:00", "0800". Tak valid → null. */
    public function time(mixed $v): ?string
    {
        if ($v === null || $v === '') return null;
        if ($v instanceof \DateTimeInterface) return $v->format('H:i');

        if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^\d*\.\d+$/', trim($v)) && (float) $v < 1)) {
            $f = (float) $v;
            if (is_int($v) || ($f >= 1 && floor($f) == $f)) {
                // Bilangan bulat: jam saja (8 → 08:00) atau HHMM (800 / 1730)
                $n = (int) $f;
                if ($n >= 0 && $n <= 23) return sprintf('%02d:00', $n);
                if ($n >= 100 && $n <= 2359 && $n % 100 < 60) return sprintf('%02d:%02d', intdiv($n, 100), $n % 100);
                return null;
            }
            $frac = $f - floor($f);                    // bagian hari (serial datetime → ambil jamnya)
            $mins = (int) round($frac * 1440) % 1440;
            return sprintf('%02d:%02d', intdiv($mins, 60), $mins % 60);
        }

        $s = trim((string) $v);
        if (preg_match('/^(\d{1,2})[:.](\d{2})(?:[:.]\d{2})?\s*([ap]\.?m\.?)?$/i', $s, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            if (!empty($m[3])) {
                $pm = str_starts_with(strtolower($m[3]), 'p');
                if ($h === 12) $h = $pm ? 12 : 0; elseif ($pm) $h += 12;
            }
        } elseif (preg_match('/^(\d{1,2})(\d{2})$/', $s, $m)) {
            [$h, $i] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^\d{1,2}$/', $s)) {
            [$h, $i] = [(int) $s, 0];
        } elseif (preg_match('/\b(\d{1,2}):(\d{2})/', $s, $m)) {   // "2026-01-01 08:00:00"
            [$h, $i] = [(int) $m[1], (int) $m[2]];
        } else {
            return null;
        }
        return ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) ? sprintf('%02d:%02d', $h, $i) : null;
    }
}

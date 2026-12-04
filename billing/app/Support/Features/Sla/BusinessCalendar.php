<?php

namespace App\Support\Features\Sla;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Kalender jam kerja SLA: jam mulai–selesai harian, hari kerja (ISO 1=Senin … 7=Minggu) dan daftar tanggal libur.
 * addMinutes() menambah N menit HANYA di dalam jam kerja; di luar jam kerja jam berhenti.
 * Konfigurasi tidak valid (selesai <= mulai, tanpa hari kerja) → diperlakukan 24/7.
 */
class BusinessCalendar
{
    private int $startMin;
    private int $endMin;
    /** @var array<int,bool> */
    private array $days;
    /** @var array<string,bool> */
    private array $holidays;

    public function __construct(string $start = '08:00', string $end = '17:00', array $days = [1, 2, 3, 4, 5, 6], array $holidays = [])
    {
        $this->startMin = self::toMinutes($start, 8 * 60);
        $this->endMin = self::toMinutes($end, 17 * 60);
        $this->days = [];
        foreach ($days as $d) {
            $d = (int) $d;
            if ($d >= 1 && $d <= 7) $this->days[$d] = true;
        }
        $this->holidays = [];
        foreach ($holidays as $h) {
            $h = trim((string) $h);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $h)) $this->holidays[$h] = true;
        }
    }

    /** Dari setting sla_work_start / sla_work_end / sla_work_days / sla_holidays. */
    public static function fromSettings(): self
    {
        return new self(
            (string) setting('sla_work_start', '08:00'),
            (string) setting('sla_work_end', '17:00'),
            self::parseDays((string) setting('sla_work_days', '1,2,3,4,5,6')),
            self::parseHolidays((string) setting('sla_holidays', '')),
        );
    }

    public static function parseDays(string $raw): array
    {
        return array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', $raw) ?: []), fn ($d) => $d >= 1 && $d <= 7)));
    }

    /** Tanggal libur (Y-m-d) dipisah koma/baris; teks setelah tanggal diabaikan (mis. "2026-12-25 Natal"). */
    public static function parseHolidays(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $line) {
            if (preg_match('/(\d{4}-\d{2}-\d{2})/', $line, $m)) $out[$m[1]] = $m[1];
        }
        return array_values($out);
    }

    private static function toMinutes(string $hhmm, int $default): int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($hhmm), $m)) return $default;
        $v = (int) $m[1] * 60 + (int) $m[2];
        return ($v >= 0 && $v <= 24 * 60) ? $v : $default;
    }

    public function valid(): bool
    {
        return $this->endMin > $this->startMin && !empty($this->days);
    }

    public function isWorkDay(CarbonInterface $d): bool
    {
        return isset($this->days[(int) $d->isoWeekday()]) && !isset($this->holidays[$d->format('Y-m-d')]);
    }

    /** $from + $minutes menit kerja. */
    public function addMinutes(CarbonInterface $from, int $minutes): Carbon
    {
        $from = Carbon::instance($from);
        if (!$this->valid()) return $from->copy()->addMinutes($minutes);

        $t = $from->copy();
        $remaining = max(0, $minutes);
        for ($guard = 0; $guard < 800; $guard++) {
            if (!$this->isWorkDay($t)) {
                $t = $t->copy()->addDay()->startOfDay();
                continue;
            }
            $dayStart = $t->copy()->startOfDay()->addMinutes($this->startMin);
            $dayEnd = $t->copy()->startOfDay()->addMinutes($this->endMin);
            if ($t->lt($dayStart)) $t = $dayStart;
            if ($t->gte($dayEnd)) {
                $t = $t->copy()->addDay()->startOfDay();
                continue;
            }
            $avail = intdiv($dayEnd->getTimestamp() - $t->getTimestamp(), 60);
            if ($remaining <= $avail) return $t->copy()->addMinutes($remaining);
            $remaining -= $avail;
            $t = $t->copy()->addDay()->startOfDay();
        }
        // Pengaman (kalender penuh libur): kembali ke 24/7.
        return $from->copy()->addMinutes($minutes);
    }
}

<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrShift;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Shift kerja. Kolom: nama*, tipe (MORNING/NIGHT/FLEX atau Pagi/Malam/Fleksibel, default MORNING),
 * jam_masuk*, jam_pulang* (HH:MM), toleransi_terlambat & toleransi_pulang_cepat (menit, default 10 & 15),
 * hari_kerja (mis. "Sen, Sel, Rab" / "1,2,3" / "Senin-Jumat" / "setiap hari"; default Sen–Sab), aktif (ya/tidak).
 * - Dicocokkan lewat NAMA (case-insensitive): sudah ada → DIPERBARUI dengan kolom yang diisi
 *   (kolom kosong tidak mengubah data lama). Belum ada → dibuat (jam masuk & pulang wajib).
 */
class HrShiftImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    /** Alias nama hari → ISO weekday (1 = Senin). */
    private const DAY_ALIASES = [
        'sen' => 1, 'senin' => 1, 'mon' => 1, 'monday' => 1,
        'sel' => 2, 'selasa' => 2, 'tue' => 2, 'tuesday' => 2,
        'rab' => 3, 'rabu' => 3, 'wed' => 3, 'wednesday' => 3,
        'kam' => 4, 'kamis' => 4, 'thu' => 4, 'thursday' => 4,
        'jum' => 5, 'jumat' => 5, 'fri' => 5, 'friday' => 5,
        'sab' => 6, 'sabtu' => 6, 'sat' => 6, 'saturday' => 6,
        'min' => 7, 'minggu' => 7, 'ahad' => 7, 'sun' => 7, 'sunday' => 7,
    ];

    public function collection(Collection $rows): void
    {
        $existing = [];
        foreach (HrShift::orderBy('id')->get() as $s) {
            $existing[mb_strtolower(trim($s->name))] ??= $s;
        }

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }

            $name = $this->str($row, 'nama', 'name', 'shift');
            if ($name === '') {
                $this->errors[] = "{$line}: kolom 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }
            if (mb_strlen($name) > 100) {
                $this->errors[] = "{$line}: nama maksimal 100 karakter.";
                $this->skipped++;
                continue;
            }

            $key   = mb_strtolower($name);
            $shift = $existing[$key] ?? null;
            $data  = ['name' => $name];

            // Tipe
            $typeRaw = $this->str($row, 'tipe', 'type', 'jenis');
            if ($typeRaw !== '') {
                $type = $this->parseType($typeRaw);
                if (!$type) {
                    $this->errors[] = "{$line}: tipe '{$typeRaw}' tidak dikenal (MORNING/Pagi, NIGHT/Malam, FLEX/Fleksibel).";
                    $this->skipped++;
                    continue;
                }
                $data['type'] = $type;
            }

            // Jam masuk / pulang — kolom dibaca mentah agar serial waktu Excel tetap terbaca.
            $startRaw = $row['jam_masuk'] ?? $row['start_time'] ?? $row['masuk'] ?? null;
            $endRaw   = $row['jam_pulang'] ?? $row['end_time'] ?? $row['pulang'] ?? null;
            $start    = $this->filled($startRaw) ? $this->time($startRaw) : null;
            $end      = $this->filled($endRaw) ? $this->time($endRaw) : null;
            if (($this->filled($startRaw) && !$start) || ($this->filled($endRaw) && !$end)) {
                $this->errors[] = "{$line}: format jam tidak valid (gunakan HH:MM, mis. 08:00).";
                $this->skipped++;
                continue;
            }
            if (!$shift && (!$start || !$end)) {
                $this->errors[] = "{$line}: jam_masuk & jam_pulang wajib diisi untuk shift baru.";
                $this->skipped++;
                continue;
            }
            if ($start) $data['start_time'] = $start;
            if ($end)   $data['end_time']   = $end;

            // Toleransi (menit)
            foreach ([
                'grace_period_minutes'          => ['toleransi_terlambat', 'grace_period_minutes', 'toleransi_telat'],
                'early_leave_tolerance_minutes' => ['toleransi_pulang_cepat', 'early_leave_tolerance_minutes'],
            ] as $field => $keys) {
                $raw = $this->str($row, ...$keys);
                if ($raw === '') continue;
                $num = $this->num($raw);
                if ($num === null || $num < 0 || $num > 600 || floor($num) != $num) {
                    $this->errors[] = "{$line}: {$keys[0]} harus angka bulat 0–600 (menit).";
                    $this->skipped++;
                    continue 2;
                }
                $data[$field] = (int) $num;
            }

            // Hari kerja
            $daysRaw = $this->str($row, 'hari_kerja', 'working_days', 'hari');
            if ($daysRaw !== '') {
                $days = self::parseDays($daysRaw);
                if ($days === null) {
                    $this->errors[] = "{$line}: hari_kerja '{$daysRaw}' tidak dikenal (contoh: \"Sen, Sel, Rab\" atau \"1,2,3\" atau \"Senin-Jumat\").";
                    $this->skipped++;
                    continue;
                }
                $data['working_days'] = $days;
            }

            $actRaw = $this->str($row, 'aktif', 'is_active', 'status');
            if ($actRaw !== '') {
                $data['is_active'] = $this->bool($actRaw);
            }

            if ($shift) {
                $shift->fill($data);
                if (!$shift->isDirty()) {
                    $this->skipped++;
                    continue;
                }
                $shift->save();
            } else {
                $existing[$key] = HrShift::create($data + [
                    'type'                          => 'MORNING',
                    'grace_period_minutes'          => 10,
                    'early_leave_tolerance_minutes' => 15,
                    'working_days'                  => [1, 2, 3, 4, 5, 6],
                    'is_active'                     => true,
                ]);
            }
            $this->imported++;
        }
    }

    private function filled(mixed $v): bool
    {
        return $v !== null && trim((string) $v) !== '';
    }

    private function parseType(string $v): ?string
    {
        $v = mb_strtolower(trim($v));
        foreach (HrShift::TYPES as $code => $label) {
            if ($v === mb_strtolower($code) || $v === mb_strtolower($label)) {
                return $code;
            }
        }
        return match ($v) {
            'flexible', 'fleksi', 'flexi' => 'FLEX',
            default => null,
        };
    }

    /**
     * "Sen, Sel, Rab" | "1,2,3" | "Senin-Jumat" | "1-5" | "setiap hari" → [1,2,3,...] (urut, unik).
     * Null bila ada bagian yang tidak dikenal. Dipakai juga oleh export (kebalikannya: HrShift::DAYS).
     */
    public static function parseDays(string $v): ?array
    {
        $v = mb_strtolower(trim($v));
        $v = str_replace(["'", '’', '`'], '', $v); // jum'at → jumat
        if (in_array($v, ['setiap hari', 'semua', 'semua hari', 'tiap hari', 'all'], true)) {
            return [1, 2, 3, 4, 5, 6, 7];
        }

        $toDay = function (string $t): ?int {
            $t = trim($t);
            if (ctype_digit($t)) {
                $n = (int) $t;
                return $n >= 1 && $n <= 7 ? $n : null;
            }
            return self::DAY_ALIASES[$t] ?? null;
        };

        $days = [];
        foreach (preg_split('/[,;\/\s]+/', preg_replace('/\s*(-|–|(?<![a-z])s\.?d\.?(?![a-z])|(?<![a-z])sampai(?![a-z]))\s*/u', '-', $v), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (str_contains($part, '-')) {
                [$a, $b] = array_pad(explode('-', $part, 2), 2, '');
                $from = $toDay($a);
                $to   = $toDay($b);
                if (!$from || !$to || $from > $to) return null;
                $days = array_merge($days, range($from, $to));
            } else {
                $d = $toDay($part);
                if (!$d) return null;
                $days[] = $d;
            }
        }
        if (!$days) return null;
        $days = array_values(array_unique($days));
        sort($days);
        return $days;
    }
}

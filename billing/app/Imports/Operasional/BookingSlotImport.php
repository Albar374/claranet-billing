<?php

namespace App\Imports\Operasional;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Booking\BookingException;
use App\Support\Features\Booking\BookingSlot;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Template Slot Jadwal Pemasangan — ditulis lewat InstallBooking::saveSlot() (validasi hari/jam/kuota, zona
 * mengalahkan regional, teknisi mengalahkan tim). Booking yang sudah ada tidak berubah.
 * Kolom: hari*, jam_mulai*, jam_selesai*, kuota*, area, regional, tim_role, teknisi, aktif, catatan.
 * - hari: Senin … Minggu atau angka 1–7 (1 = Senin); boleh beberapa hari dipisah koma (satu slot per hari).
 * - Kunci alami: hari + jam_mulai + jam_selesai + area + regional → sudah ada = DIPERBARUI (kuota, tim, aktif, catatan),
 *   belum ada = dibuat. Tidak pernah menghapus data.
 * - Data jadwal pemasangan ada di DB booking (InstallBooking::conn(), sama dengan halaman).
 */
class BookingSlotImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = ['hari', 'jam_mulai', 'jam_selesai', 'kuota', 'area', 'regional', 'tim_role', 'teknisi', 'aktif', 'catatan'];

    public const MAX_ROWS = 1000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!InstallBooking::ready()) {
            $this->errors[] = 'Tabel Jadwal Pemasangan belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(InstallBooking::PERMISSION_EDIT, $rows->count())) return;
        InstallBooking::flushCache();
        $zones = InstallBooking::zoneNames();
        $regionals = InstallBooking::regionalNames();
        $existing = [];
        foreach (BookingSlot::query()->orderBy('id')->get() as $s) {
            $existing[self::key($s->weekday, $s->start_time, $s->end_time, $s->zone_id, $s->regional_id)] ??= $s;
        }
        $days = [];
        foreach (InstallBooking::WEEKDAYS as $k => $v) $days[mb_strtolower($v)] = $k;
        $days += ['jum\'at' => 5, 'ahad' => 7];
        $seen = [];
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $weekdays = [];
            $badDay = null;
            foreach ($this->splitList($this->str($row, 'hari', 'weekday')) as $d) {
                $wd = ctype_digit($d) ? (int) $d : ($days[mb_strtolower($d)] ?? 0);
                if (!isset(InstallBooking::WEEKDAYS[$wd])) { $badDay = $d; break; }
                $weekdays[$wd] = $wd;
            }
            if ($badDay !== null || !$weekdays) {
                $this->fail("{$line}: hari " . ($badDay !== null ? "\"{$badDay}\" tidak dikenal" : 'wajib diisi') . ' (Senin … Minggu atau 1–7).');
                continue;
            }

            $start = $this->time($row['jam_mulai'] ?? $row['start_time'] ?? null);
            $end = $this->time($row['jam_selesai'] ?? $row['end_time'] ?? null);
            if (!$start || !$end) {
                $this->fail("{$line}: jam_mulai & jam_selesai wajib berformat HH:MM.");
                continue;
            }
            if ($end <= $start) {
                $this->fail("{$line}: jam_selesai harus setelah jam_mulai.");
                continue;
            }

            $quota = $this->num($row['kuota'] ?? $row['quota'] ?? null);
            if ($quota === null || floor($quota) != $quota || $quota < 1 || $quota > 999) {
                $this->fail("{$line}: kuota wajib angka bulat 1–999.");
                continue;
            }

            $zoneId = $regionalId = null;
            $zoneRaw = $this->str($row, 'area', 'zona', 'zone');
            $regRaw = $this->str($row, 'regional');
            if ($zoneRaw !== '' && !($zoneId = $this->idFromOptions($zones, $zoneRaw))) {
                $this->fail("{$line}: area/zona \"{$zoneRaw}\" tidak ditemukan.");
                continue;
            }
            if (!$zoneId && $regRaw !== '' && !($regionalId = $this->idFromOptions($regionals, $regRaw))) {
                $this->fail("{$line}: regional \"{$regRaw}\" tidak ditemukan.");
                continue;
            }

            $userId = null;
            $teknisi = $this->str($row, 'teknisi', 'penanggung_jawab');
            if ($teknisi !== '' && !($userId = $this->findUserId($teknisi))) {
                $this->fail("{$line}: teknisi \"{$teknisi}\" tidak ditemukan (isi nama atau email user teknisi).");
                continue;
            }
            $role = null;
            $roleRaw = $this->str($row, 'tim_role', 'tim', 'team_role');
            if ($roleRaw !== '' && !$userId && !($role = $this->findRoleName($roleRaw))) {
                $this->fail("{$line}: role tim \"{$roleRaw}\" tidak ditemukan.");
                continue;
            }

            $base = [
                'start_time'       => $start,
                'end_time'         => $end,
                'quota'            => (int) $quota,
                'zone_id'          => $zoneId,
                'regional_id'      => $regionalId,
                'team_role'        => $role,
                'assigned_user_id' => $userId,
                'is_active'        => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
                'notes'            => $this->str($row, 'catatan', 'notes'),
            ];

            foreach ($weekdays as $wd) {
                $key = self::key($wd, $start, $end, $zoneId, $regionalId);
                $label = InstallBooking::WEEKDAYS[$wd] . " {$start}–{$end}";
                if (isset($seen[$key])) {
                    $this->fail("{$line}: slot {$label} untuk area yang sama muncul lebih dari sekali di file, dilewati.");
                    continue;
                }
                $slot = $existing[$key] ?? null;
                try {
                    $saved = InstallBooking::saveSlot(['weekday' => $wd] + $base, $slot);
                } catch (BookingException $e) {
                    $this->fail("{$line} ({$label}): " . $e->getMessage());
                    continue;
                }
                $slot ? $this->updated++ : $this->imported++;
                $existing[$key] = $saved;
                $seen[$key] = true;
            }
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }

    public static function key(int $weekday, string $start, string $end, ?int $zoneId, ?int $regionalId): string
    {
        return $weekday . '|' . $start . '|' . $end . '|' . (int) $zoneId . '|' . ($zoneId ? 0 : (int) $regionalId);
    }
}

<?php

namespace App\Imports\Operasional;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Booking\BookingException;
use App\Support\Features\Booking\InstallBooking;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Tanggal Tutup / Libur Jadwal Pemasangan — ditulis lewat InstallBooking::addClosedDate() (idempoten per tanggal +
 * area: sudah ada → alasan DIPERBARUI). Booking aktif di tanggal tersebut TIDAK diubah otomatis — jumlahnya dilaporkan
 * sebagai peringatan agar diubah/dibatalkan dari kalender (sama dengan form di halaman Slot).
 * Kolom: tanggal*, sampai_tanggal (rentang, maks 62 hari), area (kosong = semua area), alasan. Tidak pernah menghapus data.
 */
class BookingClosedDateImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = ['tanggal', 'sampai_tanggal', 'area', 'alasan'];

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
        $affected = 0;
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $from = $this->date($row['tanggal'] ?? $row['date'] ?? null);
            if (!$from) {
                $this->fail("{$line}: tanggal wajib diisi (YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }
            $toRaw = $row['sampai_tanggal'] ?? $row['date_to'] ?? null;
            $to = trim((string) $toRaw) === '' ? $from : $this->date($toRaw);
            if (!$to) {
                $this->fail("{$line}: sampai_tanggal tidak valid.");
                continue;
            }
            $f = Carbon::parse($from)->startOfDay();
            $t = Carbon::parse($to)->startOfDay();
            if ($t->lt($f)) {
                $this->fail("{$line}: sampai_tanggal tidak boleh sebelum tanggal.");
                continue;
            }
            if ($f->diffInDays($t) > 62) {
                $this->fail("{$line}: rentang tanggal tutup maksimal 62 hari.");
                continue;
            }

            $zoneId = null;
            $zoneRaw = $this->str($row, 'area', 'zona', 'zone');
            $all = ['', 'semua', 'semua area', 'all', '-'];
            if (!in_array(mb_strtolower($zoneRaw), $all, true) && !($zoneId = $this->idFromOptions($zones, $zoneRaw))) {
                $this->fail("{$line}: area/zona \"{$zoneRaw}\" tidak ditemukan (kosongkan untuk semua area).");
                continue;
            }
            $reason = $this->str($row, 'alasan', 'reason', 'keterangan');

            try {
                for ($d = $f->copy(); $d->lte($t); $d->addDay()) {
                    $c = InstallBooking::addClosedDate($d->toDateString(), $zoneId, $reason !== '' ? $reason : null, auth()->user());
                    $c->wasRecentlyCreated ? $this->imported++ : $this->updated++;
                    $affected += InstallBooking::affectedByClosed($c);
                }
            } catch (BookingException $e) {
                $this->fail("{$line}: " . $e->getMessage());
            }
        }

        if ($affected > 0) {
            $this->errors[] = "Perhatian: {$affected} booking aktif jatuh di tanggal tutup yang diimpor — ubah jadwal atau batalkan dari kalender Jadwal Pemasangan.";
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

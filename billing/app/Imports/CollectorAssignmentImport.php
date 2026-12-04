<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Customer;
use App\Models\Zone;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import penugasan Kolektor Lapangan (Pengaturan → Import Data, key `penugasan-kolektor`).
 * Kolom: kolektor_email* (atau kolektor_nama), area (nama zona), id_pelanggan (kode pelanggan), nama_pelanggan (info).
 *
 * - Kolektor harus staf yang bisa jadi kolektor (Collector::collectorUsers(): izin collector.tasks / sudah ditugaskan).
 * - Tiap baris minimal area ATAU id_pelanggan; keduanya diisi → dua penugasan.
 * - Kunci alami = (kolektor, area) / (kolektor, pelanggan) persis seperti CollectorAdminController::storeAssignment
 *   (firstOrCreate) → import ulang tidak menggandakan. Import tidak pernah menghapus penugasan.
 * - Hanya data perusahaan aktif (koneksi default).
 */
class CollectorAssignmentImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Collector::ready()) {
            $this->errors[] = 'Tabel Kolektor Lapangan belum ada. Jalankan php artisan migrate.';
            return;
        }

        $users = Collector::collectorUsers();
        $byEmail = [];
        $byName = [];
        foreach ($users as $u) {
            if ($u->email) $byEmail[mb_strtolower(trim((string) $u->email))] = $u;
            $n = mb_strtolower(trim((string) $u->name));
            $byName[$n] = isset($byName[$n]) ? false : $u;   // false = nama ganda (ambigu)
        }

        // Zona ISP (reseller_id NULL) didahulukan bila ada nama sama dengan zona reseller.
        $zones = [];
        foreach (Zone::query()->orderByRaw('reseller_id IS NULL DESC')->orderBy('id')->get(['id', 'name']) as $z) {
            $k = mb_strtolower(trim((string) $z->name));
            if (!isset($zones[$k])) $zones[$k] = (int) $z->id;
        }

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $row = $row instanceof Collection ? $row->toArray() : (array) $row;

            $email = $this->str($row, 'kolektor_email', 'email_kolektor', 'email');
            $name  = $this->str($row, 'kolektor_nama', 'nama_kolektor', 'kolektor');
            $area  = $this->str($row, 'area', 'zona', 'zone');
            $code  = $this->str($row, 'id_pelanggan', 'kode_pelanggan', 'customer_id');

            if ($email === '' && $name === '' && $area === '' && $code === '') continue; // baris kosong

            $user = null;
            if ($email !== '') {
                $user = $byEmail[mb_strtolower($email)] ?? null;
                if (!$user) {
                    $this->fail($line, "kolektor dengan email '{$email}' tidak ditemukan / bukan staf kolektor (butuh izin Tagih Lapangan).");
                    continue;
                }
            } elseif ($name !== '') {
                $user = $byName[mb_strtolower($name)] ?? null;
                if ($user === false) {
                    $this->fail($line, "nama kolektor '{$name}' dipakai lebih dari satu staf — isi kolom kolektor_email.");
                    continue;
                }
                if (!$user) {
                    $this->fail($line, "kolektor '{$name}' tidak ditemukan / bukan staf kolektor (butuh izin Tagih Lapangan).");
                    continue;
                }
            } else {
                $this->fail($line, "kolom 'kolektor_email' (atau 'kolektor_nama') wajib diisi.");
                continue;
            }

            if ($area === '' && $code === '') {
                $this->fail($line, "isi minimal salah satu: 'area' atau 'id_pelanggan'.");
                continue;
            }

            $zoneId = null;
            if ($area !== '') {
                $zoneId = $zones[mb_strtolower($area)] ?? null;
                if (!$zoneId) {
                    $this->fail($line, "area '{$area}' tidak ditemukan.");
                    continue;
                }
            }
            $customerId = null;
            if ($code !== '') {
                $customerId = (int) Customer::query()->where('customer_id', $code)->value('id');
                if ($customerId <= 0) {
                    $this->fail($line, "pelanggan dengan ID '{$code}' tidak ditemukan.");
                    continue;
                }
            }

            $added = 0;
            if ($zoneId) {
                $a = CollectorAssignment::firstOrCreate(['user_id' => $user->id, 'zone_id' => $zoneId, 'customer_id' => null], ['created_by' => auth()->id()]);
                if ($a->wasRecentlyCreated) $added++;
            }
            if ($customerId) {
                $a = CollectorAssignment::firstOrCreate(['user_id' => $user->id, 'zone_id' => null, 'customer_id' => $customerId], ['created_by' => auth()->id()]);
                if ($a->wasRecentlyCreated) $added++;
            }

            if ($added > 0) {
                $this->imported += $added;
            } else {
                $this->skipped++;   // sudah ada — import ulang aman
            }
        }

        if ($this->imported > 0) {
            Log::info('[Collector] user=' . auth()->id() . " import penugasan: {$this->imported} ditambahkan, {$this->skipped} dilewati");
        }
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }
}

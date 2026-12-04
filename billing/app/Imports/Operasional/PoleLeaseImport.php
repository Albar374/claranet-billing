<?php

namespace App\Imports\Operasional;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Kontrak Sewa Tiang — ditulis lewat Poles::saveLease() (validasi tanggal, jumlah tiang / daftar tiang).
 * Kolom: nama*, jenis_pemilik, nama_pemilik*, kontak_pemilik, nomor_kontrak, jumlah_tiang, kode_tiang, harga_per_tiang*,
 *        periode, tanggal_mulai*, tanggal_berakhir, jatuh_tempo_berikutnya, status, catatan.
 * - Kunci alami: nomor_kontrak (bila diisi), selain itu nama kontrak (tidak membedakan huruf besar/kecil).
 *   Sudah ada → DIPERBARUI, belum ada → dibuat.
 * - kode_tiang: kode tiang dipisah koma (harus sudah ada di registri tiang). Saat memperbarui, kosong = daftar tiang tidak diubah.
 * - Akun/kategori Transaksi Kas & riwayat pembayaran tidak disentuh (atur di halaman kontrak). Tidak pernah menghapus data.
 */
class PoleLeaseImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = [
        'nama', 'jenis_pemilik', 'nama_pemilik', 'kontak_pemilik', 'nomor_kontrak', 'jumlah_tiang', 'kode_tiang', 'harga_per_tiang',
        'periode', 'tanggal_mulai', 'tanggal_berakhir', 'jatuh_tempo_berikutnya', 'status', 'catatan',
    ];

    public const MAX_ROWS = 2000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Poles::ready()) {
            $this->errors[] = 'Tabel Sewa Tiang & Izin belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(Poles::PERMISSION_EDIT, $rows->count())) return;
        $byNumber = [];
        $byName = [];
        foreach (PoleLease::query()->orderBy('id')->get() as $l) {
            if ($l->contract_number) $byNumber[mb_strtolower(trim($l->contract_number))] ??= $l;
            $byName[mb_strtolower(trim($l->name))] ??= $l;
        }
        $poleIds = [];
        foreach (Pole::query()->get(['id', 'code']) as $p) $poleIds[strtoupper((string) $p->code)] = (int) $p->id;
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

            $name = $this->str($row, 'nama', 'name', 'nama_kontrak');
            if ($name === '' || mb_strlen($name) > 150) {
                $this->fail("{$line}: kolom 'nama' wajib diisi (maks 150 karakter).");
                continue;
            }
            $number = $this->str($row, 'nomor_kontrak', 'contract_number', 'no_kontrak');
            $key = $number !== '' ? 'no:' . mb_strtolower($number) : 'nama:' . mb_strtolower($name);
            if (isset($seen[$key])) {
                $this->fail("{$line}: kontrak \"" . ($number ?: $name) . '" muncul lebih dari sekali di file, dilewati.');
                continue;
            }
            $lease = $number !== '' ? ($byNumber[mb_strtolower($number)] ?? null) : ($byName[mb_strtolower($name)] ?? null);

            $lessorTypeRaw = $this->str($row, 'jenis_pemilik', 'lessor_type', 'pemilik');
            $lessorType = $lessorTypeRaw === '' ? ($lease?->lessor_type ?? 'pln') : $this->keyFromMap(Poles::OWNER_TYPES, $lessorTypeRaw, ['milik sendiri' => 'sendiri']);
            if (!$lessorType) {
                $this->fail("{$line}: jenis_pemilik \"{$lessorTypeRaw}\" tidak dikenal (pilihan: " . implode(', ', array_keys(Poles::OWNER_TYPES)) . ').');
                continue;
            }

            $priceRaw = $this->str($row, 'harga_per_tiang', 'price_per_pole', 'harga');
            $price = $this->num($row['harga_per_tiang'] ?? $row['price_per_pole'] ?? $row['harga'] ?? null);
            if ($priceRaw === '' || $price === null || $price < 0 || $price > 999999999999) {
                $this->fail("{$line}: harga_per_tiang wajib angka ≥ 0.");
                continue;
            }

            $countRaw = $this->str($row, 'jumlah_tiang', 'pole_count');
            $count = $countRaw === '' ? 0 : $this->num($countRaw);
            if ($count === null || $count < 0 || floor((float) $count) != $count || $count > 1000000) {
                $this->fail("{$line}: jumlah_tiang harus angka bulat ≥ 0.");
                continue;
            }

            $periodRaw = $this->str($row, 'periode', 'billing_period');
            $period = $periodRaw === '' ? ($lease?->billing_period ?? 'monthly') : $this->keyFromMap(Poles::PERIODS, $periodRaw, ['bulan' => 'monthly', 'tahun' => 'yearly']);
            if (!$period) {
                $this->fail("{$line}: periode \"{$periodRaw}\" tidak dikenal (pilihan: bulanan, tahunan).");
                continue;
            }

            $statusRaw = $this->str($row, 'status');
            $status = $statusRaw === '' ? ($lease?->status ?? 'active') : $this->keyFromMap(Poles::LEASE_STATUSES, $statusRaw);
            if (!$status) {
                $this->fail("{$line}: status \"{$statusRaw}\" tidak dikenal (pilihan: aktif, berakhir, dibatalkan).");
                continue;
            }

            $dates = [];
            $badDate = null;
            foreach (['start_date' => ['tanggal_mulai', 'start_date', 'mulai'], 'end_date' => ['tanggal_berakhir', 'end_date', 'berakhir'],
                      'next_due_date' => ['jatuh_tempo_berikutnya', 'next_due_date', 'jatuh_tempo']] as $k => $keys) {
                $raw = null;
                foreach ($keys as $kk) {
                    if (isset($row[$kk]) && trim((string) $row[$kk]) !== '') { $raw = $row[$kk]; break; }
                }
                if ($raw === null) { $dates[$k] = null; continue; }
                $dates[$k] = $this->date($raw);
                if (!$dates[$k]) { $badDate = $keys[0]; break; }
            }
            if ($badDate) {
                $this->fail("{$line}: {$badDate} tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }
            if (!$dates['start_date']) {
                $this->fail("{$line}: tanggal_mulai wajib diisi.");
                continue;
            }

            $codes = $this->splitList($this->str($row, 'kode_tiang', 'tiang', 'pole_codes'));
            $ids = [];
            $unknown = [];
            foreach ($codes as $c) {
                $id = $poleIds[strtoupper($c)] ?? null;
                if ($id) {
                    $ids[] = $id;
                } else {
                    $unknown[] = $c;
                }
            }
            if ($unknown) {
                $this->fail("{$line}: kode tiang tidak ditemukan: " . implode(', ', array_slice($unknown, 0, 10)) . (count($unknown) > 10 ? ', …' : '') . '.');
                continue;
            }
            if (!$codes && $lease) {
                $ids = $lease->poles()->pluck('poles.id')->map(fn ($v) => (int) $v)->all(); // kosong = daftar tiang tetap
            }

            $data = [
                'name'                => $name,
                'lessor_type'         => $lessorType,
                'lessor_name'         => $this->str($row, 'nama_pemilik', 'lessor_name'),
                'lessor_contact'      => $this->str($row, 'kontak_pemilik', 'lessor_contact', 'kontak'),
                'contract_number'     => $number,
                'pole_count'          => (int) $count,
                'price_per_pole'      => $price,
                'billing_period'      => $period,
                'start_date'          => $dates['start_date'],
                'end_date'            => $dates['end_date'],
                'next_due_date'       => $dates['next_due_date'],
                'status'              => $status,
                // Akun & kategori Transaksi Kas dipertahankan (tidak ada di file).
                'finance_account_id'  => $lease?->finance_account_id,
                'finance_category_id' => $lease?->finance_category_id,
                'notes'               => $this->str($row, 'catatan', 'notes'),
                'pole_ids'            => $ids,
            ];

            try {
                $saved = Poles::saveLease($data, $lease, auth()->user());
            } catch (PolesException $e) {
                $this->fail("{$line}: " . $e->getMessage());
                continue;
            } catch (\Throwable $e) {
                $this->fail("{$line}: gagal disimpan — " . mb_substr($e->getMessage(), 0, 150));
                continue;
            }
            $lease ? $this->updated++ : $this->imported++;
            if ($saved->contract_number) $byNumber[mb_strtolower(trim($saved->contract_number))] = $saved;
            $byName[mb_strtolower(trim($saved->name))] ??= $saved;
            $seen[$key] = true;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

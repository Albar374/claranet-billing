<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Investor (Bagi Hasil Investor) — perusahaan aktif (koneksi default).
 * Kolom: nama*, no_wa, bank, no_rekening, atas_nama, catatan, aktif.
 * - Dicocokkan dengan NAMA (tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI, belum ada → dibuat.
 *   Nama kembar di database → baris dilewati (tidak jelas mana yang diubah).
 * - Link berbagi (token) tidak disentuh. Tidak pernah menghapus data.
 */
class InvestorImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!InvestorService::ready()) {
            $this->errors[] = 'Tabel Bagi Hasil Investor belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        /** @var array<string, Investor[]> $byName */
        $byName = [];
        foreach (Investor::query()->orderBy('id')->get() as $inv) {
            $byName[mb_strtolower(trim((string) $inv->name))][] = $inv;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;

            $name = $this->str($row, 'nama', 'name', 'investor');
            if ($name === '' || mb_strlen($name) > 150) {
                $this->fail("{$line}: kolom 'nama' wajib diisi (maks 150 karakter).");
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                $this->fail("{$line}: investor '{$name}' muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $seen[$key] = true;
            if (count($byName[$key] ?? []) > 1) {
                $this->fail("{$line}: ada lebih dari satu investor bernama '{$name}' — ubah lewat halaman Bagi Hasil Investor.");
                continue;
            }

            $data = [
                'name'         => $name,
                'phone'        => $this->str($row, 'no_wa', 'wa', 'whatsapp', 'phone', 'telepon') ?: null,
                'bank_name'    => $this->str($row, 'bank', 'bank_name', 'nama_bank') ?: null,
                'bank_account' => $this->str($row, 'no_rekening', 'rekening', 'bank_account') ?: null,
                'bank_holder'  => $this->str($row, 'atas_nama', 'bank_holder', 'pemilik_rekening') ?: null,
                'notes'        => $this->str($row, 'catatan', 'notes', 'keterangan') ?: null,
            ];
            foreach (['phone' => 30, 'bank_name' => 100, 'bank_account' => 60, 'bank_holder' => 150, 'notes' => 2000] as $f => $max) {
                if ($data[$f] !== null && mb_strlen($data[$f]) > $max) {
                    $this->fail("{$line}: kolom '{$f}' maks {$max} karakter.");
                    continue 2;
                }
            }

            $existing = $byName[$key][0] ?? null;
            $data['is_active'] = $this->bool($row['aktif'] ?? null, $existing ? (bool) $existing->is_active : true);

            if ($existing) {
                // Kolom yang tidak ada sama sekali di file → nilai lama dipertahankan (kolom ada tapi kosong = dikosongkan).
                $cols = ['phone' => ['no_wa', 'wa', 'whatsapp', 'phone', 'telepon'], 'bank_name' => ['bank', 'bank_name', 'nama_bank'],
                    'bank_account' => ['no_rekening', 'rekening', 'bank_account'], 'bank_holder' => ['atas_nama', 'bank_holder', 'pemilik_rekening'],
                    'notes' => ['catatan', 'notes', 'keterangan']];
                foreach ($cols as $f => $aliases) {
                    if (!array_intersect($aliases, array_keys($row))) unset($data[$f]);
                }
                $existing->update($data);
                $this->updated++;
            } else {
                $inv = Investor::create($data + ['created_by' => auth()->id()]);
                $byName[$key] = [$inv];
                $this->imported++;
            }
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

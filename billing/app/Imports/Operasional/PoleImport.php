<?php

namespace App\Imports\Operasional;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Tiang (Excel/CSV lewat Pengaturan → Import Data) — padanan impor CSV di halaman Tiang (Poles::importCsv tetap ada),
 * semantik sama: ditulis lewat Poles::savePole(), kunci alami KODE tiang (huruf besar); kode sudah ada → DIPERBARUI
 * (kolom kosong tidak menimpa), belum ada → dibuat (bawaan pemilik PLN, status Terpasang).
 * Kolom: kode*, pemilik, nama_pemilik, latitude, longitude, alamat, zona, odp, odc, status, catatan
 * (header bahasa Inggris templat CSV lama — code, owner_type, owner_name, address, zone, notes — juga diterima).
 */
class PoleImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = ['kode', 'pemilik', 'nama_pemilik', 'latitude', 'longitude', 'alamat', 'zona', 'odp', 'odc', 'status', 'catatan'];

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
        $zones = Poles::zoneOptions();
        $odps = Poles::odpOptions();
        $odcs = Poles::odcOptions();
        $seen = [];
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > Poles::IMPORT_MAX_ROWS) {
                $this->fail('Maksimal ' . Poles::IMPORT_MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $code = strtoupper($this->str($row, 'kode', 'code', 'kode_tiang'));
            if ($code === '' || mb_strlen($code) > 60) {
                $this->fail("{$line}: kolom 'kode' wajib diisi (maks 60 karakter).");
                continue;
            }
            if (isset($seen[$code])) {
                $this->fail("{$line}: kode {$code} muncul lebih dari sekali di file, dilewati.");
                continue;
            }

            $data = ['code' => $code];
            $owner = $this->str($row, 'pemilik', 'owner_type', 'jenis_pemilik');
            if ($owner !== '') {
                $data['owner_type'] = $this->keyFromMap(Poles::OWNER_TYPES, $owner, ['milik sendiri' => 'sendiri']);
                if (!$data['owner_type']) {
                    $this->fail("{$line} ({$code}): pemilik \"{$owner}\" tidak dikenal (pilihan: " . implode(', ', array_keys(Poles::OWNER_TYPES)) . ').');
                    continue;
                }
            }
            $status = $this->str($row, 'status');
            if ($status !== '') {
                $data['status'] = $this->keyFromMap(Poles::POLE_STATUSES, $status);
                if (!$data['status']) {
                    $this->fail("{$line} ({$code}): status \"{$status}\" tidak dikenal (pilihan: " . implode(', ', array_keys(Poles::POLE_STATUSES)) . ').');
                    continue;
                }
            }
            $lat = $this->str($row, 'latitude', 'lat');
            $lng = $this->str($row, 'longitude', 'lng', 'long');
            if ($lat !== '' || $lng !== '') {
                $data['latitude'] = str_replace(',', '.', $lat);
                $data['longitude'] = str_replace(',', '.', $lng);
            }
            foreach (['owner_name' => ['nama_pemilik', 'owner_name'], 'address' => ['alamat', 'address'], 'notes' => ['catatan', 'notes']] as $k => $keys) {
                $v = $this->str($row, ...$keys);
                if ($v !== '') $data[$k] = $v;
            }
            $bad = null;
            foreach (['zone_id' => [['zona', 'zone'], $zones, 'zona'], 'odp_id' => [['odp'], $odps, 'ODP'], 'odc_id' => [['odc'], $odcs, 'ODC']] as $k => [$keys, $opts, $label]) {
                $v = $this->str($row, ...$keys);
                if ($v === '') continue;
                $id = $this->idFromOptions($opts, $v);
                if (!$id) {
                    $bad = "{$line} ({$code}): {$label} \"{$v}\" tidak ditemukan.";
                    break;
                }
                $data[$k] = $id;
            }
            if ($bad) {
                $this->fail($bad);
                continue;
            }
            if (isset($data['zone_id'])) $data['regional_id'] = null; // regional mengikuti zona (Poles::savePole)

            try {
                $pole = Pole::query()->where('code', $code)->first();
                if ($pole) {
                    Poles::savePole($data, $pole, auth()->user());
                    $this->updated++;
                } else {
                    Poles::savePole($data + ['owner_type' => 'pln', 'status' => 'active'], null, auth()->user());
                    $this->imported++;
                }
                $seen[$code] = true;
            } catch (PolesException $e) {
                $this->fail("{$line} ({$code}): " . $e->getMessage());
            }
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

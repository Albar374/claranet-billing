<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Operasional\OperasionalLookups;
use App\Support\Features\FixedAsset\Asset;
use App\Support\Features\FixedAsset\FixedAsset;
use App\Support\Features\FixedAsset\FixedAssetException;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Aset Tetap (Pengaturan → Import Data) — perusahaan aktif (koneksi default), ditulis lewat FixedAsset::save().
 * Kolom: kode, nama*, kategori*, tanggal_perolehan*, harga_perolehan*, nilai_residu, umur_bulan*, metode, jenis_lokasi,
 *        lokasi, keterangan_lokasi, nomor_seri, catatan.
 * - Dicocokkan dengan KODE (huruf besar): sudah ada → DIPERBARUI (kolom kosong tidak menimpa; data keuangan aset yang
 *   sudah disusutkan tidak bisa diubah), belum ada / kode kosong → dibuat (kode kosong = otomatis AT-YYYY-####).
 * - kategori/metode/jenis_lokasi: kunci atau label (lihat sheet referensi). lokasi: nama POP / area / kantor persis.
 * Tidak pernah menghapus data. Izin tulis: fixed-assets.index.edit.
 */
class FixedAssetImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = [
        'kode', 'nama', 'kategori', 'tanggal_perolehan', 'harga_perolehan', 'nilai_residu', 'umur_bulan', 'metode',
        'jenis_lokasi', 'lokasi', 'keterangan_lokasi', 'nomor_seri', 'catatan',
    ];

    public const CATEGORY_ALIASES = [
        'kabel' => 'kabel_jaringan', 'jaringan' => 'kabel_jaringan', 'kabel jaringan' => 'kabel_jaringan',
        'kantor' => 'peralatan_kantor', 'peralatan kantor' => 'peralatan_kantor', 'mobil' => 'kendaraan', 'motor' => 'kendaraan',
    ];

    public const METHOD_ALIASES = [
        'gl' => 'straight_line', 'garis lurus' => 'straight_line', 'straight line' => 'straight_line', 'sl' => 'straight_line',
        'smg' => 'double_declining', 'saldo menurun' => 'double_declining', 'ddb' => 'double_declining', 'double declining' => 'double_declining',
    ];

    public const LOCATION_ALIASES = ['area' => 'zone', 'zona' => 'zone', 'kantor' => 'office', 'lainnya' => 'other'];

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!FixedAsset::ready()) {
            $this->errors[] = 'Tabel Aset Tetap belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(FixedAsset::PERMISSION_EDIT, $rows->count())) return;
        $locations = FixedAsset::locationOptions();
        $seen = [];
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > FixedAsset::IMPORT_MAX_ROWS) {
                $this->fail('Maksimal ' . FixedAsset::IMPORT_MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $code = mb_strtoupper($this->str($row, 'kode', 'code', 'kode_aset'));
            $tag = $code !== '' ? "{$line} ({$code})" : $line;
            if ($code !== '' && isset($seen[$code])) {
                $this->fail("{$tag}: kode muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $existing = $code !== '' ? Asset::query()->where('code', $code)->first() : null;

            $data = $existing ? [
                'code' => $existing->code, 'name' => $existing->name, 'category' => $existing->category,
                'acquisition_date' => $existing->acquisition_date?->toDateString(), 'cost' => (float) $existing->cost,
                'residual_value' => (float) $existing->residual_value, 'useful_life_months' => $existing->useful_life_months,
                'method' => $existing->method, 'location_type' => $existing->location_type, 'location_id' => $existing->location_id,
                'location_note' => $existing->location_note, 'serial_number' => $existing->serial_number,
                'inventory_item_id' => $existing->inventory_item_id, 'notes' => $existing->notes,
            ] : ['code' => $code, 'category' => 'lainnya', 'method' => 'straight_line', 'residual_value' => 0];

            $name = $this->str($row, 'nama', 'name', 'nama_aset');
            if ($name !== '') $data['name'] = $name;

            $cat = $this->str($row, 'kategori', 'category');
            if ($cat !== '') {
                $data['category'] = $this->keyFromMap(FixedAsset::CATEGORIES, $cat, self::CATEGORY_ALIASES);
                if (!$data['category']) {
                    $this->fail("{$tag}: kategori \"{$cat}\" tidak dikenal (pilihan: " . implode(', ', array_keys(FixedAsset::CATEGORIES)) . ').');
                    continue;
                }
            }

            $dateRaw = $row['tanggal_perolehan'] ?? ($row['tanggal'] ?? null);
            if ($dateRaw !== null && trim((string) $dateRaw) !== '') {
                $date = $this->date($dateRaw);
                if (!$date) {
                    $this->fail("{$tag}: tanggal_perolehan tidak valid.");
                    continue;
                }
                $data['acquisition_date'] = $date;
            }

            foreach (['cost' => ['harga_perolehan', 'harga'], 'residual_value' => ['nilai_residu', 'residu']] as $k => $keys) {
                $raw = null;
                foreach ($keys as $kk) {
                    if (isset($row[$kk]) && trim((string) $row[$kk]) !== '') {
                        $raw = $row[$kk];
                        break;
                    }
                }
                if ($raw === null) continue;
                $v = $this->num($raw);
                if ($v === null) {
                    $this->fail("{$tag}: {$keys[0]} \"{$raw}\" bukan angka.");
                    continue 2;
                }
                $data[$k] = $v;
            }

            $life = $this->str($row, 'umur_bulan', 'umur_ekonomis', 'umur');
            if ($life !== '') {
                if (!ctype_digit($life)) {
                    $this->fail("{$tag}: umur_bulan harus bilangan bulat (bulan).");
                    continue;
                }
                $data['useful_life_months'] = (int) $life;
            }

            $method = $this->str($row, 'metode', 'method');
            if ($method !== '') {
                $data['method'] = $this->keyFromMap(FixedAsset::METHODS, $method, self::METHOD_ALIASES);
                if (!$data['method']) {
                    $this->fail("{$tag}: metode \"{$method}\" tidak dikenal (garis lurus / saldo menurun ganda).");
                    continue;
                }
            }

            $locType = $this->str($row, 'jenis_lokasi', 'tipe_lokasi');
            $locName = $this->str($row, 'lokasi', 'pop', 'location');
            if ($locType !== '') {
                $type = $this->keyFromMap(FixedAsset::LOCATION_TYPES, $locType, self::LOCATION_ALIASES);
                if (!$type) {
                    $this->fail("{$tag}: jenis_lokasi \"{$locType}\" tidak dikenal (pop, area, kantor, lainnya).");
                    continue;
                }
                $data['location_type'] = $type;
                $data['location_id'] = null;
                if (in_array($type, ['pop', 'zone', 'office'], true)) {
                    $id = $this->idFromOptions($locations[$type] ?? [], $locName);
                    if (!$id) {
                        $this->fail("{$tag}: " . FixedAsset::LOCATION_TYPES[$type] . " \"{$locName}\" tidak ditemukan.");
                        continue;
                    }
                    $data['location_id'] = $id;
                } elseif ($locName !== '') {
                    $data['location_note'] = $locName;
                }
            }

            foreach (['location_note' => ['keterangan_lokasi'], 'serial_number' => ['nomor_seri', 'sn', 'serial_number'], 'notes' => ['catatan', 'notes']] as $k => $keys) {
                $v = $this->str($row, ...$keys);
                if ($v !== '') $data[$k] = $v;
            }

            foreach (['name' => 'nama', 'acquisition_date' => 'tanggal_perolehan', 'cost' => 'harga_perolehan', 'useful_life_months' => 'umur_bulan'] as $k => $label) {
                if (!isset($data[$k]) || $data[$k] === '' || $data[$k] === null) {
                    $this->fail("{$tag}: kolom '{$label}' wajib diisi.");
                    continue 2;
                }
            }

            try {
                $asset = FixedAsset::save($data, $existing, auth()->user());
                $existing ? $this->updated++ : $this->imported++;
                $seen[$asset->code] = true;
            } catch (FixedAssetException $e) {
                $this->fail("{$tag}: " . $e->getMessage());
            }
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

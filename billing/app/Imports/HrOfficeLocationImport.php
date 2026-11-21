<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrOfficeLocation;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Lokasi Kantor (titik absensi). Kolom: nama*, kode_cabang* (unik), latitude*, longitude*,
 * radius_meter (10–100000, default 100), alamat, aktif (ya/tidak, default ya).
 * - Dicocokkan lewat KODE CABANG (case-insensitive): sudah ada → DIPERBARUI dengan kolom yang diisi
 *   (kolom kosong tidak mengubah data lama). Belum ada → dibuat (latitude & longitude wajib).
 * - Koordinat memakai titik desimal (mis. -6.2088) — koma desimal juga diterima.
 */
class HrOfficeLocationImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $existing = HrOfficeLocation::all()
            ->keyBy(fn ($l) => mb_strtolower(trim($l->branch_code)))
            ->all();

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }

            $name    = $this->str($row, 'nama', 'name', 'lokasi');
            $code    = $this->str($row, 'kode_cabang', 'kode', 'branch_code');
            $address = $this->str($row, 'alamat', 'address');
            $latRaw  = $this->str($row, 'latitude', 'lat');
            $lngRaw  = $this->str($row, 'longitude', 'lng', 'long');
            $radRaw  = $this->str($row, 'radius_meter', 'radius', 'radius_meters');
            $actRaw  = $this->str($row, 'aktif', 'is_active', 'status');

            if ($code === '') {
                $this->errors[] = "{$line}: kolom 'kode_cabang' wajib diisi.";
                $this->skipped++;
                continue;
            }
            if (mb_strlen($code) > 50) {
                $this->errors[] = "{$line}: kode_cabang maksimal 50 karakter.";
                $this->skipped++;
                continue;
            }

            $key = mb_strtolower($code);
            $loc = $existing[$key] ?? null;

            if (!$loc && $name === '') {
                $this->errors[] = "{$line}: kolom 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }
            if (mb_strlen($name) > 191 || mb_strlen($address) > 500) {
                $this->errors[] = "{$line}: nama maksimal 191 karakter, alamat maksimal 500 karakter.";
                $this->skipped++;
                continue;
            }

            $lat = $this->coord($latRaw);
            $lng = $this->coord($lngRaw);
            if (!$loc && ($latRaw === '' || $lngRaw === '')) {
                $this->errors[] = "{$line}: latitude & longitude wajib diisi untuk lokasi baru.";
                $this->skipped++;
                continue;
            }
            if (($latRaw !== '' && ($lat === null || $lat < -90 || $lat > 90))
                || ($lngRaw !== '' && ($lng === null || $lng < -180 || $lng > 180))) {
                $this->errors[] = "{$line}: koordinat tidak valid (latitude -90..90, longitude -180..180, titik desimal).";
                $this->skipped++;
                continue;
            }

            $radius = null;
            if ($radRaw !== '') {
                $num = $this->num($radRaw);
                if ($num === null || $num < 10 || $num > 100000) {
                    $this->errors[] = "{$line}: radius_meter harus angka 10–100000.";
                    $this->skipped++;
                    continue;
                }
                $radius = (int) round($num);
            }

            $data = array_filter([
                'name'          => $name !== '' ? $name : null,
                'address'       => $address !== '' ? $address : null,
                'latitude'      => $lat,
                'longitude'     => $lng,
                'radius_meters' => $radius,
            ], fn ($v) => $v !== null);
            if ($actRaw !== '') {
                $data['is_active'] = $this->bool($actRaw);
            }

            if ($loc) {
                $loc->fill($data);
                if (!$loc->isDirty()) {
                    $this->skipped++;
                    continue;
                }
                $loc->save();
            } else {
                $existing[$key] = HrOfficeLocation::create($data + [
                    'branch_code'   => $code,
                    'radius_meters' => 100,
                    'is_active'     => true,
                ]);
            }
            $this->imported++;
        }
    }

    /** Koordinat desimal: "-6.2088", "-6,2088", angka Excel. Ribuan tidak dikenal di koordinat. */
    private function coord(string $v): ?float
    {
        $v = str_replace([' ', ','], ['', '.'], trim($v));
        return $v !== '' && is_numeric($v) ? (float) $v : null;
    }
}

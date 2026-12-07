<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Operasional\OperasionalLookups;
use App\Support\Features\Iot\Energy\Energy;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import tarif listrik khusus per lokasi (Energi IoT). Kolom: jenis_lokasi* (pop/odc/odp/kantor), lokasi* (nama persis),
 * tarif* (Rp/kWh), catatan. Lokasi sudah bertarif → diperbarui. Tidak pernah menghapus. Izin tulis: iot.index.edit.
 */
class IotEnergyTariffImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = ['jenis_lokasi', 'lokasi', 'tarif', 'catatan'];
    public const TYPES = ['pop', 'odc', 'odp', 'office'];
    public const TYPE_ALIASES = ['kantor' => 'office'];
    public const MAX_ROWS = 5000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Energy::ready()) {
            $this->errors[] = 'Tabel Energi IoT belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(Energy::PERMISSION_EDIT, $rows->count())) return;

        $lookup = [];
        $existing = array_flip(array_keys(Energy::tariffOverrides()));
        $n = 0;
        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $type = mb_strtolower($this->str($row, 'jenis_lokasi', 'jenis'));
            $type = self::TYPE_ALIASES[$type] ?? $type;
            if (!in_array($type, self::TYPES, true)) {
                $this->fail("{$line}: jenis_lokasi \"{$type}\" tidak dikenal (pop, odc, odp, kantor).");
                continue;
            }
            if (!isset($lookup[$type])) {
                $lookup[$type] = [];
                foreach (Energy::locationNames($type) as $id => $name) $lookup[$type][mb_strtolower(trim($name))][] = (int) $id;
            }
            $name = $this->str($row, 'lokasi', 'nama_lokasi', 'nama');
            $ids = $lookup[$type][mb_strtolower($name)] ?? [];
            if ($name === '' || !$ids) {
                $this->fail("{$line}: lokasi \"{$name}\" tidak ditemukan.");
                continue;
            }
            if (count($ids) > 1) {
                $this->fail("{$line}: ada lebih dari satu lokasi bernama \"{$name}\".");
                continue;
            }
            $tariff = $this->num($row['tarif'] ?? null);
            if ($tariff === null || $tariff < 0 || $tariff > 1000000) {
                $this->fail("{$line}: tarif tidak valid.");
                continue;
            }
            $note = $this->str($row, 'catatan', 'keterangan');
            $key = $type . ':' . $ids[0];
            Energy::setTariff($type, $ids[0], $tariff, $note !== '' ? $note : null);
            if (isset($existing[$key])) {
                $this->updated++;
            } else {
                $this->imported++;
                $existing[$key] = true;
            }
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

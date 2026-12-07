<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\IotEnergyTariffImport;
use App\Support\Features\Iot\Energy\Energy;
use Illuminate\Support\Facades\DB;

/**
 * Modul Perangkat IoT 1.0.66 — tarif listrik khusus per lokasi (Energi & Biaya Listrik per POP).
 * Export = tarif saat ini dengan kolom sama dengan template (bisa diedit lalu diimport ulang).
 */
class FiturIotEnergi
{
    public static function types(): array
    {
        return [
            'iot-tarif-listrik' => [
                'permission' => Energy::PERMISSION,
                'group' => 'operasional', 'label' => 'Tarif Listrik per Lokasi (IoT)', 'title' => 'Import Tarif Listrik per Lokasi',
                'desc'  => 'Tarif Rp/kWh khusus per POP / ODC / ODP / kantor untuk laporan Energi & Biaya Listrik IoT. Lokasi tanpa tarif khusus memakai tarif umum.',
                'icon'  => 'fa-bolt', 'color' => 'amber',
                'cols'  => 'jenis_lokasi*, lokasi*, tarif*, catatan',
                'import'   => IotEnergyTariffImport::class,
                'template' => fn () => self::template(),
                'export'   => fn () => new RowsExport('Tarif Listrik', IotEnergyTariffImport::HEADINGS, self::rows()),
                'count'    => fn () => Energy::ready() ? DB::table('iot_energy_tariffs')->count() : 0,
            ],
        ];
    }

    private static function rows(): array
    {
        if (!Energy::ready()) return [];
        $out = [];
        foreach (Energy::tariffList() as $t) {
            if (!in_array($t['type'], IotEnergyTariffImport::TYPES, true)) continue;
            $name = Energy::locationNames($t['type'], [$t['location_id']])[$t['location_id']] ?? '';
            $out[] = [$t['type'] === 'office' ? 'kantor' : $t['type'], $name, $t['tariff'], $t['notes']];
        }
        return $out;
    }

    private static function template(): TemplateExport
    {
        $names = function (string $type) {
            $rows = [['nama']];
            foreach (Energy::locationNames($type) as $n) $rows[] = [(string) $n];
            return $rows;
        };
        return new TemplateExport('Tarif Listrik', IotEnergyTariffImport::HEADINGS, [
            ['pop', 'POP Utama', 1444.70, 'Golongan B2'],
            ['kantor', 'Kantor Pusat', 1699.53, ''],
        ], [
            'Kolom wajib: jenis_lokasi, lokasi, tarif.',
            'jenis_lokasi: pop, odc, odp, kantor. lokasi: nama persis seperti di sheet referensi.',
            'tarif: Rp per kWh (desimal boleh, mis. 1444,70). Lokasi yang sudah punya tarif khusus → DIPERBARUI. Tidak ada data yang dihapus.',
            'Lokasi tanpa tarif khusus memakai tarif umum (Energi & Biaya Listrik → Pengaturan). Tarif berlaku untuk perhitungan berikutnya.',
            'Hapus baris contoh sebelum import.',
        ], [
            'POP'    => $names('pop'),
            'ODC'    => $names('odc'),
            'Kantor' => $names('office'),
        ]);
    }
}

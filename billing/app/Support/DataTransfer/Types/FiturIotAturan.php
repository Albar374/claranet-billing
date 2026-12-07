<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\IotRuleImport;
use App\Models\IotRule;
use App\Support\Features\Iot\Rules\IotRules;
use Illuminate\Support\Facades\DB;

/**
 * Modul Perangkat IoT 1.0.66 — Aturan Peringatan IoT (data setup). Peringatan (iot_alerts) TIDAK diimpor — dibuat sistem.
 * Export = aturan saat ini dengan kolom sama dengan template (bisa diedit lalu diimport ulang). Perusahaan aktif.
 */
class FiturIotAturan
{
    public static function types(): array
    {
        return [
            'iot-aturan-peringatan' => [
                'permission' => IotRules::PERMISSION,
                'group' => 'operasional', 'label' => 'Aturan Peringatan IoT', 'title' => 'Import Aturan Peringatan IoT',
                'desc'  => 'Aturan perangkat IoT (metrik, ambang, durasi, jadwal, tujuan WA/cabang/staf, tiket/insiden). Dicocokkan dengan nama aturan; yang sudah ada diperbarui.',
                'icon'  => 'fa-bell', 'color' => 'red',
                'cols'  => 'nama*, perangkat, jenis_perangkat, jenis_lokasi, lokasi, metrik, operator*, ambang, durasi_menit, jadwal, jadwal_hari, jadwal_dari, jadwal_sampai, tingkat, nomor_wa, grup_wa, kirim_cabang, role_staf, buat_tiket, buat_insiden, cooldown_menit, pulih_otomatis, aktif',
                'import'   => IotRuleImport::class,
                'template' => fn () => self::template(),
                'export'   => fn () => new RowsExport('Aturan IoT', IotRuleImport::HEADINGS, self::rows()),
                'count'    => fn () => IotRules::ready() ? IotRule::query()->count() : 0,
            ],
        ];
    }

    private static function rows(): array
    {
        if (!IotRules::ready()) return [];
        $conn = DB::getDefaultConnection();
        $devices = DB::table('iot_devices')->pluck('name', 'id');
        $locAlias = array_flip(IotRuleImport::LOCATION_ALIASES);
        $out = [];
        foreach (IotRule::orderBy('name')->get() as $r) {
            $s = $r->schedule ?: [];
            $locName = '';
            if ($r->location_type && $r->location_id) {
                $label = IotRules::locationLabel($conn, $r->location_type, (int) $r->location_id);
                $prefix = (IotRules::LOCATION_TYPES[$r->location_type] ?? '') . ' ';
                $locName = str_starts_with($label, $prefix) ? substr($label, strlen($prefix)) : $label;
            }
            $out[] = [
                $r->name, $r->device_id ? ($devices[$r->device_id] ?? '') : '', $r->device_type,
                $r->location_type ? ($locAlias[$r->location_type] ?? $r->location_type) : '', $locName,
                $r->metric, $r->operator, $r->threshold, $r->duration_minutes,
                !empty($s['from']) ? (($s['mode'] ?? 'inside') === 'outside' ? 'di_luar' : 'di_dalam') : '',
                !empty($s['from']) ? implode(',', (array) ($s['days'] ?? [])) : '', $s['from'] ?? '', $s['to'] ?? '',
                $r->severity, implode(',', (array) $r->action('wa_numbers', [])), implode(',', (array) $r->action('wa_groups', [])),
                (bool) $r->action('branch_targets'), implode(',', (array) $r->action('staff_roles', [])),
                (bool) $r->action('create_ticket'), (bool) $r->action('create_incident'), $r->cooldown_minutes,
                (bool) $r->auto_resolve, (bool) $r->is_active,
            ];
        }
        return $out;
    }

    private static function template(): TemplateExport
    {
        $ref = fn (array $map) => array_merge([['kode', 'arti']], array_map(fn ($k, $v) => [(string) $k, is_array($v) ? $v[0] : $v], array_keys($map), $map));
        return new TemplateExport('Aturan IoT', IotRuleImport::HEADINGS, [
            ['Suhu POP Utama > 40', '', 'sensor_th', 'pop', 'POP Utama', 'temperature', '>', 40, 5, '', '', '', '', 'warning',
                '081234567890', '', 'ya', 'Administrator', 'tidak', 'tidak', 30, 'ya', 'tidak'],
            ['Pintu kabinet di luar jam kerja', '', 'sensor_door', '', '', 'door_open', '==', 1, 0, 'di_luar', '1,2,3,4,5,6', '08:00', '17:00',
                'critical', '', '120363000000000000@g.us', 'ya', '', 'ya', 'tidak', 60, 'ya', 'tidak'],
        ], [
            'Kolom wajib: nama, operator; metrik & ambang wajib kecuali operator = offline.',
            'operator: >, >=, <, <=, == (sama dengan), != (tidak sama dengan), offline (perangkat offline).',
            'Metrik biner pakai 1/0: mains 0 = PLN padam, door_open 1 = pintu terbuka, ups_on_battery 1 = UPS pakai baterai.',
            'Cakupan (opsional): perangkat = nama persis; jenis_perangkat; jenis_lokasi (pop, odc, odp, kantor, pelanggan, lainnya) + lokasi = nama persis. Kosong semua = seluruh perangkat.',
            'jadwal: di_luar / di_dalam (kosong = setiap saat); jadwal_hari 1-7 (1 = Senin) atau sen,sel,...; jadwal_dari & jadwal_sampai HH:MM.',
            'tingkat: info, warning, critical. nomor_wa & grup_wa (…@g.us) pisahkan koma. role_staf = nama role, pisahkan koma.',
            'buat_insiden hanya berlaku untuk jenis_lokasi pop/odc. aktif default tidak — periksa lalu aktifkan dari halaman Aturan.',
            'Aturan dengan nama yang sudah ada → DIPERBARUI. Tidak ada data yang dihapus. Hapus baris contoh sebelum import.',
        ], [
            'Metrik'          => $ref(IotRules::METRICS),
            'Jenis Perangkat' => $ref(IotRules::DEVICE_TYPES),
        ]);
    }
}

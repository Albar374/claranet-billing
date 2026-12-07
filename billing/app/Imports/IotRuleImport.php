<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Operasional\OperasionalLookups;
use App\Models\IotRule;
use App\Support\Features\Iot\Rules\IotRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Aturan Peringatan IoT. Dicocokkan dengan nama aturan (sudah ada → diperbarui, termasuk template bawaan).
 * Tidak pernah menghapus. Izin tulis: iot.index.edit. Koneksi = perusahaan aktif.
 */
class IotRuleImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = [
        'nama', 'perangkat', 'jenis_perangkat', 'jenis_lokasi', 'lokasi', 'metrik', 'operator', 'ambang', 'durasi_menit',
        'jadwal', 'jadwal_hari', 'jadwal_dari', 'jadwal_sampai', 'tingkat', 'nomor_wa', 'grup_wa', 'kirim_cabang',
        'role_staf', 'buat_tiket', 'buat_insiden', 'cooldown_menit', 'pulih_otomatis', 'aktif',
    ];
    public const LOCATION_ALIASES = ['kantor' => 'office', 'pelanggan' => 'customer', 'lainnya' => 'other'];
    public const DAY_ALIASES = ['sen' => 1, 'sel' => 2, 'rab' => 3, 'kam' => 4, 'jum' => 5, 'sab' => 6, 'min' => 7];
    public const MAX_ROWS = 2000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    private array $lookup = [];

    public function collection(Collection $rows): void
    {
        if (!IotRules::ready()) {
            $this->errors[] = 'Tabel aturan IoT belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(IotRules::PERMISSION . '.edit', $rows->count())) return;

        $n = 0;
        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }
            try {
                $data = $this->parse($row, $line);
            } catch (\InvalidArgumentException $e) {
                $this->fail($e->getMessage());
                continue;
            }
            $existing = IotRule::where('name', $data['name'])->first();
            if ($existing) {
                $existing->update($data);
                DB::table('iot_rule_states')->where('rule_id', $existing->id)->delete();
                $this->updated++;
            } else {
                IotRule::create($data);
                $this->imported++;
            }
        }
    }

    private function parse(array $row, string $line): array
    {
        $bad = fn (string $m) => throw new \InvalidArgumentException("{$line}: {$m}");

        $name = $this->str($row, 'nama');
        if ($name === '') $bad('nama wajib diisi.');

        $op = $this->str($row, 'operator');
        if ($op === '=') $op = '==';
        if ($op === '<>') $op = '!=';
        if (!array_key_exists($op, IotRules::OPERATORS)) $bad("operator \"{$op}\" tidak dikenal (>, >=, <, <=, ==, !=, offline).");

        $metric = null;
        $threshold = null;
        if ($op !== 'offline') {
            $metric = mb_strtolower($this->str($row, 'metrik'));
            if (!array_key_exists($metric, IotRules::METRICS)) $bad("metrik \"{$metric}\" tidak dikenal.");
            $threshold = $this->num($row['ambang'] ?? null);
            if ($threshold === null) $bad('ambang wajib diisi (kecuali operator offline).');
        }

        $deviceId = null;
        if (($dev = $this->str($row, 'perangkat')) !== '') {
            $ids = DB::table('iot_devices')->where('name', $dev)->pluck('id');
            if ($ids->count() !== 1) $bad($ids->isEmpty() ? "perangkat \"{$dev}\" tidak ditemukan." : "ada lebih dari satu perangkat bernama \"{$dev}\".");
            $deviceId = (int) $ids->first();
        }

        $type = mb_strtolower($this->str($row, 'jenis_perangkat'));
        if ($type !== '' && !array_key_exists($type, IotRules::DEVICE_TYPES)) $bad("jenis_perangkat \"{$type}\" tidak dikenal.");

        $locType = mb_strtolower($this->str($row, 'jenis_lokasi'));
        $locType = self::LOCATION_ALIASES[$locType] ?? $locType;
        if ($locType !== '' && !array_key_exists($locType, IotRules::LOCATION_TYPES)) $bad("jenis_lokasi \"{$locType}\" tidak dikenal (pop, odc, odp, kantor, pelanggan, lainnya).");
        $locId = null;
        if ($locType !== '' && ($loc = $this->str($row, 'lokasi')) !== '') {
            $ids = $this->locationIds($locType)[mb_strtolower($loc)] ?? [];
            if (count($ids) !== 1) $bad($ids ? "ada lebih dari satu lokasi bernama \"{$loc}\"." : "lokasi \"{$loc}\" tidak ditemukan.");
            $locId = $ids[0];
        }

        $schedule = null;
        $mode = mb_strtolower($this->str($row, 'jadwal'));
        if ($mode !== '') {
            $mode = in_array($mode, ['di_luar', 'di luar', 'luar', 'outside'], true) ? 'outside'
                : (in_array($mode, ['di_dalam', 'di dalam', 'dalam', 'inside', 'hanya'], true) ? 'inside' : null);
            if (!$mode) $bad('jadwal harus di_luar / di_dalam (atau kosong).');
            $from = $this->time($row['jadwal_dari'] ?? null);
            $to = $this->time($row['jadwal_sampai'] ?? null);
            if (!$from || !$to) $bad('jadwal_dari & jadwal_sampai wajib (HH:MM) bila jadwal diisi.');
            $days = [];
            foreach (preg_split('/[\s,;]+/', mb_strtolower($this->str($row, 'jadwal_hari'))) as $d) {
                if ($d === '') continue;
                $v = self::DAY_ALIASES[mb_substr($d, 0, 3)] ?? (ctype_digit($d) ? (int) $d : null);
                if (!$v || $v < 1 || $v > 7) $bad("jadwal_hari \"{$d}\" tidak dikenal (1-7 atau sen..min).");
                $days[] = $v;
            }
            $schedule = ['mode' => $mode, 'days' => array_values(array_unique($days ?: [1, 2, 3, 4, 5, 6, 7])),
                'from' => substr($from, 0, 5), 'to' => substr($to, 0, 5)];
        }

        $sev = mb_strtolower($this->str($row, 'tingkat')) ?: 'warning';
        $sev = ['peringatan' => 'warning', 'kritis' => 'critical'][$sev] ?? $sev;
        if (!array_key_exists($sev, IotRules::SEVERITIES)) $bad("tingkat \"{$sev}\" tidak dikenal (info, warning/peringatan, critical/kritis).");

        $split = fn (string $s) => array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $s)))));
        $numbers = array_values(array_filter(array_map(fn ($x) => IotRules::normalizeNumber($x), $split($this->str($row, 'nomor_wa'))), fn ($x) => strlen($x) >= 9));
        $groups = $split($this->str($row, 'grup_wa'));
        foreach ($groups as $g) if (!str_ends_with($g, '@g.us')) $bad("grup_wa \"{$g}\" harus berakhiran @g.us.");
        $roles = array_values(array_filter(array_map('trim', explode(',', $this->str($row, 'role_staf')))));

        $num = fn (string $k, int $def) => ($v = $this->num($row[$k] ?? null)) === null ? $def : max(0, min(10080, (int) $v));

        return [
            'name'             => mb_substr($name, 0, 150),
            'device_id'        => $deviceId,
            'device_type'      => $type ?: null,
            'location_type'    => $locType ?: null,
            'location_id'      => $locId,
            'metric'           => $metric,
            'operator'         => $op,
            'threshold'        => $threshold,
            'duration_minutes' => $num('durasi_menit', 0),
            'schedule'         => $schedule,
            'severity'         => $sev,
            'actions'          => [
                'wa_numbers'      => $numbers,
                'wa_groups'       => $groups,
                'branch_targets'  => $this->bool($row['kirim_cabang'] ?? null, false),
                'staff_roles'     => $roles,
                'staff_users'     => [],
                'create_ticket'   => $this->bool($row['buat_tiket'] ?? null, false),
                'create_incident' => $this->bool($row['buat_insiden'] ?? null, false) && in_array($locType, ['pop', 'odc'], true),
            ],
            'cooldown_minutes' => $num('cooldown_menit', 30),
            'auto_resolve'     => $this->bool($row['pulih_otomatis'] ?? null, true),
            'is_active'        => $this->bool($row['aktif'] ?? null, false),
        ];
    }

    /** nama lokasi (lowercase) => [id, ...] per jenis. POP/ODC/ODP bersama (mysql); kantor = cabang; pelanggan = koneksi aktif. */
    private function locationIds(string $type): array
    {
        if (isset($this->lookup[$type])) return $this->lookup[$type];
        $map = ['pop' => ['mysql', 'pops'], 'odc' => ['mysql', 'odcs'], 'odp' => ['mysql', 'odps'], 'office' => [null, 'branches'], 'customer' => [null, 'customers']];
        $out = [];
        if (isset($map[$type])) {
            try {
                foreach (DB::connection($map[$type][0])->table($map[$type][1])->pluck('name', 'id') as $id => $name) {
                    $out[mb_strtolower(trim((string) $name))][] = (int) $id;
                }
            } catch (\Throwable) {
            }
        }
        return $this->lookup[$type] = $out;
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mirror (duplikasi dua arah) OLT admin/ISP antara Perusahaan A (mysql) dan B
 * (mysql_b) supaya kedua perusahaan punya daftar OLT IDENTIK dengan id yang SAMA.
 *
 * Kenapa id harus sama: onu_data dipakai bersama (di-pin ke mysql) & dikunci oleh
 * olt_device_id. Kalau id sebuah OLT fisik beda antar DB, data ONU akan tabrakan
 * (mis. PALAPA-A id=3 vs CIBODAS-B id=3). Command ini memberi id global unik per
 * OLT (identitas = host + reseller) lalu menyamakannya di kedua DB.
 *
 * Hanya OLT admin (reseller_id NULL) yang di-mirror; OLT khusus reseller tidak
 * (terikat reseller/zona spesifik per-perusahaan). Idempotent — aman diulang.
 */
class MirrorOltDevicesCommand extends Command
{
    protected $signature = 'app:mirror-olt-devices {--dry-run : Tampilkan rencana tanpa mengubah data}';
    protected $description = 'Samakan & mirror OLT admin antar DB Perusahaan A & B (id konsisten)';

    private const A = CompanyContext::CONNECTION_A;   // mysql
    private const B = CompanyContext::CONNECTION_B;   // mysql_b

    // Kolom yang di-mirror (zone_id/router_id/reseller_id sengaja di-NULL pada
    // salinan ke DB lawan karena FK-nya per-perusahaan).
    private const COPY_COLS = [
        'name', 'device_type', 'brand', 'model', 'host', 'port', 'ssh_port',
        'snmp_port', 'netconf_port', 'username', 'password', 'enable_password',
        'snmp_community', 'snmp_version', 'connection_type', 'latitude',
        'longitude', 'description', 'is_active',
    ];

    /** Daftar tabel (selain olt_devices) di koneksi $conn yang punya kolom olt_device_id. */
    private function tablesWithOltRef(string $conn): array
    {
        static $cache = [];
        if (isset($cache[$conn])) return $cache[$conn];

        $out = [];
        $key = 'Tables_in_' . DB::connection($conn)->getDatabaseName();
        foreach (DB::connection($conn)->select('SHOW TABLES') as $row) {
            $tn = $row->$key;
            if ($tn === 'olt_devices') continue;
            if (\Schema::connection($conn)->hasColumn($tn, 'olt_device_id')) {
                $out[] = $tn;
            }
        }
        return $cache[$conn] = $out;
    }

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $this->info($dry ? '[DRY-RUN] Tidak ada data yang diubah.' : 'Menjalankan mirror OLT...');

        // 1. Ambil OLT admin (reseller_id NULL) dari kedua DB.
        $aOlts = DB::connection(self::A)->table('olt_devices')->whereNull('reseller_id')->get();
        $bOlts = DB::connection(self::B)->table('olt_devices')->whereNull('reseller_id')->get();

        $sig = fn($o) => strtolower(trim((string) $o->host)) . '|' . ((int) ($o->reseller_id ?? 0));

        // 2. Bangun peta kanonik: signature → id. Seed dari A (id A dipertahankan).
        $canonical = [];                 // sig => id
        $rowBySig  = [];                 // sig => row (sumber data)
        foreach ($aOlts as $o) {
            $s = $sig($o);
            $canonical[$s] = (int) $o->id;
            $rowBySig[$s]  = $o;
        }

        // id bebas berikutnya = max id di KEDUA DB + 1 (hindari tabrakan apa pun).
        $maxA = (int) DB::connection(self::A)->table('olt_devices')->max('id');
        $maxB = (int) DB::connection(self::B)->table('olt_devices')->max('id');
        $nextId = max($maxA, $maxB) + 1;

        // OLT yang hanya ada di B → beri id kanonik baru (atau id B kalau bebas).
        foreach ($bOlts as $o) {
            $s = $sig($o);
            if (isset($canonical[$s])) continue;        // sudah ada di A
            $canonical[$s] = $nextId++;
            $rowBySig[$s]  = $o;
        }

        $this->line('');
        $this->info('Peta id kanonik (host → id):');
        foreach ($canonical as $s => $id) {
            $this->line(sprintf('  %-22s → id %d', explode('|', $s)[0], $id));
        }
        $this->line('');

        $changes = 0;

        // 3. Untuk tiap DB, pastikan semua signature ada dengan id kanonik.
        foreach ([self::A, self::B] as $conn) {
            $existing = DB::connection($conn)->table('olt_devices')->whereNull('reseller_id')->get();
            $bySig = [];
            foreach ($existing as $o) $bySig[$sig($o)] = $o;

            // 3a. Re-number dulu OLT yang id-nya salah (hindari tabrakan PK saat insert).
            foreach ($bySig as $s => $o) {
                $target = $canonical[$s];
                if ((int) $o->id !== $target) {
                    $this->warn(sprintf('[%s] re-id "%s" : %d → %d', $conn, $o->name, $o->id, $target));
                    $changes++;
                    if (!$dry) {
                        DB::connection($conn)->table('olt_devices')->where('id', $o->id)->update(['id' => $target]);
                        // Remap SEMUA tabel di DB ini yang mereferensi olt_device_id
                        // (customers, tiket, network map, dll) supaya tak ada link putus.
                        foreach ($this->tablesWithOltRef($conn) as $refTable) {
                            DB::connection($conn)->table($refTable)
                                ->where('olt_device_id', $o->id)->update(['olt_device_id' => $target]);
                        }
                    }
                }
            }

            // 3b. Insert OLT yang belum ada di DB ini (salin dari sumber).
            foreach ($canonical as $s => $id) {
                if (isset($bySig[$s])) continue;           // sudah ada
                $src = $rowBySig[$s];
                $this->info(sprintf('[%s] INSERT "%s" sebagai id %d', $conn, $src->name, $id));
                $changes++;
                if (!$dry) {
                    $data = ['id' => $id, 'reseller_id' => null, 'zone_id' => null, 'router_id' => null,
                             'created_at' => now(), 'updated_at' => now(), 'last_connected' => null];
                    foreach (self::COPY_COLS as $c) {
                        $data[$c] = $src->$c ?? null;
                    }
                    DB::connection($conn)->table('olt_devices')->insert($data);
                }
            }
        }

        $this->line('');
        if ($dry) {
            $this->info("[DRY-RUN] {$changes} perubahan akan dilakukan. Jalankan tanpa --dry-run untuk menerapkan.");
        } else {
            $this->info("Selesai. {$changes} perubahan diterapkan. Kedua DB kini punya daftar OLT admin identik.");
        }
        return self::SUCCESS;
    }
}

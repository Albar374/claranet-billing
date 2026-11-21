<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Package;
use App\Services\CompanyContext;
use App\Services\RadiusService;
use Illuminate\Console\Command;

/**
 * AUDIT: cari pelanggan yang di RADIUS memakai IP Pool yang TIDAK sesuai paketnya.
 *
 * Rantai pemetaan yang benar:
 *   Customer.package_id → Package.mikrotik_profile  (= radusergroup.groupname)
 *   radgroupreply[groupname, 'Framed-Pool']         (= pool yang seharusnya)
 *   radippool.pool_name WHERE username = <pppoe>    (= pool yang sedang di-lease)
 *
 * Mismatch yang dilaporkan:
 *   - GROUP   : radusergroup.groupname ≠ package.mikrotik_profile
 *   - POOL    : lease (radippool) berasal dari pool ≠ Framed-Pool paket
 *   - NO-POOL : paket tak punya Framed-Pool tapi pelanggan punya lease pool
 *
 * Default READ-ONLY. Opsi --fix MEMBEBASKAN lease yang salah (set free) supaya
 * sqlippool mengalokasikan ulang dari pool yang benar saat pelanggan reconnect —
 * ini akan mengubah IP pelanggan (perlu redial). Hanya untuk pelanggan yang memang
 * ada di RADIUS ("ketika radius konek").
 */
class RadiusAuditPools extends Command
{
    protected $signature = 'radius:audit-pools
        {--fix        : Bebaskan lease pool yang salah agar re-alokasi dari pool paket (ubah IP, perlu reconnect)}
        {--limit=100  : Maksimum baris mismatch yang ditampilkan}';

    protected $description = 'Audit pelanggan yang memakai IP Pool RADIUS tidak sesuai paket (opsional --fix bebaskan lease).';

    public function handle(RadiusService $radius): int
    {
        if (!$radius->enabled()) {
            $this->error('Integrasi RADIUS belum diaktifkan (menu RADIUS › Koneksi Server).');
            return self::FAILURE;
        }
        try {
            $conn = $radius->connection();
            $conn->getPdo();
        } catch (\Throwable $e) {
            $this->error('Gagal konek server RADIUS: ' . $e->getMessage());
            return self::FAILURE;
        }

        $cfg = $radius->config();
        $this->info("Server RADIUS: {$cfg['host']}:{$cfg['port']} / {$cfg['database']}");
        $fix   = (bool) $this->option('fix');
        $limit = max(1, (int) $this->option('limit'));

        // Peta group → Framed-Pool (global; server RADIUS shared A&B).
        $groupPool = $conn->table('radgroupreply')
            ->where('attribute', 'Framed-Pool')
            ->pluck('value', 'groupname')
            ->map(fn ($v) => trim((string) $v))
            ->all();

        $rows = [];                 // baris mismatch utk ditampilkan
        $counts = ['group' => 0, 'pool' => 0, 'nopool' => 0, 'checked' => 0, 'freed' => 0];

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $db) {
            $pkgProfiles = Package::on($db)->pluck('mikrotik_profile', 'id')->all();

            Customer::on($db)
                ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                ->select(['id', 'customer_id', 'name', 'package_id', 'pppoe_username'])
                ->chunkById(500, function ($chunk) use ($conn, $groupPool, $pkgProfiles, &$rows, &$counts, $fix, $db) {
                    $users = $chunk->pluck('pppoe_username')->map(fn ($u) => trim((string) $u))
                        ->filter()->unique()->values()->all();
                    if (!$users) return;

                    // Group aktual tiap user (ambil satu groupname per user).
                    $userGroup = $conn->table('radusergroup')->whereIn('username', $users)
                        ->get(['username', 'groupname'])
                        ->groupBy('username')
                        ->map(fn ($g) => trim((string) $g->first()->groupname))
                        ->all();

                    // Lease aktif: pool_name yg di-lease ke tiap user (username terisi).
                    $leases = $conn->table('radippool')->whereIn('username', $users)
                        ->get(['username', 'pool_name'])
                        ->groupBy('username')
                        ->map(fn ($g) => $g->pluck('pool_name')->map(fn ($p) => trim((string) $p))->unique()->values()->all())
                        ->all();

                    foreach ($chunk as $c) {
                        $user = trim((string) $c->pppoe_username);
                        $inRadius = isset($userGroup[$user]) || isset($leases[$user]);
                        if (!$inRadius) continue;               // tak ada di RADIUS → lewati
                        $counts['checked']++;

                        $expectGroup = trim((string) ($pkgProfiles[$c->package_id] ?? ''));
                        $expectPool  = $expectGroup !== '' ? trim((string) ($groupPool[$expectGroup] ?? '')) : '';
                        $actualGroup = $userGroup[$user] ?? '';
                        $leased      = $leases[$user] ?? [];

                        $issues = [];
                        if ($expectGroup !== '' && $actualGroup !== $expectGroup) {
                            $issues[] = 'GROUP';
                            $counts['group']++;
                        }
                        // pool yang di-lease tapi bukan pool paket
                        $wrongPools = $expectPool !== ''
                            ? array_values(array_filter($leased, fn ($p) => $p !== $expectPool))
                            : [];
                        if ($wrongPools) {
                            $issues[] = 'POOL';
                            $counts['pool']++;
                        }
                        if ($expectPool === '' && $leased) {
                            $issues[] = 'NO-POOL';
                            $counts['nopool']++;
                        }

                        if (!$issues) continue;

                        $rows[] = [
                            'db'      => $db === CompanyContext::CONNECTION_A ? 'A' : 'B',
                            'cid'     => $c->customer_id,
                            'user'    => $user,
                            'expectG' => $expectGroup ?: '—',
                            'actualG' => $actualGroup ?: '—',
                            'expectP' => $expectPool ?: '—',
                            'leased'  => $leased ? implode(',', $leased) : '—',
                            'issue'   => implode('+', $issues),
                        ];

                        // --fix: bebaskan lease dari pool yang salah → re-alokasi saat reconnect.
                        if ($fix && $wrongPools) {
                            foreach ($wrongPools as $wp) {
                                $freed = $conn->table('radippool')
                                    ->where('username', $user)->where('pool_name', $wp)
                                    ->update([
                                        'username'         => '',
                                        'callingstationid' => '',
                                        'pool_key'         => '0',
                                        // expiry_time NOT NULL di sebagian server → set masa lalu (bukan null).
                                        'expiry_time'      => '2000-01-01 00:00:00',
                                    ]);
                                $counts['freed'] += (int) $freed;
                            }
                        }
                    }
                });
        }

        $this->newLine();
        if (!$rows) {
            $this->info("Tidak ada mismatch. {$counts['checked']} pelanggan RADIUS dicek — semua pool sesuai paket.");
            return self::SUCCESS;
        }

        $this->warn("Ditemukan mismatch pada " . count($rows) . " pelanggan (dari {$counts['checked']} dicek):");
        $this->table(
            ['DB', 'ID', 'Username', 'Group Paket', 'Group Aktual', 'Pool Paket', 'Pool Di-lease', 'Masalah'],
            collect($rows)->take($limit)->map(fn ($r) => array_values($r))->all()
        );
        if (count($rows) > $limit) {
            $this->line('  … ' . (count($rows) - $limit) . ' baris lagi (naikkan --limit untuk lihat semua).');
        }
        $this->newLine();
        $this->line("Ringkasan: GROUP salah={$counts['group']}, POOL salah={$counts['pool']}, NO-POOL={$counts['nopool']}.");
        if ($fix) {
            $this->info("--fix: {$counts['freed']} lease dibebaskan. Pelanggan akan dapat IP dari pool paket saat reconnect.");
            $this->line('Catatan: group yang salah TIDAK diubah di sini — jalankan sinkron pelanggan / simpan ulang paket untuk memperbaiki radusergroup.');
        } else {
            $this->line('Jalankan dengan --fix untuk membebaskan lease pool yang salah (akan mengubah IP, perlu reconnect).');
        }
        return self::SUCCESS;
    }
}

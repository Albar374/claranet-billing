<?php

namespace App\Console\Commands;

use App\Services\RadiusService;
use Illuminate\Console\Command;

/**
 * Bersihkan baris kembar di server RADIUS. Skema FreeRADIUS/daloRADIUS TIDAK punya
 * UNIQUE pada radcheck/radusergroup, jadi pola tulis lama ("cek dulu lalu insert",
 * tidak atomik) bisa menyisakan secret dobel/triple. Command ini merapikan data
 * yang sudah terlanjur kembar, dan opsional menambah UNIQUE index biar DB sendiri
 * yang menjamin 1 baris ke depan.
 *
 * Jalan lewat koneksi RADIUS yang di-set di menu RADIUS › Koneksi Server, jadi
 * eksekusi ini menunjuk ke server yang sama dengan dual-write aplikasi.
 *
 * Aturan simpan: untuk tiap grup kembar, SISAKAN id terkecil, hapus sisanya.
 *  - radcheck      : kembar per (username, attribute)
 *  - radreply      : kembar per (username, attribute)
 *  - radusergroup  : kembar per (username, groupname)
 *  - userinfo      : kembar per (username)
 */
class RadiusDedupeSecrets extends Command
{
    protected $signature = 'radius:dedupe
        {--dry-run : Hanya hitung & tampilkan jumlah baris kembar, tidak menghapus}
        {--index   : Setelah bersih, tambahkan UNIQUE index radcheck/radusergroup}';

    protected $description = 'Bersihkan baris kembar (secret dobel) di server RADIUS (radcheck/radreply/radusergroup/userinfo).';

    public function handle(RadiusService $radius): int
    {
        if (!$radius->enabled()) {
            $this->error('Integrasi RADIUS belum diaktifkan (menu RADIUS › Koneksi Server).');
            return self::FAILURE;
        }

        try {
            $conn = $radius->connection();
            $conn->getPdo(); // paksa konek lebih awal supaya error jaringan kelihatan jelas
        } catch (\Throwable $e) {
            $this->error('Gagal konek server RADIUS: ' . $e->getMessage());
            return self::FAILURE;
        }

        $cfg = $radius->config();
        $this->info("Server RADIUS: {$cfg['host']}:{$cfg['port']} / {$cfg['database']}");

        // Tabel → kolom penentu "kembar" (selain id). Baris dengan kombinasi kolom
        // ini sama persis dianggap duplikat; yang disisakan id terkecil.
        $plan = [
            'radcheck'     => ['username', 'attribute'],
            'radreply'     => ['username', 'attribute'],
            'radusergroup' => ['username', 'groupname'],
            'userinfo'     => ['username'],
        ];

        $dryRun = (bool) $this->option('dry-run');
        $total  = 0;

        foreach ($plan as $table => $cols) {
            $schema = $conn->getSchemaBuilder();
            if (!$schema->hasTable($table) || !$schema->hasColumn($table, 'id')) {
                $this->line("  • {$table}: dilewati (tabel/kolom id tidak ada)");
                continue;
            }

            // Hitung baris berlebih = SUM(n-1) dari grup yang punya lebih dari 1 baris.
            $groups = $conn->table($table)
                ->selectRaw(implode(',', $cols) . ', COUNT(*) as n')
                ->groupBy($cols)
                ->havingRaw('COUNT(*) > 1')
                ->get();
            $extra = $groups->sum(fn ($g) => (int) $g->n - 1);

            if ($extra === 0) {
                $this->line("  • {$table}: bersih (tidak ada kembar)");
                continue;
            }

            $this->warn("  • {$table}: {$groups->count()} grup kembar, {$extra} baris berlebih"
                . ($dryRun ? ' (dry-run, tidak dihapus)' : ''));

            if ($dryRun) { $total += $extra; continue; }

            // Hapus semua kecuali id terkecil per grup. Self-join lewat SQL mentah:
            // efisien & satu perintah (hindari tarik ribuan id ke PHP).
            $on = collect($cols)->map(fn ($c) => "t1.`$c` = t2.`$c`")->implode(' AND ');
            $deleted = $conn->affectingStatement(
                "DELETE t1 FROM `$table` t1 JOIN `$table` t2 ON $on AND t1.id > t2.id"
            );
            $this->info("    → dihapus {$deleted} baris.");
            $total += $deleted;
        }

        $this->newLine();
        $this->info($dryRun
            ? "DRY-RUN: {$total} baris berlebih terdeteksi (jalankan tanpa --dry-run untuk menghapus)."
            : "Selesai. Total {$total} baris kembar dihapus.");

        if ($this->option('index') && !$dryRun) {
            $this->dedupeIndexes($conn);
        }

        return self::SUCCESS;
    }

    /**
     * Tambahkan UNIQUE index agar DB menjamin tidak ada kembar lagi. Best-effort:
     * kalau index sudah ada / tak didukung, cukup diberi tahu — tidak menggagalkan.
     */
    private function dedupeIndexes($conn): void
    {
        $this->newLine();
        $this->info('Menambahkan UNIQUE index (anti-kembar di level DB)…');
        $indexes = [
            'radcheck'     => ['uniq_radcheck_user_attr', ['username', 'attribute']],
            'radusergroup' => ['uniq_radusergroup_user_grp', ['username', 'groupname']],
        ];
        foreach ($indexes as $table => [$name, $cols]) {
            try {
                $colSql = collect($cols)->map(fn ($c) => "`$c`")->implode(',');
                $conn->statement("ALTER TABLE `$table` ADD UNIQUE INDEX `$name` ($colSql)");
                $this->info("  • {$table}: index {$name} ditambahkan.");
            } catch (\Throwable $e) {
                $this->line("  • {$table}: lewati ({$e->getMessage()})");
            }
        }
    }
}

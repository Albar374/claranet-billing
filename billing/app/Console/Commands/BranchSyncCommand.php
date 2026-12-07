<?php

namespace App\Console\Commands;

use App\Support\Features\Branch\BranchSync;
use Illuminate\Console\Command;

class BranchSyncCommand extends Command
{
    protected $signature = 'branch:sync
        {--dry-run : Hanya hitung, tidak menyimpan}
        {--force : Petakan ulang semua pelanggan (bukan hanya yang belum bercabang)}
        {--connection= : Hanya koneksi ini (mysql / mysql_b)}';

    protected $description = 'Multi Cabang: isi branch_id pelanggan & calon pelanggan dari pemetaan zona/regional (semua perusahaan)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $only = $this->option('connection');

        $conns = BranchSync::connections();
        if ($only) $conns = array_values(array_intersect($conns, [$only]));
        if (!$conns) {
            $this->warn('Tidak ada koneksi dengan tabel cabang (jalankan migrate dulu).');
            return self::SUCCESS;
        }

        foreach ($conns as $conn) {
            $r = BranchSync::run($conn, $dry, $force);
            foreach ($r['tables'] as $table => $s) {
                $this->info(sprintf('%s[%s] %s: diperiksa %d · diperbarui %d · tanpa pemetaan %d · sudah sesuai %d',
                    $dry ? '[DRY-RUN] ' : '', $conn, $table, $s['checked'], $s['updated'], $s['unmapped'], $s['unchanged']));
            }
        }
        return self::SUCCESS;
    }
}

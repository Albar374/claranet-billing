<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class MoveSensitiveFilesToPrivate extends Command
{
    protected $signature   = 'files:secure-sensitive {--dry-run : Tampilkan saja, tanpa pindah file}';
    protected $description = 'Pindahkan file sensitif (KTP, foto rumah pelanggan) dari storage/app/public/ ke storage/app/private/';

    private const FOLDERS = ['ktp', 'prospects/ktp', 'prospects/rumah'];

    public function handle(): int
    {
        $dry        = (bool) $this->option('dry-run');
        $publicBase = storage_path('app/public');
        $privateBase= storage_path('app/private');

        $totalMoved = 0;

        foreach (self::FOLDERS as $folder) {
            $srcDir = $publicBase  . DIRECTORY_SEPARATOR . $folder;
            $dstDir = $privateBase . DIRECTORY_SEPARATOR . $folder;

            if (!is_dir($srcDir)) {
                $this->line("[skip] {$folder} (tidak ada di public)");
                continue;
            }

            if (!is_dir($dstDir) && !$dry) {
                mkdir($dstDir, 0755, true);
            }

            $files = glob($srcDir . DIRECTORY_SEPARATOR . '*');
            $count = 0;

            foreach ($files as $file) {
                if (!is_file($file)) continue;
                $name = basename($file);
                $dst  = $dstDir . DIRECTORY_SEPARATOR . $name;

                if ($dry) {
                    $this->line("[dry-run] {$folder}/{$name} → private");
                    $count++;
                    continue;
                }

                if (file_exists($dst)) {
                    // Sudah ada di private, hapus saja yang di public
                    @unlink($file);
                } elseif (rename($file, $dst)) {
                    $count++;
                } else {
                    $this->error("Gagal memindahkan: {$file}");
                }
            }

            $this->info("[{$folder}] " . ($dry ? 'akan dipindah' : 'dipindah') . ": {$count} file");
            $totalMoved += $count;
        }

        $this->newLine();
        $this->info(($dry ? 'Total file yang akan dipindah: ' : 'Total file dipindah: ') . $totalMoved);

        if ($dry) {
            $this->warn('Ini DRY RUN — tidak ada file yang dipindah. Jalankan tanpa --dry-run untuk eksekusi.');
        }

        return self::SUCCESS;
    }
}

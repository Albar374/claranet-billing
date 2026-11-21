<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Pindahkan file KTP dari disk PRIVATE ke disk PUBLIC supaya bisa diakses
 * via /storage/... (lewat symlink) tanpa harus melewati SecureFileController.
 *
 *   php artisan customers:migrate-ktp-public --dry-run   # preview
 *   php artisan customers:migrate-ktp-public             # eksekusi
 */
class MigrateKtpPrivateToPublic extends Command
{
    protected $signature   = 'customers:migrate-ktp-public {--dry-run : Preview tanpa memindahkan file}';
    protected $description = 'Pindahkan file KTP dari private disk ke public disk (agar /storage/ktp/... berfungsi)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $stats = ['total' => 0, 'already_public' => 0, 'moved' => 0, 'missing' => 0, 'failed' => 0];

        foreach (['mysql', 'mysql_b'] as $conn) {
            try {
                $rows = Customer::on($conn)->whereNotNull('ktp_photo')->get(['id', 'name', 'ktp_photo']);
            } catch (\Throwable $e) {
                $this->warn("[$conn] gagal akses: " . $e->getMessage());
                continue;
            }

            $this->line("");
            $this->info("[$conn] memeriksa {$rows->count()} pelanggan dengan KTP…");

            foreach ($rows as $c) {
                $stats['total']++;
                $path = $c->ktp_photo;

                if (Storage::disk('public')->exists($path)) {
                    $stats['already_public']++;
                    continue;
                }
                if (!Storage::disk('private')->exists($path)) {
                    $stats['missing']++;
                    $this->line("  · #{$c->id} {$c->name} → file hilang di kedua disk: $path");
                    continue;
                }

                if ($dry) {
                    $stats['moved']++;
                    $this->line("  [DRY] akan pindah: #{$c->id} {$c->name} ← $path");
                    continue;
                }

                try {
                    $stream = Storage::disk('private')->readStream($path);
                    Storage::disk('public')->writeStream($path, $stream);
                    if (is_resource($stream)) fclose($stream);
                    Storage::disk('private')->delete($path);
                    $stats['moved']++;
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $this->error("  ✗ #{$c->id}: " . $e->getMessage());
                }
            }
        }

        $this->line("");
        $this->info("Ringkasan:");
        $this->line("  Total dicek       : " . $stats['total']);
        $this->line("  Sudah di public   : " . $stats['already_public']);
        $this->line("  " . ($dry ? "Akan dipindah     : " : "Berhasil dipindah : ") . $stats['moved']);
        $this->line("  File hilang       : " . $stats['missing']);
        if ($stats['failed'] > 0) {
            $this->error("  Gagal             : " . $stats['failed']);
        }
        if ($dry) {
            $this->warn("\nMode preview — tidak ada file yang dipindah. Jalankan tanpa --dry-run untuk eksekusi.");
        }

        return 0;
    }
}

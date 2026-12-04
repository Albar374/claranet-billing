<?php

namespace App\Console\Commands;

use App\Support\Features\Backup\BackupAuto;
use App\Support\Features\Backup\BackupCrypto;
use Illuminate\Console\Command;

/**
 * BACKUP OTOMATIS: dekripsi file backup .enc → .sql.gz memakai passphrase tersimpan (backup_encrypt_passphrase)
 * atau --ask (passphrase lama, diketik tersembunyi). Passphrase tidak pernah dicetak.
 */
class BackupDecrypt extends Command
{
    protected $signature = 'backup:decrypt {input : File .sql.gz.enc} {output : File keluaran .sql.gz} {--ask : Ketik passphrase (mis. passphrase lama) alih-alih dari pengaturan}';
    protected $description = 'Backup Otomatis: dekripsi file backup terenkripsi';

    public function handle(): int
    {
        $in = (string) $this->argument('input');
        $out = (string) $this->argument('output');
        if (!is_file($in)) { $this->error('File input tidak ditemukan.'); return self::FAILURE; }
        if (file_exists($out)) { $this->error('File output sudah ada — tidak ditimpa.'); return self::FAILURE; }
        if (!BackupCrypto::isEncrypted($in)) { $this->error('File input bukan backup terenkripsi.'); return self::FAILURE; }
        $pass = $this->option('ask') ? (string) $this->secret('Passphrase') : BackupAuto::secret('backup_encrypt_passphrase');
        if ($pass === '') { $this->error('Passphrase tidak tersedia (isi di pengaturan atau pakai --ask).'); return self::FAILURE; }
        try {
            BackupCrypto::decryptFile($in, $out, $pass);
        } catch (\Throwable $e) {
            @unlink($out);
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info('Didekripsi ke ' . $out);
        return self::SUCCESS;
    }
}

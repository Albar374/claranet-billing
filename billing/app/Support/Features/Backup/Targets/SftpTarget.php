<?php

namespace App\Support\Features\Backup\Targets;

use App\Models\Setting;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;

/**
 * Offsite ke server lain via SFTP (phpseclib/phpseclib ^3 sudah ada di composer.json).
 *
 * Setting: backup_sftp_enabled, backup_sftp_host, backup_sftp_port (22), backup_sftp_username,
 *          backup_sftp_password (RAHASIA; juga dipakai sebagai passphrase kunci privat bila ada),
 *          backup_sftp_private_key (RAHASIA, format OpenSSH/PEM/PuTTY), backup_sftp_path (folder tujuan),
 *          backup_sftp_fingerprint (opsional "SHA256:…" — bila diisi, host key server WAJIB cocok).
 */
class SftpTarget implements OffsiteTarget
{
    public function key(): string { return 'sftp'; }

    public function label(): string { return 'SFTP'; }

    public function enabled(): bool
    {
        return (string) Setting::get('backup_sftp_enabled', '0') === '1';
    }

    public function configured(): bool
    {
        return $this->cfg('host') !== '' && $this->cfg('username') !== ''
            && ($this->secret('backup_sftp_password') !== '' || $this->secret('backup_sftp_private_key') !== '');
    }

    public function upload(string $localPath, string $remoteName, string $sha256): array
    {
        if (!$this->configured()) return ['ok' => false, 'remote' => null, 'message' => 'Konfigurasi SFTP belum lengkap.'];
        try {
            $sftp = $this->connect();
            $remote = $this->remotePath($remoteName);
            $dir = dirname($remote);
            if ($dir !== '' && $dir !== '.' && !$sftp->is_dir($dir)) $sftp->mkdir($dir, -1, true);
            if (!$sftp->put($remote, $localPath, SFTP::SOURCE_LOCAL_FILE)) {
                return ['ok' => false, 'remote' => null, 'message' => 'Unggah SFTP gagal (izin tulis folder tujuan?).'];
            }
            $size = $sftp->filesize($remote);
            if ($size !== false && (int) $size !== (int) filesize($localPath)) {
                return ['ok' => false, 'remote' => $remote, 'message' => 'Ukuran file di server SFTP tidak sama dengan file lokal.'];
            }
            $sftp->disconnect();
            return ['ok' => true, 'remote' => $remote, 'message' => 'Terunggah ke sftp://' . $this->cfg('host') . $remote];
        } catch (\Throwable $e) {
            return ['ok' => false, 'remote' => null, 'message' => 'SFTP gagal: ' . $this->clean($e->getMessage())];
        }
    }

    public function delete(string $remote): void
    {
        $sftp = $this->connect();
        if ($sftp->file_exists($remote) && !$sftp->delete($remote)) {
            throw new \RuntimeException('Hapus file SFTP gagal.');
        }
        $sftp->disconnect();
    }

    public function test(): array
    {
        if (!$this->configured()) return ['ok' => false, 'message' => 'Isi host, username dan password / kunci privat terlebih dahulu.'];
        try {
            $sftp = $this->connect($fingerprint);
            $remote = $this->remotePath('.rgl-backup-test-' . bin2hex(random_bytes(4)) . '.txt');
            $dir = dirname($remote);
            if ($dir !== '' && $dir !== '.' && !$sftp->is_dir($dir)) $sftp->mkdir($dir, -1, true);
            if (!$sftp->put($remote, 'tes koneksi backup')) {
                return ['ok' => false, 'message' => "Login OK, tetapi tidak bisa menulis ke {$dir}. Host key: {$fingerprint}"];
            }
            $sftp->delete($remote);
            $sftp->disconnect();
            return ['ok' => true, 'message' => "Koneksi SFTP OK (tulis & hapus file uji di {$dir} berhasil). Host key: {$fingerprint}"];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Koneksi SFTP gagal: ' . $this->clean($e->getMessage())];
        }
    }

    protected function connect(?string &$fingerprint = null): SFTP
    {
        $sftp = new SFTP($this->cfg('host'), max(1, (int) ($this->cfg('port') ?: 22)), 20);
        $hostKey = $sftp->getServerPublicHostKey();
        if ($hostKey === false) throw new \RuntimeException('Server SFTP tidak dapat dihubungi.');
        $parts = explode(' ', (string) $hostKey);
        $fingerprint = 'SHA256:' . rtrim(base64_encode(hash('sha256', (string) base64_decode($parts[1] ?? ''), true)), '=');
        $expected = trim($this->cfg('fingerprint'));
        if ($expected !== '' && !hash_equals($expected, $fingerprint)) {
            throw new \RuntimeException("Host key server tidak cocok dengan fingerprint tersimpan (diterima {$fingerprint}).");
        }

        $pass = $this->secret('backup_sftp_password');
        $pk = $this->secret('backup_sftp_private_key');
        $ok = $pk !== ''
            ? $sftp->login($this->cfg('username'), PublicKeyLoader::load($pk, $pass !== '' ? $pass : false))
            : $sftp->login($this->cfg('username'), $pass);
        if (!$ok) throw new \RuntimeException('Login SFTP ditolak (periksa username / password / kunci privat).');
        return $sftp;
    }

    private function remotePath(string $name): string
    {
        $base = rtrim($this->cfg('path') !== '' ? $this->cfg('path') : 'backups', '/');
        return $base . '/' . ltrim($name, '/');
    }

    private function cfg(string $k): string
    {
        return trim((string) Setting::get('backup_sftp_' . $k, ''));
    }

    private function secret(string $k): string
    {
        return (string) Setting::getSecret($k, '');
    }

    private function clean(string $msg): string
    {
        foreach ([$this->secret('backup_sftp_password')] as $s) {
            if ($s !== '') $msg = str_replace($s, '***', $msg);
        }
        return mb_substr($msg, 0, 300);
    }
}

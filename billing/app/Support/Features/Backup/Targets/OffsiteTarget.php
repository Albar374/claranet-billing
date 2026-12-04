<?php

namespace App\Support\Features\Backup\Targets;

/**
 * Tujuan salinan offsite file backup. Implementasi tidak boleh menulis kredensial ke pesan/log.
 * Di-resolve lewat container (app(S3Target::class)) agar tes bisa menukar dengan tiruan ($this->instance()).
 */
interface OffsiteTarget
{
    /** Kode singkat: s3 | sftp */
    public function key(): string;

    public function label(): string;

    /** Diaktifkan di pengaturan. */
    public function enabled(): bool;

    /** Konfigurasi wajib terisi. */
    public function configured(): bool;

    /**
     * Unggah file lokal ke tujuan dengan nama relatif (mis. "mysql/mysql_db_20261205_020000.sql.gz").
     * @return array{ok:bool, remote:?string, message:string}
     */
    public function upload(string $localPath, string $remoteName, string $sha256): array;

    /** Hapus salinan remote (id dari upload()['remote']). Melempar bila gagal. */
    public function delete(string $remote): void;

    /** @return array{ok:bool, message:string} */
    public function test(): array;
}

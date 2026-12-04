<?php

namespace App\Support\Features\Backup;

use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\Backup\Targets\OffsiteTarget;
use App\Support\Features\Backup\Targets\S3Target;
use App\Support\Features\Backup\Targets\SftpTarget;
use App\Support\Features\OwnerReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * BACKUP OTOMATIS & OFFSITE — backup terjadwal database SEMUA perusahaan (koneksi mysql & mysql_b, kecuali
 * menunjuk database yang sama), gzip, opsional enkripsi passphrase, salinan offsite (S3-compatible / SFTP),
 * retensi harian/mingguan/bulanan, riwayat + uji restore.
 *
 * File: disk "private" (storage/app/private — volume storage_private yang dipakai bersama app & scheduler,
 * tidak disajikan web server) di backups/{koneksi}/… . Unduh HANYA lewat route backup-auto.download.
 * Riwayat: tabel backup_runs di koneksi mysql (A, kanonik — sama seperti settings).
 *
 * Saklar & pengaturan (Setting grup "backup_auto"): lihat DEFAULTS. Rahasia (Setting::SECRET_KEYS,
 * disimpan terenkripsi APP_KEY, tidak pernah ditampilkan/di-log): backup_encrypt_passphrase, backup_s3_secret,
 * backup_sftp_password, backup_sftp_private_key.
 */
final class BackupAuto
{
    public const CONN = 'mysql';
    public const TABLE = 'backup_runs';
    public const DISK = 'private';
    public const DIR = 'backups';
    public const PERMISSION = 'backup-auto.index';
    public const STAFF_NOTIF_TYPE = 'backup_auto';
    public const GROUP = 'backup_auto';
    public const LOCK = 'backup-auto:run';
    public const TZ = 'Asia/Jakarta';
    /** Jadwal yang terlewat (server mati) masih dikejar bila belum lewat sekian jam. */
    public const CATCHUP_HOURS = 6;

    public const DEFAULTS = [
        'backup_auto_enabled'     => '0',
        'backup_auto_frequency'   => 'daily',   // daily | twice_daily | weekly
        'backup_auto_time'        => '02:00',
        'backup_auto_weekday'     => '0',       // 0 = Minggu … 6 = Sabtu (frekuensi mingguan)
        'backup_keep_daily'       => '7',
        'backup_keep_weekly'      => '4',
        'backup_keep_monthly'     => '6',
        'backup_encrypt_enabled'  => '0',
        'backup_s3_enabled'       => '0',
        'backup_s3_endpoint'      => '',
        'backup_s3_region'        => 'us-east-1',
        'backup_s3_bucket'        => '',
        'backup_s3_key'           => '',
        'backup_s3_prefix'        => 'rgl-billing',
        'backup_s3_path_style'    => '1',
        'backup_sftp_enabled'     => '0',
        'backup_sftp_host'        => '',
        'backup_sftp_port'        => '22',
        'backup_sftp_username'    => '',
        'backup_sftp_path'        => 'backups',
        'backup_sftp_fingerprint' => '',
        'backup_offsite_prune'    => '1',
        'backup_offsite_timeout'  => '900',
        'backup_wa_numbers'       => '',
        'backup_notify_success'   => '0',
    ];

    public const SECRETS = [
        'backup_encrypt_passphrase' => 'Backup: passphrase enkripsi',
        'backup_s3_secret'          => 'Backup: S3 secret key',
        'backup_sftp_password'      => 'Backup: SFTP password / passphrase kunci',
        'backup_sftp_private_key'   => 'Backup: SFTP kunci privat',
    ];

    public const FREQUENCIES = [
        'daily'       => 'Harian',
        'twice_daily' => '2× sehari (tiap 12 jam)',
        'weekly'      => 'Mingguan',
    ];

    public const WEEKDAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public const STATUSES = [
        'running' => ['label' => 'Berjalan', 'class' => 'bg-blue-100 text-blue-700'],
        'success' => ['label' => 'Berhasil', 'class' => 'bg-green-100 text-green-700'],
        'failed'  => ['label' => 'Gagal',    'class' => 'bg-red-100 text-red-700'],
    ];

    /** Batasi dump ke tabel tertentu (HANYA untuk tes). */
    public static ?array $onlyTables = null;

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return self::raw('backup_auto_enabled') === '1';
    }

    public static function ready(): bool
    {
        try {
            return Schema::connection(self::CONN)->hasTable(self::TABLE);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function raw(string $k): string
    {
        try {
            return (string) Setting::get($k, self::DEFAULTS[$k] ?? '');
        } catch (\Throwable) {
            return (string) (self::DEFAULTS[$k] ?? '');
        }
    }

    public static function settings(): array
    {
        $time = self::raw('backup_auto_time');
        $freq = self::raw('backup_auto_frequency');
        $s = [];
        foreach (self::DEFAULTS as $k => $_) $s[$k] = self::raw($k);
        $s['backup_auto_time'] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : self::DEFAULTS['backup_auto_time'];
        $s['backup_auto_frequency'] = array_key_exists($freq, self::FREQUENCIES) ? $freq : 'daily';
        $s['backup_auto_weekday'] = (string) max(0, min(6, (int) $s['backup_auto_weekday']));
        foreach (['backup_keep_daily' => 7, 'backup_keep_weekly' => 4, 'backup_keep_monthly' => 6] as $k => $d) {
            $s[$k] = max(0, min(366, (int) $s[$k]));
        }
        // Rahasia: hanya status "tersimpan", nilai TIDAK pernah dikirim ke view.
        foreach (self::SECRETS as $k => $_) $s[$k . '_set'] = self::secret($k) !== '';
        return $s;
    }

    public static function secret(string $k): string
    {
        try {
            return (string) Setting::getSecret($k, '');
        } catch (\Throwable) {
            return '';
        }
    }

    public static function saveSettings(array $data): void
    {
        $g = self::GROUP;
        foreach (['backup_auto_enabled', 'backup_encrypt_enabled', 'backup_s3_enabled', 'backup_s3_path_style',
                  'backup_sftp_enabled', 'backup_offsite_prune', 'backup_notify_success'] as $k) {
            Setting::set($k, !empty($data[$k]) ? '1' : '0', 'Backup: ' . $k, 'boolean', $g);
        }
        if (isset($data['backup_auto_frequency']) && array_key_exists($data['backup_auto_frequency'], self::FREQUENCIES)) {
            Setting::set('backup_auto_frequency', $data['backup_auto_frequency'], 'Backup: frekuensi', 'text', $g);
        }
        if (isset($data['backup_auto_time']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $data['backup_auto_time'])) {
            Setting::set('backup_auto_time', (string) $data['backup_auto_time'], 'Backup: jam', 'text', $g);
        }
        if (isset($data['backup_auto_weekday'])) {
            Setting::set('backup_auto_weekday', (string) max(0, min(6, (int) $data['backup_auto_weekday'])), 'Backup: hari (mingguan)', 'number', $g);
        }
        foreach (['backup_keep_daily', 'backup_keep_weekly', 'backup_keep_monthly'] as $k) {
            if (array_key_exists($k, $data)) Setting::set($k, (string) max(0, min(366, (int) $data[$k])), 'Backup: ' . $k, 'number', $g);
        }
        foreach (['backup_s3_endpoint', 'backup_s3_region', 'backup_s3_bucket', 'backup_s3_key', 'backup_s3_prefix',
                  'backup_sftp_host', 'backup_sftp_username', 'backup_sftp_path', 'backup_sftp_fingerprint', 'backup_wa_numbers'] as $k) {
            if (array_key_exists($k, $data)) Setting::set($k, trim((string) $data[$k]), 'Backup: ' . $k, 'text', $g);
        }
        if (array_key_exists('backup_sftp_port', $data)) {
            Setting::set('backup_sftp_port', (string) max(1, min(65535, (int) ($data['backup_sftp_port'] ?: 22))), 'Backup: SFTP port', 'number', $g);
        }
        // Rahasia: kosong = tidak diubah; centang "hapus" = kosongkan.
        foreach (self::SECRETS as $k => $label) {
            if (!empty($data[$k . '_clear'])) {
                Setting::setSecret($k, '', $label, $g);
            } elseif (isset($data[$k]) && trim((string) $data[$k]) !== '') {
                Setting::setSecret($k, (string) $data[$k], $label, $g);
            }
        }
    }

    // ── Jadwal ──────────────────────────────────────────────────────────────

    /** Slot jadwal terakhir yang <= $now (zona Asia/Jakarta). */
    public static function lastSlot(?Carbon $now = null): Carbon
    {
        $s = self::settings();
        $now = ($now ?? now())->copy()->timezone(self::TZ);
        [$h, $m] = array_map('intval', explode(':', $s['backup_auto_time']));
        $slot = $now->copy()->setTime($h, $m);
        switch ($s['backup_auto_frequency']) {
            case 'twice_daily':
                while ($slot->gt($now)) $slot->subHours(12);
                while ($slot->copy()->addHours(12)->lte($now)) $slot->addHours(12);
                break;
            case 'weekly':
                $slot = $now->copy()->startOfDay()->setTime($h, $m);
                while ((int) $slot->dayOfWeek !== (int) $s['backup_auto_weekday'] || $slot->gt($now)) $slot->subDay();
                break;
            default:
                if ($slot->gt($now)) $slot->subDay();
        }
        return $slot;
    }

    public static function nextSlot(?Carbon $now = null): Carbon
    {
        $s = self::settings();
        $last = self::lastSlot($now);
        return match ($s['backup_auto_frequency']) {
            'twice_daily' => $last->copy()->addHours(12),
            'weekly'      => $last->copy()->addWeek(),
            default       => $last->copy()->addDay(),
        };
    }

    /** Jadwal jatuh tempo: belum ada percobaan terjadwal sejak slot terakhir & slot belum lewat CATCHUP_HOURS. */
    public static function isDue(?Carbon $now = null): bool
    {
        if (!self::ready()) return false;
        $now = ($now ?? now())->copy();
        $slot = self::lastSlot($now);
        if ($now->copy()->timezone(self::TZ)->diffInMinutes($slot, true) > self::CATCHUP_HOURS * 60) return false;
        return !DB::connection(self::CONN)->table(self::TABLE)
            ->where('source', 'schedule')
            ->where('started_at', '>=', $slot->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->exists();
    }

    // ── Koneksi ─────────────────────────────────────────────────────────────

    /** Koneksi yang dibackup (database yang sama hanya sekali). @return array<string,string> conn => label */
    public static function connections(): array
    {
        $out = [];
        $seen = [];
        try {
            $conns = app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            $conns = [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        }
        foreach ($conns as $conn) {
            $c = config("database.connections.{$conn}");
            if (!is_array($c)) continue;
            $sig = ($c['host'] ?? '') . '|' . ($c['port'] ?? '') . '|' . ($c['unix_socket'] ?? '') . '|' . ($c['database'] ?? '');
            if (isset($seen[$sig])) continue;
            $seen[$sig] = true;
            $out[$conn] = self::connLabel($conn);
        }
        return $out;
    }

    public static function connLabel(string $conn): string
    {
        $cid = $conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        try {
            return (string) (CompanyContext::nameFor($cid) ?? $conn);
        } catch (\Throwable) {
            return $conn;
        }
    }

    /** Koneksi yang boleh dilihat/diunduh user (aturan sama dengan BackupController). @return array<int,string> */
    public static function allowedConnections(?User $user): array
    {
        $all = array_keys(self::connections());
        if (!$user) return [];
        $isDev = false;
        try { $isDev = $user->hasRole(User::developerRoleNames()); } catch (\Throwable) {}
        if ($isDev || $user->company_id === null) return $all;
        $conn = CompanyContext::connectionFor((int) $user->company_id);
        return array_values(array_filter($all, fn ($c) => $c === $conn));
    }

    // ── Menjalankan backup ──────────────────────────────────────────────────

    /** @return array<int,OffsiteTarget> */
    public static function targets(): array
    {
        return [app(S3Target::class), app(SftpTarget::class)];
    }

    public static function isRunning(): bool
    {
        if (!self::ready()) return false;
        return DB::connection(self::CONN)->table(self::TABLE)->where('status', 'running')
            ->where('started_at', '>=', now()->subHours(6))->exists();
    }

    /**
     * Backup semua koneksi + offsite + retensi + notifikasi. Dikunci (Cache lock) agar jadwal & manual tidak tumpang tindih.
     * @return array{locked:bool, runs:array<int,object>}
     */
    public static function runAll(string $trigger = 'schedule', ?int $userId = null, ?callable $log = null): array
    {
        if (!self::ready()) throw new \RuntimeException('Tabel backup_runs belum ada. Jalankan migrasi.');
        $lock = Cache::lock(self::LOCK, 6 * 3600);
        if (!$lock->get()) return ['locked' => true, 'runs' => []];
        try {
            @set_time_limit(0);
            $runs = [];
            foreach (array_keys(self::connections()) as $conn) {
                if ($log) $log("Backup {$conn} …");
                $runs[] = self::runOne($conn, $trigger, $userId, $log);
            }
            try {
                $pruned = self::prune($log);
                if ($log && $pruned) $log("Retensi: {$pruned} backup lama dihapus.");
            } catch (\Throwable $e) {
                Log::warning('[BackupAuto] retensi gagal: ' . self::scrub($e->getMessage()));
            }
            self::notify($runs);
            return ['locked' => false, 'runs' => $runs];
        } finally {
            $lock->release();
        }
    }

    public static function runOne(string $conn, string $trigger = 'schedule', ?int $userId = null, ?callable $log = null): object
    {
        $db = DB::connection(self::CONN);
        $dbName = (string) config("database.connections.{$conn}.database");
        $started = microtime(true);
        $id = $db->table(self::TABLE)->insertGetId([
            'connection' => $conn, 'database_name' => mb_substr($dbName, 0, 100), 'source' => $trigger, 'status' => 'running',
            'offsite_status' => 'none', 'created_by' => $userId, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $disk = Storage::disk(self::DISK);
        $dir = self::DIR . '/' . preg_replace('/[^A-Za-z0-9_]/', '', $conn);
        $encrypt = self::raw('backup_encrypt_enabled') === '1';
        $safeDb = preg_replace('/[^A-Za-z0-9_-]+/', '', $dbName) ?: 'db';
        $name = "{$conn}_{$safeDb}_" . now()->timezone(self::TZ)->format('Ymd_His') . "_{$id}.sql.gz" . ($encrypt ? '.enc' : '');
        $rel = $dir . '/' . $name;
        $tmp = null; $tmpEnc = null;

        try {
            $disk->makeDirectory($dir);
            $abs = $disk->path($rel);
            $tmp = $abs . '.part';
            $stats = SqlDumper::dump($conn, $tmp, self::$onlyTables, $log);

            if ($encrypt) {
                $pass = self::secret('backup_encrypt_passphrase');
                if ($pass === '') throw new \RuntimeException('Enkripsi aktif tetapi passphrase belum diisi.');
                $tmpEnc = $abs . '.encpart';
                BackupCrypto::encryptFile($tmp, $tmpEnc, $pass);
                @unlink($tmp);
                $tmp = null;
                if (!@rename($tmpEnc, $abs)) throw new \RuntimeException('Gagal memindahkan file terenkripsi.');
                $tmpEnc = null;
            } else {
                if (!@rename($tmp, $abs)) throw new \RuntimeException('Gagal memindahkan file backup.');
                $tmp = null;
            }
            @chmod($abs, 0640);

            $sha = (string) hash_file('sha256', $abs);
            $size = (int) filesize($abs);
            $db->table(self::TABLE)->where('id', $id)->update([
                'status' => 'success', 'file_path' => $rel, 'file_name' => $name, 'size_bytes' => $size,
                'tables_count' => $stats['tables'], 'rows_count' => $stats['rows'],
                'table_counts' => json_encode($stats['table_counts']), 'checksum_sha256' => $sha, 'encrypted' => $encrypt,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000), 'finished_at' => now(), 'updated_at' => now(),
            ]);
            if ($log) $log("  OK: {$name} (" . self::humanSize($size) . ')');

            self::offsite($id, $abs, $conn . '/' . $name, $sha, $log);
        } catch (\Throwable $e) {
            foreach ([$tmp, $tmpEnc] as $f) if ($f && is_file($f)) @unlink($f);
            try { if ($disk->exists($rel)) $disk->delete($rel); } catch (\Throwable) {}
            $msg = self::scrub($e->getMessage());
            $db->table(self::TABLE)->where('id', $id)->update([
                'status' => 'failed', 'error' => mb_substr($msg, 0, 2000),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000), 'finished_at' => now(), 'updated_at' => now(),
            ]);
            Log::warning("[BackupAuto] backup {$conn} gagal: {$msg}");
            if ($log) $log("  GAGAL: {$msg}");
        }
        return $db->table(self::TABLE)->where('id', $id)->first();
    }

    /** Unggah ke semua target offsite yang aktif; simpan hasil per target di kolom offsite (JSON). */
    public static function offsite(int $id, string $abs, string $remoteName, string $sha, ?callable $log = null): string
    {
        $results = [];
        foreach (self::targets() as $t) {
            if (!$t->enabled()) continue;
            $t0 = microtime(true);
            try {
                $r = $t->upload($abs, $remoteName, $sha);
            } catch (\Throwable $e) {
                $r = ['ok' => false, 'remote' => null, 'message' => $e->getMessage()];
            }
            $results[$t->key()] = [
                'ok' => (bool) $r['ok'], 'remote' => $r['remote'] ?? null, 'message' => self::scrub((string) $r['message']),
                'seconds' => round(microtime(true) - $t0, 1), 'at' => now()->toIso8601String(),
            ];
            if ($log) $log('  offsite ' . $t->key() . ': ' . ($r['ok'] ? 'OK' : 'GAGAL — ' . self::scrub((string) $r['message'])));
        }
        $status = !$results ? 'none'
            : (count(array_filter($results, fn ($r) => $r['ok'])) === count($results) ? 'ok'
            : (array_filter($results, fn ($r) => $r['ok']) ? 'partial' : 'failed'));
        DB::connection(self::CONN)->table(self::TABLE)->where('id', $id)->update([
            'offsite' => $results ? json_encode($results) : null, 'offsite_status' => $status, 'updated_at' => now(),
        ]);
        return $status;
    }

    // ── Retensi ─────────────────────────────────────────────────────────────

    /**
     * Pertahankan N harian + N mingguan + N bulanan (backup terbaru di tiap hari/minggu/bulan) per koneksi;
     * backup terbaru selalu disimpan. Sisanya: file lokal + salinan offsite (bila backup_offsite_prune) dihapus,
     * baris riwayat tetap (pruned_at). Riwayat gagal > 90 hari & riwayat terhapus > 400 hari dibuang.
     */
    public static function prune(?callable $log = null): int
    {
        if (!self::ready()) return 0;
        $s = self::settings();
        $db = DB::connection(self::CONN);
        $deleted = 0;
        $conns = $db->table(self::TABLE)->whereNotNull('file_path')->whereNull('pruned_at')->where('status', 'success')
            ->distinct()->pluck('connection')->all();
        foreach ($conns as $conn) {
            $rows = $db->table(self::TABLE)->where('connection', $conn)->where('status', 'success')
                ->whereNotNull('file_path')->whereNull('pruned_at')->orderByDesc('started_at')->orderByDesc('id')->get();
            $keep = [];
            $tags = [];
            foreach ([['backup_keep_daily', 'Y-m-d', 'harian'], ['backup_keep_weekly', 'o-W', 'mingguan'], ['backup_keep_monthly', 'Y-m', 'bulanan']] as [$k, $fmt, $label]) {
                $limit = (int) $s[$k];
                $periods = [];
                foreach ($rows as $r) {
                    if (count($periods) >= $limit) break;
                    $p = Carbon::parse($r->started_at)->timezone(self::TZ)->format($fmt);
                    if (isset($periods[$p])) continue;
                    $periods[$p] = true;
                    $keep[$r->id] = true;
                    $tags[$r->id][] = $label;
                }
            }
            if ($rows->isNotEmpty()) {
                $keep[$rows->first()->id] = true;
                $tags[$rows->first()->id][] = 'terbaru';
            }
            foreach ($rows as $r) {
                if (isset($keep[$r->id])) {
                    $tag = implode(', ', array_unique($tags[$r->id] ?? []));
                    if ($tag !== (string) $r->retention_tag) $db->table(self::TABLE)->where('id', $r->id)->update(['retention_tag' => mb_substr($tag, 0, 60)]);
                    continue;
                }
                self::removeFiles($r, self::raw('backup_offsite_prune') === '1');
                $db->table(self::TABLE)->where('id', $r->id)->update([
                    'pruned_at' => now(), 'file_path' => null, 'retention_tag' => null,
                    'note' => 'Dihapus otomatis oleh retensi', 'updated_at' => now(),
                ]);
                $deleted++;
                if ($log) $log("  retensi: hapus {$r->file_name}");
            }
        }
        $db->table(self::TABLE)->where('status', 'failed')->where('started_at', '<', now()->subDays(90))->delete();
        $db->table(self::TABLE)->whereNotNull('pruned_at')->where('pruned_at', '<', now()->subDays(400))->delete();
        $db->table(self::TABLE)->where('status', 'running')->where('started_at', '<', now()->subHours(12))
            ->update(['status' => 'failed', 'error' => 'Proses terhenti (tidak selesai dalam 12 jam).', 'finished_at' => now(), 'updated_at' => now()]);
        self::cleanupPartials();
        return $deleted;
    }

    /** Hapus file lokal (+ offsite) sebuah backup. Kesalahan offsite dicatat, tidak melempar. */
    public static function removeFiles(object $run, bool $offsite = true): array
    {
        $errors = [];
        if ($run->file_path && str_starts_with((string) $run->file_path, self::DIR . '/')) {
            try { Storage::disk(self::DISK)->delete($run->file_path); } catch (\Throwable $e) { $errors[] = 'lokal: ' . self::scrub($e->getMessage()); }
        }
        if ($offsite && $run->offsite) {
            $byKey = [];
            foreach (self::targets() as $t) $byKey[$t->key()] = $t;
            foreach ((array) json_decode((string) $run->offsite, true) as $key => $info) {
                if (empty($info['ok']) || empty($info['remote']) || !isset($byKey[$key])) continue;
                if (!$byKey[$key]->configured()) continue;
                try {
                    $byKey[$key]->delete((string) $info['remote']);
                } catch (\Throwable $e) {
                    $errors[] = $key . ': ' . self::scrub($e->getMessage());
                }
            }
        }
        if ($errors) Log::info('[BackupAuto] hapus backup #' . $run->id . ' sebagian gagal: ' . implode('; ', $errors));
        return $errors;
    }

    private static function cleanupPartials(): void
    {
        try {
            $disk = Storage::disk(self::DISK);
            foreach ($disk->allFiles(self::DIR) as $f) {
                if ((str_ends_with($f, '.part') || str_ends_with($f, '.encpart') || str_ends_with($f, '.restoretest.gz'))
                    && $disk->lastModified($f) < now()->subDay()->getTimestamp()) {
                    $disk->delete($f);
                }
            }
        } catch (\Throwable) {}
    }

    // ── Uji restore ─────────────────────────────────────────────────────────

    public static function restoreTest(int $id, bool $forceParse = false): array
    {
        $db = DB::connection(self::CONN);
        $run = $db->table(self::TABLE)->where('id', $id)->first();
        if (!$run || $run->status !== 'success' || !$run->file_path) {
            return ['ok' => false, 'mode' => 'error', 'message' => 'File backup tidak tersedia.'];
        }
        $abs = Storage::disk(self::DISK)->path($run->file_path);
        if (!is_file($abs)) {
            $r = ['ok' => false, 'mode' => 'error', 'message' => 'File backup tidak ditemukan di disk.'];
        } elseif (hash_file('sha256', $abs) !== $run->checksum_sha256) {
            $r = ['ok' => false, 'mode' => 'error', 'message' => 'Checksum SHA-256 tidak cocok — file berubah/rusak.'];
        } else {
            $expected = array_map('intval', (array) json_decode((string) $run->table_counts, true));
            $r = app(RestoreTester::class)->test((string) $run->connection, $abs, $expected,
                $run->encrypted ? self::secret('backup_encrypt_passphrase') : null, $forceParse);
        }
        $db->table(self::TABLE)->where('id', $id)->update([
            'restore_status' => $r['ok'] ? 'ok' : 'failed', 'restore_mode' => mb_substr((string) $r['mode'], 0, 12),
            'restore_message' => mb_substr(self::scrub((string) $r['message']), 0, 2000), 'restore_tested_at' => now(), 'updated_at' => now(),
        ]);
        return $r;
    }

    // ── Notifikasi ──────────────────────────────────────────────────────────

    /** Notifikasi staf + WA owner bila ada backup gagal / offsite gagal (atau sukses bila backup_notify_success). */
    public static function notify(array $runs): int
    {
        $bad = [];
        $good = [];
        foreach ($runs as $r) {
            if (!$r) continue;
            $label = self::connLabel((string) $r->connection);
            if ($r->status !== 'success') $bad[] = "- {$label}: backup GAGAL — " . mb_substr((string) $r->error, 0, 160);
            elseif (in_array($r->offsite_status, ['failed', 'partial'], true)) {
                $msgs = [];
                foreach ((array) json_decode((string) $r->offsite, true) as $k => $o) if (empty($o['ok'])) $msgs[] = strtoupper($k) . ': ' . mb_substr((string) ($o['message'] ?? ''), 0, 120);
                $bad[] = "- {$label}: backup OK, salinan offsite GAGAL — " . implode('; ', $msgs);
            } else {
                $good[] = "- {$label}: " . self::humanSize((int) $r->size_bytes) . ($r->offsite_status === 'ok' ? ' (+offsite)' : '');
            }
        }
        if (!$bad && !($good && self::raw('backup_notify_success') === '1')) return 0;

        $title = $bad ? 'Backup database bermasalah' : 'Backup database berhasil';
        $body = implode("\n", $bad ?: $good);
        $url = Route::has('backup-auto.index') ? route('backup-auto.index') : null;
        $sent = 0;
        foreach (self::staffIds() as $uid) {
            try {
                $n = new StaffNotification();
                $n->setConnection(self::CONN);
                $n->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => mb_substr($title, 0, 190),
                    'body' => mb_substr($body, 0, 500), 'url' => $url])->save();
                $sent++;
            } catch (\Throwable $e) {
                Log::info('[BackupAuto] notifikasi staf gagal: ' . $e->getMessage());
            }
        }
        if ($bad) $sent += self::sendWa("*{$title}*\n" . now()->timezone(self::TZ)->format('d/m/Y H:i') . "\n\n{$body}");
        return $sent;
    }

    public static function waNumbers(): array
    {
        $raw = self::raw('backup_wa_numbers');
        if (trim($raw) === '') {
            try { $raw = (string) setting('owner_report_wa_numbers', ''); } catch (\Throwable) { $raw = ''; }
        }
        return OwnerReport::parseNumbers($raw);
    }

    private static function sendWa(string $msg): int
    {
        $numbers = self::waNumbers();
        if (!$numbers || !OwnerReport::waReady()) return 0;
        $sent = 0;
        $wa = app(WhatsappService::class);
        foreach ($numbers as $n) {
            try {
                if ($wa->send($n, $msg)) $sent++;
            } catch (\Throwable $e) {
                Log::info('[BackupAuto] WA gagal: ' . $e->getMessage());
            }
        }
        return $sent;
    }

    public static function staffIds(): array
    {
        $ids = [];
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            try { $ids = array_merge($ids, User::permission(self::PERMISSION)->where('is_active', true)->pluck('id')->all()); } catch (\Throwable) {}
            try { $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all()); } catch (\Throwable) {}
        } finally {
            DB::setDefaultConnection($original);
        }
        return array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 300);
    }

    // ── Helper ──────────────────────────────────────────────────────────────

    /** Hapus nilai rahasia (passphrase, secret S3, password SFTP, password DB) dari teks pesan/log. */
    public static function scrub(string $msg): string
    {
        $secrets = [];
        foreach (array_keys(self::SECRETS) as $k) $secrets[] = self::secret($k);
        foreach (['mysql', 'mysql_b'] as $c) $secrets[] = (string) config("database.connections.{$c}.password");
        foreach ($secrets as $s) {
            if (strlen($s) >= 4) $msg = str_replace($s, '***', $msg);
        }
        return $msg;
    }

    public static function humanSize(?int $bytes): string
    {
        $b = (float) ($bytes ?? 0);
        foreach (['B', 'KB', 'MB', 'GB'] as $u) {
            if ($b < 1024 || $u === 'GB') return ($u === 'B' ? (int) $b : number_format($b, 1, ',', '.')) . ' ' . $u;
            $b /= 1024;
        }
        return (string) $bytes;
    }
}

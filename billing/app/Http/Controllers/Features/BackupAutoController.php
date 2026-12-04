<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Backup\BackupAuto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Halaman admin "Backup Otomatis" (/backup-otomatis): jadwal, retensi, enkripsi, target offsite (+ tes koneksi),
 * riwayat, unduh, hapus, uji restore.
 *   backup-auto.index     : lihat (aksi tulis dicek backup-auto.index.edit di sini / menu.access)
 *   backup-auto.download  : permission TERPISAH untuk mengunduh file (nama *.download → GuardNominalExport
 *                           memblokir user bersensor nominal; file backup memuat seluruh data keuangan)
 * User yang terikat satu perusahaan (company_id) hanya melihat & mengunduh backup perusahaannya.
 */
class BackupAutoController extends Controller
{
    private const MENU = 'backup-auto.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    private function canDownload(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        try {
            if ($u->hasRole(array_merge(['Administrator'], \App\Models\User::developerRoleNames()))) return !$u->hidesNominal();
            return $u->can('backup-auto.download') && !$u->hidesNominal();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Ambil baris riwayat yang boleh diakses user ini, atau 404. */
    private function findRun(int $id): object
    {
        $run = DB::connection(BackupAuto::CONN)->table(BackupAuto::TABLE)->where('id', $id)->first();
        abort_unless($run && in_array($run->connection, BackupAuto::allowedConnections(auth()->user()), true), 404);
        return $run;
    }

    public function index(Request $request)
    {
        $ready = BackupAuto::ready();
        $allowed = BackupAuto::allowedConnections(auth()->user());
        $conn = (string) $request->input('conn', '');
        $runs = null;
        $latest = [];
        if ($ready) {
            $runs = DB::connection(BackupAuto::CONN)->table(BackupAuto::TABLE)
                ->whereIn('connection', $allowed ?: ['-'])
                ->when($conn !== '' && in_array($conn, $allowed, true), fn ($q) => $q->where('connection', $conn))
                ->orderByDesc('id')->paginate(25)->withQueryString();
            foreach ($allowed as $c) {
                $latest[$c] = DB::connection(BackupAuto::CONN)->table(BackupAuto::TABLE)
                    ->where('connection', $c)->where('status', 'success')->orderByDesc('id')->first();
            }
        }
        $s = BackupAuto::settings();
        $targets = [];
        foreach (BackupAuto::targets() as $t) {
            $targets[$t->key()] = ['label' => $t->label(), 'enabled' => $t->enabled(), 'configured' => $t->configured()];
        }

        return view('features.backup-auto.index', [
            'ready'       => $ready,
            'enabled'     => BackupAuto::enabled(),
            'settings'    => $s,
            'canEdit'     => $this->canEdit(),
            'canDownload' => $this->canDownload(),
            'runs'        => $runs,
            'latest'      => $latest,
            'connections' => array_intersect_key(BackupAuto::connections(), array_flip($allowed)),
            'conn'        => $conn,
            'targets'     => $targets,
            'running'     => $ready && BackupAuto::isRunning(),
            'nextSlot'    => BackupAuto::enabled() ? BackupAuto::nextSlot() : null,
            'waNumbers'   => count(BackupAuto::waNumbers()),
        ]);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'backup_auto_enabled'       => 'nullable|boolean',
            'backup_auto_frequency'     => 'required|in:' . implode(',', array_keys(BackupAuto::FREQUENCIES)),
            'backup_auto_time'          => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'backup_auto_weekday'       => 'required|integer|min:0|max:6',
            'backup_keep_daily'         => 'required|integer|min:0|max:366',
            'backup_keep_weekly'        => 'required|integer|min:0|max:260',
            'backup_keep_monthly'       => 'required|integer|min:0|max:120',
            'backup_encrypt_enabled'    => 'nullable|boolean',
            'backup_encrypt_passphrase' => 'nullable|string|min:12|max:200|confirmed',
            'backup_encrypt_passphrase_clear' => 'nullable|boolean',
            'backup_s3_enabled'         => 'nullable|boolean',
            'backup_s3_endpoint'        => ['nullable', 'string', 'max:255', 'regex:/^(https?:\/\/)?[A-Za-z0-9.\-]+(:\d+)?\/?$/'],
            'backup_s3_region'          => 'nullable|string|max:50',
            'backup_s3_bucket'          => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-_]+$/'],
            'backup_s3_key'             => 'nullable|string|max:200',
            'backup_s3_secret'          => 'nullable|string|max:300',
            'backup_s3_secret_clear'    => 'nullable|boolean',
            'backup_s3_prefix'          => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z0-9._\-\/]*$/'],
            'backup_s3_path_style'      => 'nullable|boolean',
            'backup_sftp_enabled'       => 'nullable|boolean',
            'backup_sftp_host'          => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'backup_sftp_port'          => 'nullable|integer|min:1|max:65535',
            'backup_sftp_username'      => 'nullable|string|max:100',
            'backup_sftp_password'      => 'nullable|string|max:300',
            'backup_sftp_password_clear' => 'nullable|boolean',
            'backup_sftp_private_key'   => 'nullable|string|max:20000',
            'backup_sftp_private_key_clear' => 'nullable|boolean',
            'backup_sftp_path'          => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._\-\/~]*$/'],
            'backup_sftp_fingerprint'   => ['nullable', 'string', 'max:100', 'regex:/^SHA256:[A-Za-z0-9+\/]+$/'],
            'backup_offsite_prune'      => 'nullable|boolean',
            'backup_wa_numbers'         => 'nullable|string|max:500',
            'backup_notify_success'     => 'nullable|boolean',
        ], [
            'backup_encrypt_passphrase.min'       => 'Passphrase enkripsi minimal 12 karakter.',
            'backup_encrypt_passphrase.confirmed' => 'Konfirmasi passphrase tidak sama.',
        ]);

        $willEncrypt = !empty($data['backup_encrypt_enabled']);
        $hasPass = !empty($data['backup_encrypt_passphrase'])
            || (empty($data['backup_encrypt_passphrase_clear']) && BackupAuto::secret('backup_encrypt_passphrase') !== '');
        if ($willEncrypt && !$hasPass) {
            return back()->withInput($request->except(array_keys(BackupAuto::SECRETS)))
                ->with('error', 'Isi passphrase enkripsi untuk mengaktifkan enkripsi.');
        }
        BackupAuto::saveSettings($data);
        return redirect()->route('backup-auto.index')->with('success', 'Pengaturan Backup Otomatis disimpan.');
    }

    public function run()
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        if (!BackupAuto::enabled()) return back()->with('error', 'Backup Otomatis sedang nonaktif. Aktifkan lewat Pengaturan.');
        if (!BackupAuto::ready()) return back()->with('error', 'Tabel riwayat backup belum ada. Jalankan migrasi terlebih dahulu.');
        if (BackupAuto::isRunning()) return back()->with('error', 'Backup sedang berjalan. Tunggu hingga selesai.');
        $uid = auth()->id();
        // Dijalankan SETELAH respons terkirim (tidak terpotong timeout web server).
        app()->terminating(function () use ($uid) {
            @ignore_user_abort(true);
            try {
                BackupAuto::runAll('manual', $uid);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[BackupAuto] backup manual gagal: ' . BackupAuto::scrub($e->getMessage()));
            }
        });
        return back()->with('success', 'Backup dimulai di latar belakang. Muat ulang halaman ini beberapa saat lagi untuk melihat hasilnya.');
    }

    public function testTarget(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $key = (string) $request->input('target', '');
        foreach (BackupAuto::targets() as $t) {
            if ($t->key() !== $key) continue;
            @set_time_limit(120);
            $r = $t->test();
            return back()->with($r['ok'] ? 'success' : 'error', $t->label() . ': ' . BackupAuto::scrub($r['message']));
        }
        return back()->with('error', 'Target tidak dikenal.');
    }

    public function download(int $run)
    {
        $r = $this->findRun($run);
        abort_unless($this->canDownload(), 403, 'Anda tidak memiliki izin mengunduh backup.');
        if ($r->status !== 'success' || !$r->file_path || !str_starts_with((string) $r->file_path, BackupAuto::DIR . '/')
            || str_contains((string) $r->file_path, '..')) {
            return back()->with('error', 'File backup tidak tersedia.');
        }
        $disk = Storage::disk(BackupAuto::DISK);
        if (!$disk->exists($r->file_path)) return back()->with('error', 'File backup tidak ditemukan di server.');
        \Illuminate\Support\Facades\Log::info('[BackupAuto] unduh backup #' . $r->id . ' oleh user #' . auth()->id());
        return $disk->download($r->file_path, $r->file_name ?: basename($r->file_path), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function destroy(int $run)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $r = $this->findRun($run);
        if ($r->status === 'running') return back()->with('error', 'Backup masih berjalan.');
        $errors = $r->file_path ? BackupAuto::removeFiles($r, true) : [];
        DB::connection(BackupAuto::CONN)->table(BackupAuto::TABLE)->where('id', $r->id)->update([
            'file_path' => null, 'pruned_at' => now(), 'retention_tag' => null,
            'note' => mb_substr('Dihapus oleh ' . (auth()->user()?->name ?? 'admin'), 0, 255), 'updated_at' => now(),
        ]);
        return back()->with($errors ? 'error' : 'success', $errors
            ? 'File lokal dihapus, tetapi sebagian salinan offsite gagal dihapus: ' . implode('; ', $errors)
            : 'Backup dihapus (lokal' . ($r->offsite ? ' + offsite' : '') . ').');
    }

    public function restoreTest(int $run)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $r = $this->findRun($run);
        if ($r->status !== 'success' || !$r->file_path) return back()->with('error', 'File backup tidak tersedia.');
        if ($r->restore_status === 'running' && $r->restore_tested_at && now()->diffInMinutes($r->restore_tested_at, true) < 60) {
            return back()->with('error', 'Uji restore sedang berjalan.');
        }
        DB::connection(BackupAuto::CONN)->table(BackupAuto::TABLE)->where('id', $r->id)->update([
            'restore_status' => 'running', 'restore_message' => null, 'restore_tested_at' => now(), 'updated_at' => now(),
        ]);
        $id = (int) $r->id;
        app()->terminating(function () use ($id) {
            @ignore_user_abort(true);
            @set_time_limit(0);
            try {
                BackupAuto::restoreTest($id);
            } catch (\Throwable $e) {
                DB::connection(BackupAuto::CONN)->table(BackupAuto::TABLE)->where('id', $id)->update([
                    'restore_status' => 'failed', 'restore_message' => mb_substr(BackupAuto::scrub($e->getMessage()), 0, 500), 'updated_at' => now(),
                ]);
            }
        });
        return back()->with('success', 'Uji restore dimulai di latar belakang. Muat ulang halaman untuk melihat hasilnya.');
    }
}

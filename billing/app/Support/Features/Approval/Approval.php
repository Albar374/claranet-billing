<?php

namespace App\Support\Features\Approval;

use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * PERSETUJUAN BERJENJANG (maker–checker) — mesin persetujuan.
 *
 * Titik masuk aksi sensitif (diskon besar, batal/hapus invoice, batal pembayaran, turun harga paket, debit saldo
 * manual, …) memanggil:
 *     if (Approval::needsApproval($key, $nilai, auth()->user())) {
 *         $r = Approval::request($key, $subjek, $ringkasan, $payload, $nominal, $alasan);
 *         return Approval::pendingResponse($r);
 *     }
 * Permintaan tersimpan di approval_requests (per perusahaan, koneksi default) berstatus pending. Penyetuju
 * (izin approvals.index.edit atau Administrator; bukan pembuatnya) menyetujui → handler ActionRegistry memutar
 * ulang aksi dari payload di dalam transaksi DB (executed / failed), atau menolak (rejected). Pembuat boleh
 * membatalkan (cancelled). Yang tidak diputuskan dalam approval_expire_hours → expired (approval:expire tiap jam).
 *
 * Saklar: approval_enabled (default 0) + per aksi approval_action_<key> (default dari registry 'default_on')
 * + ambang approval_threshold_<key> (percent / amount; 0 = semua nilai > 0). Saat mati needsApproval() = false
 * sehingga perilaku lama tidak berubah.
 */
final class Approval
{
    public const MENU = 'approvals.index';

    public const DEFAULTS = [
        'approval_enabled'      => '0',
        'approval_expire_hours' => '72',
        'approval_wa_numbers'   => '',
    ];

    public const LABELS = [
        'approval_enabled'      => 'Persetujuan Berjenjang: aktif',
        'approval_expire_hours' => 'Persetujuan Berjenjang: kedaluwarsa (jam)',
        'approval_wa_numbers'   => 'Persetujuan Berjenjang: nomor WA penyetuju',
    ];

    public const THRESHOLD_TYPES = ['percent' => '%', 'amount' => 'Rp'];

    /** @var array<string, array>|null registry tiruan untuk tes */
    private static ?array $fakeRegistry = null;

    private static array $tableCache = [];

    // ── Registry aksi ───────────────────────────────────────────────────────

    /** Tes: pakai daftar aksi ini sebagai pengganti ActionRegistry::all() (null = kembali normal). */
    public static function fakeRegistry(?array $actions): void
    {
        self::$fakeRegistry = $actions;
    }

    /** @return array<string, array{label:string, handler:string, threshold:?string, default_on:bool}> */
    public static function registry(): array
    {
        if (self::$fakeRegistry !== null) return self::$fakeRegistry;
        try {
            if (!class_exists(ActionRegistry::class)) return [];
            $all = ActionRegistry::all();
            return is_array($all) ? $all : [];
        } catch (\Throwable $e) {
            Log::warning('[Approval] ActionRegistry gagal dibaca: ' . $e->getMessage());
            return [];
        }
    }

    public static function action(string $key): ?array
    {
        $def = self::registry()[$key] ?? null;
        return is_array($def) ? $def : null;
    }

    public static function actionLabel(string $key): string
    {
        $def = self::action($key);
        return (string) ($def['label'] ?? $key);
    }

    /** Tipe ambang aksi: 'percent' | 'amount' | null (tanpa ambang). */
    public static function thresholdType(string $key): ?string
    {
        $t = self::action($key)['threshold'] ?? null;
        return is_string($t) && isset(self::THRESHOLD_TYPES[$t]) ? $t : null;
    }

    /** Instance handler aksi. */
    public static function handler(string $key): ApprovalHandler
    {
        $class = self::action($key)['handler'] ?? null;
        if (!is_string($class) || !class_exists($class)) {
            throw new ApprovalException("Aksi \"{$key}\" tidak dikenal / belum terdaftar.");
        }
        $h = app($class);
        if (!$h instanceof ApprovalHandler) {
            throw new ApprovalException("Handler aksi \"{$key}\" tidak valid.");
        }
        return $h;
    }

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    private static function raw(string $key, ?string $default = null): string
    {
        $default ??= (string) (self::DEFAULTS[$key] ?? '');
        try {
            return (string) Setting::get($key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function enabled(): bool
    {
        return self::raw('approval_enabled') === '1';
    }

    public static function actionEnabled(string $key): bool
    {
        $def = self::action($key);
        if (!$def) return false;
        return self::raw('approval_action_' . $key, !empty($def['default_on']) ? '1' : '0') === '1';
    }

    /** Ambang aksi (angka >= 0; 0 = semua nilai > 0 butuh persetujuan). */
    public static function threshold(string $key): float
    {
        return max(0.0, (float) str_replace(',', '.', self::raw('approval_threshold_' . $key, '0')));
    }

    public static function expireHours(): int
    {
        return max(1, min(720, (int) self::raw('approval_expire_hours')));
    }

    /** Pengaturan untuk halaman: umum + per aksi registry. */
    public static function settings(): array
    {
        $actions = [];
        foreach (self::registry() as $key => $def) {
            $actions[$key] = [
                'label'          => (string) ($def['label'] ?? $key),
                'enabled'        => self::actionEnabled($key),
                'threshold_type' => self::thresholdType($key),
                'threshold'      => self::threshold($key),
                'default_on'     => !empty($def['default_on']),
            ];
        }
        return [
            'approval_enabled'      => self::enabled(),
            'approval_expire_hours' => self::expireHours(),
            'approval_wa_numbers'   => self::raw('approval_wa_numbers'),
            'actions'               => $actions,
        ];
    }

    /**
     * Simpan pengaturan. $data: approval_enabled, approval_expire_hours, approval_wa_numbers,
     * actions[<key>][on], actions[<key>][threshold]. Aksi registry yang tidak dikirim "on" → mati.
     */
    public static function saveSettings(array $data): void
    {
        Setting::set('approval_enabled', !empty($data['approval_enabled']) ? '1' : '0', self::LABELS['approval_enabled'], 'boolean', 'approval');
        if (isset($data['approval_expire_hours']) && $data['approval_expire_hours'] !== '') {
            Setting::set('approval_expire_hours', (string) max(1, min(720, (int) $data['approval_expire_hours'])), self::LABELS['approval_expire_hours'], 'number', 'approval');
        }
        if (array_key_exists('approval_wa_numbers', $data)) {
            Setting::set('approval_wa_numbers', trim((string) $data['approval_wa_numbers']), self::LABELS['approval_wa_numbers'], 'text', 'approval');
        }
        $actions = is_array($data['actions'] ?? null) ? $data['actions'] : [];
        foreach (self::registry() as $key => $def) {
            $row = is_array($actions[$key] ?? null) ? $actions[$key] : [];
            $label = 'Persetujuan: ' . ($def['label'] ?? $key);
            Setting::set('approval_action_' . $key, !empty($row['on']) ? '1' : '0', $label . ' (aktif)', 'boolean', 'approval');
            if (self::thresholdType($key) !== null && isset($row['threshold']) && $row['threshold'] !== '' && is_numeric(str_replace(',', '.', (string) $row['threshold']))) {
                $v = max(0.0, (float) str_replace(',', '.', (string) $row['threshold']));
                Setting::set('approval_threshold_' . $key, (string) $v, $label . ' (ambang)', 'number', 'approval');
            }
        }
    }

    /** Tabel approval_requests ada di koneksi (default: koneksi aktif)? */
    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!array_key_exists($conn, self::$tableCache)) {
            try {
                self::$tableCache[$conn] = Schema::connection($conn)->hasTable('approval_requests');
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$tableCache[$conn];
    }

    /** Tes / setelah migrasi di proses yang sama. */
    public static function flushCache(): void
    {
        self::$tableCache = [];
    }

    // ── Hak ─────────────────────────────────────────────────────────────────

    /** Boleh menyetujui: Developer / Administrator / pemegang approvals.index.edit. */
    public static function canApprove(?User $user): bool
    {
        if (!$user) return false;
        try {
            return (bool) $user->canEditMenu(self::MENU);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Aksi ini perlu persetujuan? false bila fitur/aksi mati, tabel belum ada, nilai di bawah ambang,
     * atau user sendiri berhak menyetujui. Ambang > 0: perlu bila nilai >= ambang. Ambang 0: perlu bila nilai > 0.
     * Nilai null (tidak terukur) pada aksi berambang → perlu persetujuan.
     */
    public static function needsApproval(string $key, ?float $value = null, ?User $user = null): bool
    {
        if (!self::enabled() || !self::actionEnabled($key) || !self::ready()) return false;

        if (self::thresholdType($key) !== null && $value !== null) {
            $t = self::threshold($key);
            if ($t > 0 ? $value < $t : $value <= 0) return false;
        }

        $user ??= self::currentUser();
        if ($user && self::canApprove($user)) return false;

        return true;
    }

    private static function currentUser(): ?User
    {
        try {
            $u = auth()->user();
            return $u instanceof User ? $u : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Buat permintaan ─────────────────────────────────────────────────────

    /**
     * Simpan permintaan pending (koneksi default = perusahaan aktif). Permintaan pending identik
     * (aksi + subjek + pembuat + payload sama) tidak dibuat dua kali — yang lama dikembalikan.
     * Penyetuju diberi notifikasi lonceng + WA opsional (approval_wa_numbers).
     */
    public static function request(string $key, ?Model $subject, string $summary, array $payload, ?float $amount = null, ?string $reason = null): ApprovalRequest
    {
        $user = self::currentUser();
        $subjectType = $subject ? get_class($subject) : null;
        $subjectId = $subject?->getKey();
        $fingerprint = hash('sha256', implode('|', [
            $key, (string) $subjectType, (string) $subjectId, (string) ($user?->id ?? ''),
            json_encode(self::sortKeys($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]));

        $existing = ApprovalRequest::query()->where('fingerprint', $fingerprint)->where('status', 'pending')->latest('id')->first();
        if ($existing) return $existing;

        $r = ApprovalRequest::query()->create([
            'action_key'     => mb_substr($key, 0, 60),
            'subject_type'   => $subjectType,
            'subject_id'     => is_numeric($subjectId) ? (int) $subjectId : null,
            'subject_label'  => $subject ? mb_substr(self::subjectLabel($subject), 0, 190) : null,
            'summary'        => mb_substr(trim($summary) !== '' ? trim($summary) : self::actionLabel($key), 0, 250),
            'payload'        => $payload,
            'amount'         => $amount !== null ? round($amount, 2) : null,
            'reason'         => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 2000) : null,
            'status'         => 'pending',
            'fingerprint'    => $fingerprint,
            'requested_by'   => $user?->id,
            'requested_name' => $user ? mb_substr((string) $user->name, 0, 150) : null,
        ]);

        self::notifyApprovers($r);
        return $r;
    }

    /** Label subjek yang mudah dibaca (nomor invoice, nama pelanggan + ID, nama paket, …). */
    public static function subjectLabel(Model $m): string
    {
        // Kolom mentah saja (getAttribute bisa memicu relasi/accessor bernama sama).
        $attrs = $m->getAttributes();
        $a = fn (string $k) => is_scalar($attrs[$k] ?? null) ? trim((string) $attrs[$k]) : '';
        if ($m instanceof \App\Models\Customer) {
            return trim($a('name') . ($a('customer_id') !== '' ? ' (' . $a('customer_id') . ')' : '')) ?: ('Pelanggan #' . $m->getKey());
        }
        foreach (['invoice_number', 'name', 'code', 'number', 'reference', 'title'] as $k) {
            if ($a($k) !== '') return $a($k);
        }
        return class_basename($m) . ' #' . $m->getKey();
    }

    private static function sortKeys(array $a): array
    {
        ksort($a);
        foreach ($a as $k => $v) {
            if (is_array($v)) $a[$k] = self::sortKeys($v);
        }
        return $a;
    }

    // ── Keputusan ───────────────────────────────────────────────────────────

    /**
     * Setujui: handler->execute() dalam transaksi DB di koneksi permintaan → executed (+ result_message), atau
     * failed (+ error) bila handler melempar. Return pesan untuk ditampilkan (cek $r->status setelahnya).
     * Melempar ApprovalException bila permintaan sudah diproses, user = pembuat, atau user tidak berhak.
     */
    public static function approve(ApprovalRequest $r, User $by, ?string $note = null): string
    {
        self::assertDecidable($r, $by, 'menyetujui');
        $handler = self::handler((string) $r->action_key);
        $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 2000) : null;
        $stale = null;

        // Closure biasa (bukan arrow fn) agar $stale benar-benar ter-referensi ke luar.
        $work = function () use ($r, $by, $note, $handler, $conn, &$stale) {
            $fresh = ApprovalRequest::on($conn)->whereKey($r->getKey())->lockForUpdate()->first();
            if (!$fresh || $fresh->status !== 'pending') {
                $stale = $fresh ? $fresh->statusLabel() : 'tidak ditemukan';
                throw new ApprovalException('stale');
            }
            $msg = trim((string) $handler->execute($fresh)) ?: 'Aksi dijalankan.';
            $fresh->forceFill([
                'status'         => 'executed',
                'decided_by'     => $by->id,
                'decided_name'   => mb_substr((string) $by->name, 0, 150),
                'decision_note'  => $note,
                'decided_at'     => now(),
                'executed_at'    => now(),
                'result_message' => mb_substr($msg, 0, 2000),
                'error'          => null,
            ])->save();
            return $msg;
        };

        try {
            $msg = self::onConnection($conn, fn () => DB::connection($conn)->transaction($work));
        } catch (\Throwable $e) {
            if ($stale !== null) {
                throw new ApprovalException("Permintaan #{$r->getKey()} sudah diproses ({$stale}).");
            }
            if ($e instanceof ApprovalException) {
                $error = $e->getMessage();
            } else {
                report($e);
                $error = 'Kesalahan sistem saat menjalankan aksi: ' . mb_substr($e->getMessage(), 0, 300);
            }
            ApprovalRequest::on($conn)->whereKey($r->getKey())->where('status', 'pending')->update([
                'status'        => 'failed',
                'decided_by'    => $by->id,
                'decided_name'  => mb_substr((string) $by->name, 0, 150),
                'decision_note' => $note,
                'decided_at'    => now(),
                'error'         => mb_substr($error, 0, 2000),
                'updated_at'    => now(),
            ]);
            $r->refresh();
            self::notifyMaker($r);
            return 'Disetujui, tetapi gagal dijalankan: ' . $error;
        }

        $r->refresh();
        self::notifyMaker($r);
        return $msg;
    }

    /** Tolak dengan alasan (wajib). */
    public static function reject(ApprovalRequest $r, User $by, string $note): void
    {
        self::assertDecidable($r, $by, 'menolak');
        $note = trim($note);
        if ($note === '') throw new ApprovalException('Alasan penolakan wajib diisi.');
        self::finish($r, 'rejected', $by, mb_substr($note, 0, 2000));
    }

    /** Pembuat membatalkan permintaannya sendiri yang masih pending. */
    public static function cancel(ApprovalRequest $r, User $by): void
    {
        if (!$r->requested_by || (int) $r->requested_by !== (int) $by->id) {
            throw new ApprovalException('Hanya pembuat permintaan yang dapat membatalkannya.');
        }
        if (!$r->isPending()) {
            throw new ApprovalException("Permintaan #{$r->getKey()} sudah diproses ({$r->statusLabel()}).");
        }
        self::finish($r, 'cancelled', $by, null, false);
    }

    /**
     * Tandai pending yang lebih tua dari approval_expire_hours sebagai expired (koneksi default) + kabari pembuat.
     * Return jumlah yang kedaluwarsa.
     */
    public static function expirePending(?callable $log = null): int
    {
        $conn = DB::getDefaultConnection();
        if (!self::ready($conn)) return 0;
        $hours = self::expireHours();
        $n = 0;
        $rows = ApprovalRequest::on($conn)->where('status', 'pending')
            ->where('created_at', '<', now()->subHours($hours))->orderBy('id')->limit(1000)->get();
        foreach ($rows as $r) {
            $ok = ApprovalRequest::on($conn)->whereKey($r->getKey())->where('status', 'pending')->update([
                'status'        => 'expired',
                'decision_note' => "Kedaluwarsa otomatis: tidak diputuskan dalam {$hours} jam.",
                'decided_at'    => now(),
                'updated_at'    => now(),
            ]);
            if ($ok) {
                $n++;
                $r->refresh();
                self::notifyMaker($r);
                if ($log) $log("#{$r->id} {$r->summary} → kedaluwarsa");
            }
        }
        return $n;
    }

    private static function assertDecidable(ApprovalRequest $r, User $by, string $verb): void
    {
        if (!$r->isPending()) {
            throw new ApprovalException("Permintaan #{$r->getKey()} sudah diproses ({$r->statusLabel()}).");
        }
        if ($r->requested_by && (int) $r->requested_by === (int) $by->id) {
            throw new ApprovalException("Pembuat permintaan tidak boleh {$verb} permintaannya sendiri.");
        }
        if (!self::canApprove($by)) {
            throw new ApprovalException("Anda tidak berhak {$verb} permintaan persetujuan.");
        }
    }

    /** Ubah status pending → $status secara atomik (balapan dua penyetuju aman) + kabari pembuat. */
    private static function finish(ApprovalRequest $r, string $status, User $by, ?string $note, bool $notify = true): void
    {
        $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
        $ok = ApprovalRequest::on($conn)->whereKey($r->getKey())->where('status', 'pending')->update([
            'status'        => $status,
            'decided_by'    => $by->id,
            'decided_name'  => mb_substr((string) $by->name, 0, 150),
            'decision_note' => $note,
            'decided_at'    => now(),
            'updated_at'    => now(),
        ]);
        $r->refresh();
        if (!$ok) {
            throw new ApprovalException("Permintaan #{$r->getKey()} sudah diproses ({$r->statusLabel()}).");
        }
        if ($notify) self::notifyMaker($r);
    }

    /** Jalankan $fn dengan koneksi default (+ konteks perusahaan) diarahkan ke $conn. */
    private static function onConnection(string $conn, callable $fn): mixed
    {
        $original = DB::getDefaultConnection();
        if ($conn === $original) return $fn();
        $ctx = app(CompanyContext::class);
        $originalCompany = $ctx->id();
        try {
            DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);
            $ctx->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
            return $fn();
        } finally {
            DB::setDefaultConnection($original);
            config(['database.default' => $original]);
            $ctx->set($originalCompany);
        }
    }

    // ── Respons untuk titik masuk ───────────────────────────────────────────

    /** Web: kembali dengan flash success; JSON / aplikasi staf: {"success":true,"pending_approval":true,...}. */
    public static function pendingResponse(ApprovalRequest $r): Response
    {
        $msg = "Menunggu persetujuan atasan (#{$r->id})";
        $req = request();
        if ($req->expectsJson() || $req->is('api/*')) {
            return response()->json([
                'success'          => true,
                'pending_approval' => true,
                'approval_id'      => (int) $r->id,
                'message'          => $msg,
            ]);
        }
        return back()->with('success', $msg);
    }

    // ── Notifikasi ──────────────────────────────────────────────────────────

    /** Penyetuju aktif (izin approvals.index.edit + Administrator) di tabel users koneksi tsb, selain $except. */
    public static function approverIds(string $conn, ?int $except = null): array
    {
        $ids = [];
        try {
            $ids = array_merge($ids, User::permission(self::MENU . '.edit')->where('is_active', true)->pluck('id')->all());
        } catch (\Throwable) {}
        try {
            $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all());
        } catch (\Throwable) {}
        $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), [(int) $except]));
        if (!$ids) return [];
        try {
            return DB::connection($conn)->table('users')->whereIn('id', array_slice($ids, 0, 300))
                ->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private static function staffNotify(string $conn, int $userId, string $type, string $title, string $body, string $url): void
    {
        try {
            if (!Schema::connection($conn)->hasTable('staff_notifications')) return;
            $n = new StaffNotification();
            $n->setConnection($conn);
            $n->forceFill([
                'user_id' => $userId, 'type' => $type,
                'title' => mb_substr($title, 0, 190), 'body' => mb_substr($body, 0, 250), 'url' => $url,
            ])->save();
        } catch (\Throwable $e) {
            Log::info('[Approval] notifikasi staf gagal: ' . $e->getMessage());
        }
    }

    private static function url(string $route, int $id): string
    {
        try {
            return Route::has($route) ? route($route, $id) : '#';
        } catch (\Throwable) {
            return '#';
        }
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    /** Lonceng ke semua penyetuju + WA ke approval_wa_numbers (bila gateway WA aktif). Tidak pernah melempar. */
    public static function notifyApprovers(ApprovalRequest $r): void
    {
        $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
        $title = 'Persetujuan diperlukan: ' . $r->actionLabel();
        $body = $r->summary . ($r->requested_name ? ' — oleh ' . $r->requested_name : '');
        $url = self::url('approvals.show', (int) $r->id);
        foreach (self::approverIds($conn, $r->requested_by ? (int) $r->requested_by : null) as $uid) {
            self::staffNotify($conn, $uid, 'approval_request', $title, $body, $url);
        }

        try {
            $numbers = OwnerReport::parseNumbers(self::raw('approval_wa_numbers'));
            if (!$numbers || !OwnerReport::waReady()) return;
            $msg = self::waMessage($r, $conn, $url);
            $wa = app(WhatsappService::class);
            foreach ($numbers as $n) {
                try {
                    $wa->send($n, $msg);
                } catch (\Throwable $e) {
                    Log::warning("[Approval] WA ke {$n} gagal: " . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[Approval] WA penyetuju gagal: ' . $e->getMessage());
        }
    }

    public static function waMessage(ApprovalRequest $r, string $conn, string $url): string
    {
        $company = '';
        if (!CompanyContext::singleCompany()) {
            $company = ' — ' . (CompanyContext::nameFor($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A) ?? '');
        }
        $lines = ['*Permintaan Persetujuan #' . $r->id . '*' . $company, ''];
        $lines[] = 'Aksi: ' . $r->actionLabel();
        $lines[] = 'Ringkasan: ' . $r->summary;
        if ($r->subject_label) $lines[] = 'Subjek: ' . $r->subject_label;
        if ($r->amount !== null) $lines[] = 'Nominal: ' . self::rp($r->amount);
        if ($r->reason) $lines[] = 'Alasan: ' . $r->reason;
        $lines[] = 'Diajukan: ' . ($r->requested_name ?: '-') . ' · ' . $r->created_at?->format('d/m/Y H:i');
        if ($url !== '#') {
            $lines[] = '';
            $lines[] = 'Tinjau: ' . $url;
        }
        return implode("\n", $lines);
    }

    /** Lonceng ke pembuat tentang keputusan (executed / failed / rejected / expired). */
    public static function notifyMaker(ApprovalRequest $r): void
    {
        if (!$r->requested_by) return;
        $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
        $title = "Persetujuan #{$r->id}: " . $r->statusLabel();
        $detail = match ($r->status) {
            'executed' => $r->result_message,
            'failed'   => $r->error,
            default    => $r->decision_note,
        };
        $body = $r->summary . ($r->decided_name ? ' — ' . $r->decided_name : '') . ($detail ? ' · ' . $detail : '');
        self::staffNotify($conn, (int) $r->requested_by, 'approval_decision', $title, $body, self::url('approval-mine.show', (int) $r->id));
    }

    // ── Ringkasan halaman ───────────────────────────────────────────────────

    public static function summary(): array
    {
        $byStatus = ApprovalRequest::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all();
        return [
            'status'         => array_map('intval', $byStatus),
            'pending_amount' => (float) ApprovalRequest::query()->where('status', 'pending')->sum('amount'),
            'today'          => (int) ApprovalRequest::query()->where('created_at', '>=', now()->startOfDay())->count(),
        ];
    }

    /** Baris rincian dari handler (aman bila handler hilang / gagal). */
    public static function describe(ApprovalRequest $r): array
    {
        try {
            $rows = self::handler((string) $r->action_key)->describe($r);
            $out = [];
            foreach ((array) $rows as $label => $value) {
                if (is_array($value)) $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                elseif (is_bool($value)) $value = $value ? 'Ya' : 'Tidak';
                $out[(string) $label] = (string) $value;
            }
            return $out;
        } catch (\Throwable $e) {
            $out = [];
            foreach ((array) ($r->payload ?? []) as $k => $v) {
                $out[str_replace('_', ' ', ucfirst((string) $k))] = is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            }
            return $out;
        }
    }
}

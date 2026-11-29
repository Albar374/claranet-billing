<?php

namespace App\Support\Features\Audit;

use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\OwnerReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * AUDIT & ANTI-KECURANGAN — detektor berbasis aturan yang menghasilkan "temuan" (audit_findings).
 *
 * Sumber data (tanpa observer baru): system_logs (AuditableObserver mencatat Customer/Invoice/Payment/Package
 * beserta nilai lama/baru & user), payments, collector_deposits/visits, reseller_deposits (ResellerSetoran),
 * invoices, package_change_requests. Lihat AuditRules untuk tiap aturan.
 *
 * Pemindaian: audit:scan tiap jam (kedua perusahaan) + tombol "Pindai sekarang". Idempoten: dedup_key UNIQUE
 * (aturan|subjek|periode) → temuan yang sama tidak pernah dibuat dua kali (temuan terbuka boleh diperbarui
 * nominalnya, mis. total tunai harian).
 *
 * Notifikasi: lonceng staf (pemegang audit-findings.index + Administrator) satu ringkasan per pemindaian,
 * dan ringkasan WA harian ke audit_wa_numbers (bukan per temuan).
 *
 * Semua setting berawalan audit_ (grup "audit"). Master audit_enabled default 0 — saat mati tidak ada
 * pemindaian/notifikasi; halaman tetap bisa dibuka untuk riwayat & pengaturan.
 */
final class Audit
{
    public const DEFAULTS = [
        'audit_enabled'              => '0',
        'audit_notify_staff'         => '1',
        'audit_wa_numbers'           => '',
        'audit_wa_digest_time'       => '08:00',
        'audit_lookback_hours'       => '48',
        // (a) diskon manual
        'audit_rule_discount'        => '1',
        'audit_discount_percent'     => '30',
        'audit_discount_amount'      => '100000',
        // (b) invoice dihapus/dibatalkan, pembayaran dibatalkan
        'audit_rule_cancel'          => '1',
        'audit_cancel_min_amount'    => '0',
        // (c) tunai per user
        'audit_rule_cash'            => '1',
        'audit_cash_multiplier'      => '3',
        'audit_cash_min_amount'      => '1000000',
        'audit_work_start'           => '07:00',
        'audit_work_end'             => '21:00',
        // (d) setoran kolektor / mitra
        'audit_rule_deposit'         => '1',
        'audit_deposit_tolerance'    => '1000',
        'audit_deposit_max_days'     => '2',
        // (e) pelanggan aktif tanpa invoice
        'audit_rule_missing_invoice' => '1',
        'audit_missing_invoice_day'  => '10',
        // (f) harga/paket diturunkan
        'audit_rule_package'         => '1',
        // (g) referensi pembayaran ganda
        'audit_rule_duplicate_ref'   => '1',
        'audit_duplicate_days'       => '90',
    ];

    public const LABELS = [
        'audit_enabled'              => 'Audit: aktif',
        'audit_notify_staff'         => 'Audit: notifikasi lonceng staf',
        'audit_wa_numbers'           => 'Audit: nomor WA owner (ringkasan harian)',
        'audit_wa_digest_time'       => 'Audit: jam ringkasan WA',
        'audit_lookback_hours'       => 'Audit: jendela log (jam)',
        'audit_rule_discount'        => 'Audit: aturan diskon manual',
        'audit_discount_percent'     => 'Audit: batas diskon (%)',
        'audit_discount_amount'      => 'Audit: batas diskon (Rp)',
        'audit_rule_cancel'          => 'Audit: aturan hapus/batal invoice & pembayaran',
        'audit_cancel_min_amount'    => 'Audit: minimal nominal batal (Rp)',
        'audit_rule_cash'            => 'Audit: aturan tunai per user',
        'audit_cash_multiplier'      => 'Audit: kelipatan rata-rata harian',
        'audit_cash_min_amount'      => 'Audit: minimal tunai harian (Rp)',
        'audit_work_start'           => 'Audit: jam kerja mulai',
        'audit_work_end'             => 'Audit: jam kerja selesai',
        'audit_rule_deposit'         => 'Audit: aturan setoran kolektor/mitra',
        'audit_deposit_tolerance'    => 'Audit: toleransi selisih setoran (Rp)',
        'audit_deposit_max_days'     => 'Audit: maksimal hari tunai belum disetor',
        'audit_rule_missing_invoice' => 'Audit: aturan pelanggan tanpa invoice',
        'audit_missing_invoice_day'  => 'Audit: cek invoice mulai tanggal',
        'audit_rule_package'         => 'Audit: aturan harga/paket diturunkan',
        'audit_rule_duplicate_ref'   => 'Audit: aturan referensi pembayaran ganda',
        'audit_duplicate_days'       => 'Audit: jendela referensi ganda (hari)',
    ];

    public const BOOL_KEYS = [
        'audit_enabled', 'audit_notify_staff', 'audit_rule_discount', 'audit_rule_cancel', 'audit_rule_cash',
        'audit_rule_deposit', 'audit_rule_missing_invoice', 'audit_rule_package', 'audit_rule_duplicate_ref',
    ];

    public const NUMBER_KEYS = [
        'audit_lookback_hours', 'audit_discount_percent', 'audit_discount_amount', 'audit_cancel_min_amount',
        'audit_cash_multiplier', 'audit_cash_min_amount', 'audit_deposit_tolerance', 'audit_deposit_max_days',
        'audit_missing_invoice_day', 'audit_duplicate_days',
    ];

    public const TIME_KEYS = ['audit_wa_digest_time', 'audit_work_start', 'audit_work_end'];

    /** Aturan (rule_key) → saklar setting. */
    public const RULE_TOGGLES = [
        'discount_customer'     => 'audit_rule_discount',
        'discount_invoice'      => 'audit_rule_discount',
        'invoice_deleted'       => 'audit_rule_cancel',
        'invoice_cancelled'     => 'audit_rule_cancel',
        'payment_cancelled'     => 'audit_rule_cancel',
        'cash_spike'            => 'audit_rule_cash',
        'cash_after_hours'      => 'audit_rule_cash',
        'collector_shortfall'   => 'audit_rule_deposit',
        'collector_undeposited' => 'audit_rule_deposit',
        'reseller_setoran'      => 'audit_rule_deposit',
        'missing_invoice'       => 'audit_rule_missing_invoice',
        'package_price_down'    => 'audit_rule_package',
        'package_downgrade'     => 'audit_rule_package',
        'duplicate_reference'   => 'audit_rule_duplicate_ref',
    ];

    public const MENU = 'audit-findings.index';

    private static array $tableCache = [];

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    private static function raw(string $key): string
    {
        try {
            return (string) Setting::get($key, self::DEFAULTS[$key] ?? '');
        } catch (\Throwable) {
            return (string) (self::DEFAULTS[$key] ?? '');
        }
    }

    public static function enabled(): bool
    {
        return self::raw('audit_enabled') === '1';
    }

    /** Pengaturan bertipe (bool / angka / "HH:MM"). */
    public static function settings(): array
    {
        $out = [];
        foreach (self::BOOL_KEYS as $k) $out[$k] = self::raw($k) === '1';
        foreach (self::NUMBER_KEYS as $k) $out[$k] = max(0, (float) str_replace(',', '.', self::raw($k)));
        foreach (self::TIME_KEYS as $k) {
            $v = trim(self::raw($k));
            $out[$k] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : self::DEFAULTS[$k];
        }
        $out['audit_wa_numbers'] = self::raw('audit_wa_numbers');
        $out['audit_lookback_hours'] = max(1, min(720, (int) $out['audit_lookback_hours']));
        $out['audit_cash_multiplier'] = max(1.0, (float) $out['audit_cash_multiplier']);
        $out['audit_deposit_max_days'] = max(1, min(60, (int) $out['audit_deposit_max_days']));
        $out['audit_missing_invoice_day'] = max(1, min(28, (int) $out['audit_missing_invoice_day']));
        $out['audit_duplicate_days'] = max(1, min(365, (int) $out['audit_duplicate_days']));
        return $out;
    }

    public static function saveSettings(array $data): void
    {
        foreach (self::BOOL_KEYS as $k) {
            Setting::set($k, !empty($data[$k]) ? '1' : '0', self::LABELS[$k], 'boolean', 'audit');
        }
        foreach (self::NUMBER_KEYS as $k) {
            if (array_key_exists($k, $data) && $data[$k] !== null && $data[$k] !== '') {
                Setting::set($k, (string) (0 + $data[$k]), self::LABELS[$k], 'number', 'audit');
            }
        }
        foreach (self::TIME_KEYS as $k) {
            if (!empty($data[$k])) Setting::set($k, (string) $data[$k], self::LABELS[$k], 'text', 'audit');
        }
        if (array_key_exists('audit_wa_numbers', $data)) {
            Setting::set('audit_wa_numbers', trim((string) $data['audit_wa_numbers']), self::LABELS['audit_wa_numbers'], 'text', 'audit');
        }
    }

    /** Tabel audit_findings ada di koneksi (default: koneksi aktif)? */
    public static function ready(?string $conn = null): bool
    {
        return self::hasTable($conn ?? DB::getDefaultConnection(), 'audit_findings');
    }

    public static function hasTable(string $conn, string $table): bool
    {
        $k = $conn . '.' . $table;
        if (!array_key_exists($k, self::$tableCache)) {
            try {
                self::$tableCache[$k] = Schema::connection($conn)->hasTable($table);
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$tableCache[$k];
    }

    /** Untuk tes / setelah migrasi di proses yang sama. */
    public static function flushCache(): void
    {
        self::$tableCache = [];
    }

    // ── Pencatatan temuan ───────────────────────────────────────────────────

    /**
     * Simpan temuan bila dedup_key belum ada (koneksi default). Temuan yang sudah ada tidak diduplikasi;
     * bila $refresh dan masih open → nominal/rincian/judul diperbarui. Return temuan BARU, atau null.
     */
    public static function record(array $f, bool $refresh = false): ?AuditFinding
    {
        $key = mb_substr((string) $f['dedup_key'], 0, 191);
        $title = mb_substr((string) ($f['title'] ?? self::ruleLabel((string) $f['rule_key'])), 0, 190);

        $existing = AuditFinding::query()->where('dedup_key', $key)->first();
        if ($existing) {
            if ($refresh && $existing->status === 'open') {
                $upd = array_intersect_key($f, array_flip(['amount', 'details', 'severity', 'occurred_at', 'subject_label']));
                $upd['title'] = $title;
                $existing->fill($upd);
                if ($existing->isDirty()) $existing->save();
            }
            return null;
        }

        try {
            return AuditFinding::query()->create([
                'rule_key'      => (string) $f['rule_key'],
                'severity'      => in_array($f['severity'] ?? '', ['low', 'medium', 'high'], true) ? $f['severity'] : 'medium',
                'dedup_key'     => $key,
                'subject_type'  => $f['subject_type'] ?? null,
                'subject_id'    => isset($f['subject_id']) ? (int) $f['subject_id'] : null,
                'subject_label' => isset($f['subject_label']) ? mb_substr((string) $f['subject_label'], 0, 190) : null,
                'customer_id'   => !empty($f['customer_id']) ? (int) $f['customer_id'] : null,
                'actor_user_id' => !empty($f['actor_user_id']) ? (int) $f['actor_user_id'] : null,
                'actor_name'    => isset($f['actor_name']) ? mb_substr((string) $f['actor_name'], 0, 150) : null,
                'amount'        => isset($f['amount']) ? round((float) $f['amount'], 2) : null,
                'period'        => isset($f['period']) ? mb_substr((string) $f['period'], 0, 20) : null,
                'title'         => $title,
                'details'       => $f['details'] ?? null,
                'occurred_at'   => $f['occurred_at'] ?? now(),
                'status'        => 'open',
            ]);
        } catch (QueryException) {
            return null; // balapan unik dedup_key — sudah tercatat proses lain
        }
    }

    public static function ruleLabel(string $rule): string
    {
        return AuditFinding::RULES[$rule] ?? $rule;
    }

    // ── Pemindaian ──────────────────────────────────────────────────────────

    /**
     * Jalankan semua aturan aktif di koneksi default (perusahaan aktif).
     * @return array{enabled:bool, ready:bool, new:int, rules:array<string,int>, errors:array<string,string>}
     */
    public static function scan(?callable $log = null): array
    {
        $out = ['enabled' => self::enabled(), 'ready' => true, 'new' => 0, 'rules' => [], 'errors' => []];
        if (!$out['enabled']) return $out;
        $conn = DB::getDefaultConnection();
        if (!self::ready($conn)) {
            $out['ready'] = false;
            return $out;
        }

        $rules = new AuditRules($conn, self::settings());
        foreach (AuditRules::GROUPS as $method => $label) {
            try {
                $n = $rules->{$method}();
                if ($n !== null) {
                    $out['rules'][$method] = $n;
                    if ($log) $log("{$label}: {$n} temuan baru");
                }
            } catch (\Throwable $e) {
                $out['errors'][$method] = $e->getMessage();
                Log::warning("[Audit] aturan {$method} gagal [{$conn}]: " . $e->getMessage());
                if ($log) $log("{$label}: GAGAL — " . $e->getMessage());
            }
        }

        $created = $rules->created();
        $out['new'] = count($created);
        if ($created) self::notifyStaff($created, $conn);
        return $out;
    }

    // ── Notifikasi ──────────────────────────────────────────────────────────

    /** Satu notifikasi lonceng per staf per pemindaian (bukan per temuan). */
    public static function notifyStaff(array $created, string $conn): void
    {
        if (!$created || !self::settings()['audit_notify_staff']) return;
        try {
            if (!self::hasTable($conn, 'staff_notifications')) return;
            $byRule = [];
            foreach ($created as $f) $byRule[$f->ruleLabel()] = ($byRule[$f->ruleLabel()] ?? 0) + 1;
            arsort($byRule);
            $parts = [];
            foreach (array_slice($byRule, 0, 3, true) as $label => $n) $parts[] = "{$label} ({$n})";
            $title = 'Audit: ' . count($created) . ' temuan baru';
            $body = mb_substr(implode(' · ', $parts) . (count($byRule) > 3 ? ' · …' : ''), 0, 250);
            $url = Route::has(self::MENU) ? route(self::MENU) : '#';
            foreach (self::staffIds($conn) as $uid) {
                $n = new StaffNotification();
                $n->setConnection($conn);
                $n->forceFill(['user_id' => $uid, 'type' => 'audit_finding', 'title' => $title, 'body' => $body, 'url' => $url])->save();
            }
        } catch (\Throwable $e) {
            Log::info('[Audit] notifikasi staf gagal: ' . $e->getMessage());
        }
    }

    /** Pemegang izin Audit + Administrator yang aktif (dan ada di tabel users koneksi tsb). */
    public static function staffIds(string $conn): array
    {
        $ids = [];
        try {
            $ids = array_merge($ids, User::permission(self::MENU)->where('is_active', true)->pluck('id')->all());
        } catch (\Throwable) {}
        try {
            $ids = array_merge($ids, User::role(['Administrator'])->where('is_active', true)->pluck('id')->all());
        } catch (\Throwable) {}
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        try {
            return DB::connection($conn)->table('users')->whereIn('id', array_slice($ids, 0, 300))
                ->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Ringkasan WA harian ke audit_wa_numbers: temuan open yang belum pernah diringkas (digested_at null).
     * Tanpa $force: hanya setelah jam audit_wa_digest_time dan sekali per hari per perusahaan.
     * @return array{sent:int, findings:int, skipped:?string}
     */
    public static function sendDigest(bool $force = false): array
    {
        $conn = DB::getDefaultConnection();
        $res = ['sent' => 0, 'findings' => 0, 'skipped' => null];
        if (!self::enabled() || !self::ready($conn)) { $res['skipped'] = 'nonaktif'; return $res; }
        $cfg = self::settings();
        $numbers = OwnerReport::parseNumbers($cfg['audit_wa_numbers']);
        if (!$numbers) { $res['skipped'] = 'nomor WA kosong'; return $res; }

        if (!$force) {
            if (now()->format('H:i') < $cfg['audit_wa_digest_time']) { $res['skipped'] = 'belum waktunya'; return $res; }
            if (!Cache::add('audit-digest:' . $conn . ':' . now()->toDateString(), 1, now()->addDays(2))) {
                $res['skipped'] = 'sudah dikirim hari ini';
                return $res;
            }
        }
        if (!OwnerReport::waReady()) { $res['skipped'] = 'WhatsApp/gateway belum aktif'; return $res; }

        $items = AuditFinding::query()->where('status', 'open')->whereNull('digested_at')
            ->orderByRaw("CASE severity WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderByDesc('id')->limit(500)->get();
        $res['findings'] = $items->count();
        if ($items->isEmpty()) { $res['skipped'] = 'tidak ada temuan baru'; return $res; }

        $msg = self::digestMessage($items, $conn);
        $wa = app(WhatsappService::class);
        foreach ($numbers as $n) {
            try {
                if ($wa->send($n, $msg)) $res['sent']++;
            } catch (\Throwable $e) {
                Log::warning("[Audit] WA ringkasan {$n} gagal: " . $e->getMessage());
            }
        }
        if ($res['sent'] > 0) {
            AuditFinding::query()->whereIn('id', $items->pluck('id')->all())->update(['digested_at' => now()]);
        }
        return $res;
    }

    public static function digestMessage($items, string $conn): string
    {
        $company = '';
        if (!CompanyContext::singleCompany()) {
            $company = ' — ' . (CompanyContext::nameFor($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A) ?? '');
        }
        $lines = ['*Ringkasan Audit & Anti-Kecurangan*' . $company, now()->locale('id')->isoFormat('dddd, D MMMM YYYY'), ''];
        $lines[] = $items->count() . ' temuan baru belum ditinjau:';
        foreach ($items->groupBy('rule_key') as $rule => $group) {
            $sum = (float) $group->sum(fn ($f) => (float) $f->amount);
            $lines[] = '• ' . self::ruleLabel((string) $rule) . ': ' . $group->count() . ($sum > 0 ? ' (' . self::rp($sum) . ')' : '');
        }
        $lines[] = '';
        $lines[] = 'Teratas:';
        foreach ($items->take(10)->values() as $i => $f) {
            $lines[] = ($i + 1) . '. [' . $f->severityLabel() . '] ' . $f->title . ((float) $f->amount > 0 ? ' — ' . self::rp((float) $f->amount) : '');
        }
        if (Route::has(self::MENU)) {
            $lines[] = '';
            $lines[] = 'Tinjau: ' . route(self::MENU);
        }
        return implode("\n", $lines);
    }

    // ── Ringkasan halaman ───────────────────────────────────────────────────

    /** Kartu ringkasan: jumlah per status, open per tingkat, nominal open, open per aturan. */
    public static function summary(): array
    {
        $byStatus = AuditFinding::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all();
        $bySev = AuditFinding::query()->where('status', 'open')->selectRaw('severity, COUNT(*) c')->groupBy('severity')->pluck('c', 'severity')->all();
        $byRule = AuditFinding::query()->where('status', 'open')->selectRaw('rule_key, COUNT(*) c')->groupBy('rule_key')->pluck('c', 'rule_key')->all();
        arsort($byRule);
        return [
            'status'      => array_map('intval', $byStatus),
            'severity'    => array_map('intval', $bySev),
            'rules'       => array_map('intval', $byRule),
            'open_amount' => (float) AuditFinding::query()->where('status', 'open')->sum('amount'),
            'today'       => (int) AuditFinding::query()->where('created_at', '>=', now()->startOfDay())->count(),
        ];
    }

    /** Tandai ditinjau (ok | ditindaklanjuti) atau buka kembali (open). */
    public static function review(AuditFinding $f, string $status, ?string $note, ?User $by): AuditFinding
    {
        if (!array_key_exists($status, AuditFinding::STATUSES)) {
            throw new \InvalidArgumentException('Status tidak valid.');
        }
        $f->forceFill([
            'status'        => $status,
            'review_note'   => $note !== null && trim($note) !== '' ? trim($note) : $f->review_note,
            'reviewed_by'   => $status === 'open' ? null : $by?->id,
            'reviewer_name' => $status === 'open' ? null : $by?->name,
            'reviewed_at'   => $status === 'open' ? null : now(),
        ])->save();
        return $f;
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }
}

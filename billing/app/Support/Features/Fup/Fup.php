<?php

namespace App\Support\Features\Fup;

use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Services\CompanyContext;
use App\Support\Features\Boost;
use App\Support\Features\BoostNetwork;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Fup\Models\CustomerFupState;
use App\Support\Features\Fup\Models\CustomerFupTopup;
use App\Support\Features\Fup\Models\FupRule;
use App\Support\Features\Fup\Models\FupTopup;
use App\Support\Features\Fup\Models\FupUsage;
use App\Support\Features\Wallet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * FUP & NIGHT BOOST — aturan per paket:
 *   - Kuota bulanan (GB) per periode tagihan pelanggan (mulai tanggal billing_date). Lewat kuota
 *     (+ tambahan top-up) → kecepatan diturunkan ke kecepatan throttle sampai periode berikutnya / top-up.
 *   - Jendela malam (mis. 23:00–06:00) dengan kecepatan lebih tinggi, opsional pemakaian malam tidak dihitung.
 *
 * Meteran: command fup:run (tiap 5 menit) membaca counter sesi PPPoE dari RADIUS accounting (radacct, lewat
 * FupUsageSource) dan menjumlahkan DELTA sejak sampel sebelumnya ke fup_usages periode berjalan. Delta
 * diatribusikan ke "malam" bila sampel diambil di dalam jendela malam (selang sampel ≤ GAP_MINUTES);
 * granularitas ≈ interval scheduler + Acct-Interim-Interval NAS. Pelanggan tanpa radacct (IP statis /
 * PPPoE MikroTik lokal) TIDAK punya meteran → kuota tidak ditegakkan (Night Boost tetap berjalan).
 *
 * Penerapan jaringan: FupNetwork (mode static / radius / mikrotik seperti Speed Boost, revert compare-and-swap).
 * Aturan keamanan:
 *   - Pelanggan isolir / nonaktif → tidak pernah dipasang; yang terpasang dikembalikan (CAS → tetap ISOLIR).
 *   - Speed Boost aktif MENANG: FUP melepas klaimnya tanpa menyentuh jaringan (Boost menimpa kecepatan, revert
 *     Boost mengembalikan ke paket) lalu dievaluasi ulang setelah boost selesai.
 *   - Ganti paket → state lama dikembalikan (CAS) lalu dievaluasi dengan aturan paket baru.
 *   - Saklar mati → semua yang terpasang dikembalikan oleh fup:run.
 *
 * Saklar: setting fup_enabled (default '0'), fup_warning_percent (80), fup_notify_wa ('1'). Group 'fup'.
 * Notifikasi pelanggan: fup_warning, fup_throttled, fup_topup → target {"screen":"fup","id":null}.
 */
final class Fup
{
    public const GB = 1073741824;           // 1 GB = 1024^3 byte
    public const GAP_MINUTES = 30;          // selang sampel lebih lama → delta dihitung sebagai pemakaian biasa
    public const SOURCES = ['portal', 'app', 'admin'];

    /** @var array<string,bool> hanya hasil true yang di-cache */
    private static array $ready = [];

    // ── Saklar & kesiapan ───────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) setting('fup_enabled', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('fup_rules') && $s->hasTable('fup_topups') && $s->hasTable('customer_fup_topups')
                && $s->hasTable('fup_usages') && $s->hasTable('customer_fup_states');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function available(?string $conn = null): bool
    {
        return self::enabled() && self::ready($conn);
    }

    public static function network(): FupNetwork
    {
        return app(FupNetwork::class);
    }

    public static function source(): FupUsageSource
    {
        return app()->bound(FupUsageSource::class) ? app(FupUsageSource::class) : app(RadiusFupUsageSource::class);
    }

    public static function conn(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    public static function warningPercent(): int
    {
        return max(1, min(99, (int) setting('fup_warning_percent', 80)));
    }

    // ── Aturan & periode ─────────────────────────────────────────────────────

    /** Aturan aktif paket pelanggan (null = paket tanpa FUP). */
    public static function rule(Customer $c): ?FupRule
    {
        $conn = self::conn($c);
        if (!$c->package_id || !self::ready($conn)) return null;
        return FupRule::on($conn)->where('package_id', $c->package_id)->where('is_active', true)->first();
    }

    /** Aturan punya kuota atau jendela malam yang berlaku. */
    public static function ruleApplies(?FupRule $r): bool
    {
        return $r && $r->is_active && ($r->hasQuota() || $r->hasNight() || self::nightUncounted($r));
    }

    /** Pemakaian di jendela malam tidak dihitung (jam valid; kecepatan malam opsional). */
    public static function nightUncounted(?FupRule $r): bool
    {
        return $r && $r->night_enabled && $r->night_uncounted
            && FupRule::validTime($r->night_start) && FupRule::validTime($r->night_end) && $r->night_start !== $r->night_end;
    }

    /** Untuk app-config `features.fup`: fitur aktif DAN paket pelanggan punya aturan kuota/malam. */
    public static function appliesTo(Customer $c): bool
    {
        try {
            return self::available(self::conn($c)) && self::ruleApplies(self::rule($c));
        } catch (\Throwable) {
            return false;
        }
    }

    /** Apakah $at (default sekarang) berada di jendela malam aturan (boleh melewati tengah malam). */
    public static function inNight(FupRule $r, ?Carbon $at = null): bool
    {
        if (!FupRule::validTime($r->night_start) || !FupRule::validTime($r->night_end) || $r->night_start === $r->night_end) return false;
        $at ??= now();
        $t = $at->format('H:i');
        return $r->night_start < $r->night_end
            ? ($t >= $r->night_start && $t < $r->night_end)
            : ($t >= $r->night_start || $t < $r->night_end);
    }

    /**
     * Periode tagihan pelanggan yang memuat $at: [awal, akhir) — mulai tanggal billing_date (1–28) pukul 00:00.
     * @return array{0:Carbon,1:Carbon}
     */
    public static function period(Customer $c, ?Carbon $at = null): array
    {
        $at = ($at ?? now())->copy();
        $day = (int) ($c->billing_date ?: setting('default_billing_date', 1));
        $day = max(1, min(28, $day));
        $start = Carbon::create($at->year, $at->month, $day, 0, 0, 0, $at->getTimezone());
        if ($at->lt($start)) $start = $start->subMonthNoOverflow();
        return [$start, $start->copy()->addMonthNoOverflow()];
    }

    public static function usage(Customer $c, bool $create = false): ?FupUsage
    {
        $conn = self::conn($c);
        [$start, $end] = self::period($c);
        $row = FupUsage::on($conn)->where('customer_id', $c->id)->whereDate('period_start', $start->toDateString())->first();
        if ($row || !$create) return $row;
        try {
            return FupUsage::on($conn)->create([
                'customer_id' => $c->id, 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(),
                'counted_bytes' => 0, 'night_bytes' => 0,
            ]);
        } catch (\Illuminate\Database\QueryException) {
            return FupUsage::on($conn)->where('customer_id', $c->id)->whereDate('period_start', $start->toDateString())->first();
        }
    }

    /** Tambahan kuota (GB) periode berjalan yang belum kedaluwarsa. */
    public static function extraGb(Customer $c): float
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return 0.0;
        [$start] = self::period($c);
        return round((float) CustomerFupTopup::on($conn)->where('customer_id', $c->id)
            ->whereDate('period_start', $start->toDateString())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->sum('gb'), 2);
    }

    /** Batas pemakaian (byte) = (kuota + tambahan) GB; null = tanpa kuota. */
    public static function limitBytes(Customer $c, ?FupRule $r): ?int
    {
        if (!$r || !$r->hasQuota()) return null;
        return (int) round(((float) $r->quota_gb + self::extraGb($c)) * self::GB);
    }

    public static function isOver(Customer $c, ?FupRule $r, ?FupUsage $u = null): bool
    {
        $limit = self::limitBytes($c, $r);
        if ($limit === null) return false;
        $u ??= self::usage($c);
        return (int) ($u?->counted_bytes ?? 0) >= $limit;
    }

    /** Record Speed Boost berstatus aktif (termasuk yang menunggu di-revert boost:expire). */
    public static function boostRunning(Customer $c): bool
    {
        $conn = self::conn($c);
        try {
            if (!Boost::ready($conn)) return false;
            return CustomerBoost::on($conn)->where('customer_id', $c->id)->where('status', 'active')->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Ringkasan (portal / API C1 / admin) ──────────────────────────────────

    /** Bentuk kontrak C1 (tanpa "success"). Fitur mati → ['enabled' => false]. */
    public static function status(Customer $c): array
    {
        $conn = self::conn($c);
        if (!self::available($conn)) return ['enabled' => false];
        $c->loadMissing('package');
        $r = self::rule($c);
        [$start, $end] = self::period($c);
        $u = $r ? self::usage($c) : null;
        $quota = $r && $r->hasQuota() ? round((float) $r->quota_gb, 2) : null;
        $night = null;
        if ($r && $r->night_enabled && ($r->hasNight() || self::nightUncounted($r))) {
            $night = [
                'start'      => (string) $r->night_start,
                'end'        => (string) $r->night_end,
                'speed'      => $r->hasNight() ? self::rateLabel($r->night_rate_down) : self::packageSpeed($c),
                'uncounted'  => self::nightUncounted($r),
                'active_now' => self::inNight($r),
            ];
        }
        return [
            'enabled'        => true,
            'has_fup'        => self::ruleApplies($r),
            'period'         => ['start' => $start->toIso8601String(), 'end' => $end->copy()->subSecond()->toIso8601String()],
            'quota_gb'       => $quota,
            'used_gb'        => round(((int) ($u?->counted_bytes ?? 0)) / self::GB, 2),
            'extra_gb'       => $quota !== null ? self::extraGb($c) : 0.0,
            'throttled'      => $quota !== null && self::isOver($c, $r, $u),
            'normal_speed'   => self::packageSpeed($c),
            'throttle_speed' => $quota !== null ? self::rateLabel($r->throttle_rate_down) : null,
            'night'          => $night,
            'topups'         => $quota !== null
                ? self::topups($c)->map(fn (FupTopup $t) => self::topupArray($t))->values()->all()
                : [],
        ];
    }

    public static function topupArray(FupTopup $t): array
    {
        return [
            'id'    => (int) $t->id,
            'name'  => (string) $t->name,
            'gb'    => round((float) $t->gb, 2),
            'price' => (int) round((float) $t->price),
            'days'  => (int) $t->days,
        ];
    }

    // ── Top-up ───────────────────────────────────────────────────────────────

    /** Produk top-up yang ditawarkan (umum + khusus paket pelanggan); kosong bila paket tanpa kuota. */
    public static function topups(Customer $c): Collection
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return collect();
        $r = self::rule($c);
        if (!$r || !$r->hasQuota()) return collect();
        return FupTopup::on($conn)->active()
            ->where(fn ($q) => $q->whereNull('package_id')->orWhere('package_id', (int) $c->package_id))
            ->orderBy('sort')->orderBy('gb')->orderBy('id')->get();
    }

    public static function offered(Customer $c, $id): ?FupTopup
    {
        if (!is_numeric($id)) return null;
        return self::topups($c)->firstWhere('id', (int) $id);
    }

    /** null = boleh beli; selain itu alasan (Indonesia). Saldo kurang TIDAK dicek di sini (lihat purchase). */
    public static function canBuy(Customer $c, FupTopup $t): ?string
    {
        if (!self::enabled()) return 'Fitur FUP sedang tidak aktif.';
        if (!self::ready(self::conn($c))) return 'Fitur FUP belum siap (migration belum dijalankan).';
        if (!$t->is_active || (float) $t->gb <= 0) return 'Produk tambahan kuota ini sedang tidak tersedia.';
        if ($c->status !== 'active' || BoostNetwork::isIsolir($c)) return 'Layanan Anda sedang tidak aktif / diisolir.';
        $r = self::rule($c);
        if (!$r || !$r->hasQuota()) return 'Paket Anda tidak memiliki kuota FUP.';
        if ($t->package_id && (int) $t->package_id !== (int) $c->package_id) return 'Produk tambahan kuota ini bukan untuk paket Anda.';
        return null;
    }

    /**
     * Beli tambahan kuota dari saldo (1 transaksi DB), lalu langsung evaluasi ulang (lepas throttle bila
     * kini di bawah batas). Melempar FupException (saldo kurang → shortfall > 0).
     */
    public static function purchase(Customer $c, FupTopup $t, string $source = 'portal', ?int $userId = null): CustomerFupTopup
    {
        if ($reason = self::canBuy($c, $t)) throw new FupException($reason);
        $price = round(max(0, (float) $t->price), 2);
        if ($price > 0) {
            if (!Wallet::ready(self::conn($c))) throw new FupException('Fitur Saldo belum siap.');
            $bal = Wallet::balance($c);
            if ($bal + 0.001 < $price) throw FupException::insufficient($price - $bal);
        }
        return self::addExtra($c, (float) $t->gb, $price, $source, $userId, $t, null);
    }

    /** Admin: beri tambahan kuota gratis (tercatat). */
    public static function grant(Customer $c, float $gb, ?int $userId = null, ?string $note = null): CustomerFupTopup
    {
        if (!self::ready(self::conn($c))) throw new FupException('Fitur FUP belum siap (migration belum dijalankan).');
        if ($gb <= 0 || $gb > 100000) throw new FupException('Jumlah GB tidak valid.');
        $r = self::rule($c);
        if (!$r || !$r->hasQuota()) throw new FupException('Paket pelanggan tidak memiliki kuota FUP.');
        return self::addExtra($c, $gb, 0.0, 'admin', $userId, null, $note);
    }

    private static function addExtra(Customer $c, float $gb, float $price, string $source, ?int $userId, ?FupTopup $t, ?string $note): CustomerFupTopup
    {
        $conn = self::conn($c);
        $source = in_array($source, self::SOURCES, true) ? $source : 'portal';
        [$start, $end] = self::period($c);
        $expires = $end->copy();
        if ($t && (int) $t->days > 0) $expires = now()->addDays((int) $t->days)->min($end);

        $lock = Cache::lock("fup-topup:{$conn}:{$c->id}", 60);
        if (!$lock->get()) throw new FupException('Pembelian tambahan kuota sebelumnya masih diproses.');
        try {
            $row = DB::connection($conn)->transaction(function () use ($conn, $c, $gb, $price, $source, $userId, $t, $note, $start, $expires) {
                Customer::on($conn)->whereKey($c->id)->lockForUpdate()->first();
                $row = CustomerFupTopup::on($conn)->create([
                    'customer_id'  => $c->id,
                    'fup_topup_id' => $t?->id,
                    'name'         => $t?->name ?? 'Tambahan kuota (admin)',
                    'period_start' => $start->toDateString(),
                    'gb'           => round($gb, 2),
                    'price'        => $price,
                    'expires_at'   => $expires,
                    'source'       => $source,
                    'created_by'   => $userId,
                    'note'         => $note !== null ? mb_substr($note, 0, 255) : null,
                ]);
                if ($price > 0) {
                    try {
                        $tx = Wallet::debit($c, $price, 'fup', 'Tambahan kuota ' . ($t?->name ?? '') . ' (' . self::gbLabel($gb) . ')', $row, $userId);
                    } catch (\RuntimeException) {
                        throw FupException::insufficient($price - Wallet::balance($c));
                    }
                    $row->update(['wallet_transaction_id' => $tx->id]);
                }
                return $row;
            });
        } finally {
            $lock->release();
        }

        // Reset penanda notifikasi bila kini di bawah batas, lalu lepas throttle segera.
        $r = self::rule($c);
        $u = self::usage($c);
        if ($u && $r && !self::isOver($c, $r, $u)) {
            $limit = (int) self::limitBytes($c, $r);
            $upd = ['throttled_at' => null];
            if ($limit > 0 && $u->counted_bytes < $limit * self::warningPercent() / 100) $upd['warned_at'] = null;
            $u->update($upd);
        }
        try {
            self::evaluate(Customer::on($conn)->with(['package', 'mikrotikDevice'])->find($c->id) ?? $c);
        } catch (\Throwable $e) {
            Log::warning("[FUP] evaluasi setelah top-up cust={$c->id}: " . $e->getMessage());
        }

        $total = self::gbLabel((float) ($r?->quota_gb ?? 0) + self::extraGb($c));
        $cost = $price > 0 ? "\nBiaya: *" . self::rp($price) . '* (dipotong dari saldo)' : '';
        self::notifyCustomer($c, 'fup_topup', 'Tambahan kuota aktif',
            'Tambahan kuota ' . self::gbLabel($gb) . " aktif sampai {$expires->format('d/m/Y H:i')}. Total kuota periode ini {$total}.",
            "Halo {$c->name},\n\nTambahan kuota *" . self::gbLabel($gb) . "* sudah aktif sampai *{$expires->format('d/m/Y H:i')}*.\nTotal kuota periode ini: *{$total}*{$cost}\n\nKecepatan internet kembali normal selama kuota masih tersedia.\nTerima kasih."
        );
        return $row->fresh();
    }

    /** Admin: nolkan pemakaian periode berjalan lalu evaluasi ulang. */
    public static function resetUsage(Customer $c, ?int $userId = null): void
    {
        $u = self::usage($c, true);
        $u?->update(['counted_bytes' => 0, 'night_bytes' => 0, 'warned_at' => null, 'throttled_at' => null]);
        Log::info("[FUP] user={$userId} reset pemakaian cust={$c->id}");
        self::evaluate($c);
    }

    // ── Scheduler ────────────────────────────────────────────────────────────

    /**
     * Satu putaran untuk SEMUA perusahaan: sampel pemakaian (bila fitur aktif) lalu terapkan/lepas
     * throttle & kecepatan malam. Tetap berjalan saat saklar mati untuk mengembalikan yang masih terpasang.
     *
     * @return array{sampled:int,evaluated:int,applied:int,reverted:int,failed:int}
     */
    public static function run(?callable $log = null): array
    {
        $stats = ['sampled' => 0, 'evaluated' => 0, 'applied' => 0, 'reverted' => 0, 'failed' => 0];
        $on = self::enabled();
        foreach (self::connections() as $conn) {
            $rules = $on ? FupRule::on($conn)->where('is_active', true)->get()->keyBy('package_id') : collect();
            if ($on && $rules->isNotEmpty()) {
                try {
                    $stats['sampled'] += self::sample($conn, $rules, $log);
                } catch (\Throwable $e) {
                    Log::warning("[FUP] sampel {$conn}: " . $e->getMessage());
                    $log && $log("[{$conn}] ERROR sampel: " . $e->getMessage());
                }
            }

            // Kandidat: pelanggan paket ber-aturan (fitur aktif) + semua yang masih punya state terpasang.
            $ids = CustomerFupState::on($conn)->whereNotNull('applied')->pluck('customer_id')->all();
            $pkgIds = $rules->filter(fn (FupRule $r) => $r->hasQuota() || $r->hasNight())->keys()->all();
            $query = Customer::on($conn)->with(['package', 'mikrotikDevice'])
                ->where(function ($q) use ($ids, $pkgIds) {
                    $q->whereIn('id', $ids ?: [0]);
                    if ($pkgIds) $q->orWhere(fn ($w) => $w->whereIn('package_id', $pkgIds)->where('status', 'active'));
                });
            foreach ($query->lazyById(200) as $c) {
                $stats['evaluated']++;
                try {
                    $res = self::evaluate($c, $rules->get($c->package_id));
                    if (in_array($res, ['applied', 'switched'], true)) $stats['applied']++;
                    if ($res === 'reverted' || $res === 'yield') $stats['reverted']++;
                    if ($res === 'failed') $stats['failed']++;
                    if (!in_array($res, ['unchanged', 'none', 'skipped'], true)) $log && $log("[{$conn}] pelanggan #{$c->id}: {$res}");
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    Log::warning("[FUP] evaluasi {$conn} cust={$c->id}: " . $e->getMessage());
                    $log && $log("[{$conn}] ERROR pelanggan #{$c->id}: " . $e->getMessage());
                }
            }
        }
        return $stats;
    }

    /** Ambil counter radacct untuk pelanggan paket berkuota, tambahkan delta ke fup_usages. */
    private static function sample(string $conn, Collection $rules, ?callable $log): int
    {
        $metered = $rules->filter(fn (FupRule $r) => $r->hasQuota());
        if ($metered->isEmpty()) return 0;
        $source = self::source();
        if (!$source->available()) return 0;

        $done = 0;
        Customer::on($conn)->whereIn('package_id', $metered->keys()->all())
            ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
            ->chunkById(500, function ($chunk) use ($conn, $metered, $source, &$done) {
                $states = CustomerFupState::on($conn)->whereIn('customer_id', $chunk->pluck('id')->all())->get()->keyBy('customer_id');
                $oldest = $states->pluck('sampled_at')->filter()->min();
                $since = $oldest ? Carbon::parse($oldest)->subMinutes(15) : now()->subMinutes(15);
                if ($since->lt(now()->subDays(2))) $since = now()->subDays(2);

                $sessions = $source->sessions($chunk->pluck('pppoe_username')->all(), $since);
                if ($sessions === null) return; // sumber gagal → coba lagi putaran berikutnya (kursor utuh)

                $now = now();
                foreach ($chunk as $c) {
                    $rows = $sessions[mb_strtolower(trim((string) $c->pppoe_username))] ?? [];
                    self::sampleCustomer($conn, $c, $metered->get($c->package_id), $states->get($c->id), $rows, $now);
                    $done++;
                }
            });
        return $done;
    }

    private static function sampleCustomer(string $conn, Customer $c, FupRule $r, ?CustomerFupState $st, array $rows, Carbon $now): void
    {
        $first = !$st || $st->sampled_at === null || !is_array($st->cursor);
        $cursor = $first ? [] : $st->cursor;
        [$pStart] = self::period($c, $now);
        $delta = 0;
        $next = [];
        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') continue;
            $bytes = max(0, (int) ($row['bytes'] ?? 0));
            $next[$id] = $bytes;
            if ($first) {
                // Sampel pertama: sesi yang dimulai di periode berjalan dihitung penuh; sesi lebih lama jadi baseline.
                $started = !empty($row['started_at']) ? Carbon::parse($row['started_at']) : null;
                if ($started && $started->gte($pStart)) $delta += $bytes;
                continue;
            }
            $prev = $cursor[$id] ?? null;
            $delta += $prev === null ? $bytes : ($bytes >= (int) $prev ? $bytes - (int) $prev : $bytes);
        }

        if ($delta > 0) {
            $gapOk = $st?->sampled_at && $st->sampled_at->gte($now->copy()->subMinutes(self::GAP_MINUTES));
            $night = self::nightUncounted($r) && self::inNight($r, $now) && $gapOk;
            $u = self::usage($c, true);
            if ($u) {
                FupUsage::on($conn)->whereKey($u->id)->increment($night ? 'night_bytes' : 'counted_bytes', $delta);
                $u->refresh();
                if (!$night) self::checkThresholds($c, $r, $u);
            }
        }

        $data = ['cursor' => $next, 'sampled_at' => $now];
        if ($st) {
            $st->update($data);
        } else {
            try {
                CustomerFupState::on($conn)->create(['customer_id' => $c->id] + $data);
            } catch (\Illuminate\Database\QueryException) {
                CustomerFupState::on($conn)->where('customer_id', $c->id)->update(['cursor' => json_encode($next), 'sampled_at' => $now]);
            }
        }
    }

    /** Notifikasi 80% (sekali per periode) dan kuota habis (sekali sampai top-up). Klaim atomik. */
    private static function checkThresholds(Customer $c, FupRule $r, FupUsage $u): void
    {
        $limit = self::limitBytes($c, $r);
        if (!$limit) return;
        $conn = self::conn($c);
        $used = (int) $u->counted_bytes;
        if ($used >= $limit) {
            $claimed = FupUsage::on($conn)->whereKey($u->id)->whereNull('throttled_at')->update(['throttled_at' => now(), 'warned_at' => $u->warned_at ?? now()]);
            if ($claimed) {
                $speed = self::rateLabel($r->throttle_rate_down);
                [, $end] = self::period($c);
                self::notifyCustomer($c, 'fup_throttled', 'Kuota internet habis',
                    "Kuota periode ini sudah habis. Kecepatan menjadi {$speed} sampai " . $end->format('d/m/Y') . '. Beli tambahan kuota untuk kembali normal.',
                    "Halo {$c->name},\n\nKuota internet Anda periode ini (*" . self::gbLabel($limit / self::GB) . "*) sudah habis.\nKecepatan menjadi *{$speed}* sampai *" . $end->format('d/m/Y') . "*.\n\nBeli tambahan kuota dari aplikasi / portal pelanggan (bayar dengan saldo) agar kecepatan kembali normal.\nTerima kasih."
                );
            }
            return;
        }
        $pct = self::warningPercent();
        if ($used >= $limit * $pct / 100) {
            $claimed = FupUsage::on($conn)->whereKey($u->id)->whereNull('warned_at')->update(['warned_at' => now()]);
            if ($claimed) {
                $left = self::gbLabel(max(0, $limit - $used) / self::GB);
                self::notifyCustomer($c, 'fup_warning', "Kuota terpakai {$pct}%",
                    "Pemakaian internet Anda sudah {$pct}% dari kuota periode ini. Sisa {$left}.",
                    "Halo {$c->name},\n\nPemakaian internet Anda sudah mencapai *{$pct}%* dari kuota periode ini (sisa *{$left}*).\nSetelah kuota habis, kecepatan akan diturunkan. Tambahan kuota bisa dibeli dari aplikasi / portal pelanggan.\nTerima kasih."
                );
            }
        }
    }

    /**
     * Keputusan untuk satu pelanggan: ['kind' => null|'throttle'|'night'|'yield', 'rate' => string].
     * 'yield' = Speed Boost aktif → FUP melepas klaim tanpa menyentuh jaringan.
     */
    public static function desired(Customer $c, ?FupRule $r = null, bool $lookup = true): array
    {
        $none = ['kind' => null, 'rate' => ''];
        if (!self::enabled()) return $none;
        if ($lookup && $r === null) $r = self::rule($c);
        if (!$r || !$r->is_active || (int) $r->package_id !== (int) $c->package_id) return $none;
        if ($c->status !== 'active' || BoostNetwork::isIsolir($c)) return $none;
        if (self::boostRunning($c)) return ['kind' => 'yield', 'rate' => ''];

        $night = $r->hasNight() && self::inNight($r);
        $over = $r->hasQuota() && self::isOver($c, $r);
        if ($night && (!$over || $r->night_for_throttled)) return ['kind' => 'night', 'rate' => $r->nightRate()];
        if ($over) return ['kind' => 'throttle', 'rate' => $r->throttleRate()];
        return $none;
    }

    /**
     * Terapkan keputusan ke jaringan (idempoten). Hasil: none | unchanged | applied | switched | reverted |
     * yield | failed | skipped.
     */
    public static function evaluate(Customer $c, ?FupRule $rule = null): string
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return 'skipped';
        $lock = Cache::lock("fup-customer:{$conn}:{$c->id}", 120);
        if (!$lock->get()) return 'skipped';
        try {
            $c->loadMissing(['package', 'mikrotikDevice']);
            $want = self::desired($c, $rule);
            $st = CustomerFupState::on($conn)->where('customer_id', $c->id)->first();
            $applied = $st?->applied;

            if ($want['kind'] === 'yield') {
                if (!$applied) return 'none';
                // Speed Boost sudah menimpa kecepatan; revert Boost mengembalikan ke paket → cukup lepas klaim.
                self::clearState($st, 'Dilepas: Speed Boost aktif (dievaluasi ulang setelah boost selesai).');
                return 'yield';
            }

            if ($applied) {
                $samePkg = (int) $st->applied_package_id === (int) $c->package_id;
                if ($samePkg && $applied === $want['kind'] && $st->applied_rate === $want['rate']) {
                    $still = self::onConnection($conn, fn () => self::network()->stillApplied($c, (string) $st->network_mode, $st->network_target));
                    if ($still !== false) return 'unchanged';
                    // Diganti proses lain (sinkron admin, buka isolir, dll.) → pasang ulang di bawah.
                    self::clearState($st, 'Kecepatan FUP sempat diganti proses lain — dipasang ulang.');
                } elseif ($want['kind'] && $samePkg && $st->network_mode === self::onConnection($conn, fn () => self::network()->mode($c))) {
                    // Ganti jenis/kecepatan (mis. throttle → malam) langsung tanpa kembali ke paket dulu.
                    return self::applyKind($conn, $c, $st, $want, 'switched');
                } else {
                    $res = self::onConnection($conn, fn () => self::network()->revert($c, (string) $st->network_mode, $st->network_target));
                    if (!$res['ok']) {
                        $st->update(['error' => mb_substr('Revert gagal: ' . $res['message'], 0, 2000)]);
                        return 'failed';
                    }
                    self::clearState($st, $res['skipped'] ? $res['message'] : null);
                    if (!$want['kind']) return 'reverted';
                }
            }

            if (!$want['kind']) return 'none';
            return self::applyKind($conn, $c, $st, $want, 'applied');
        } finally {
            $lock->release();
        }
    }

    private static function applyKind(string $conn, Customer $c, ?CustomerFupState $st, array $want, string $okResult): string
    {
        // Cek ulang tepat sebelum menyentuh jaringan (boost bisa dibeli di sela evaluasi).
        if (self::boostRunning($c)) return 'skipped';
        $res = self::onConnection($conn, fn () => self::network()->apply($c, $want['kind'], $want['rate']));
        $st ??= CustomerFupState::on($conn)->firstOrCreate(['customer_id' => $c->id]);
        if (!$res['ok']) {
            $st->update(['error' => mb_substr('Gagal menerapkan: ' . $res['message'], 0, 2000)]);
            return 'failed';
        }
        $st->update([
            'applied'            => $want['kind'],
            'network_mode'       => $res['mode'],
            'network_target'     => $res['target'],
            'applied_rate'       => $want['rate'],
            'applied_package_id' => $c->package_id,
            'applied_at'         => now(),
            'error'              => null,
        ]);
        return $okResult;
    }

    private static function clearState(?CustomerFupState $st, ?string $note): void
    {
        $st?->update([
            'applied' => null, 'network_mode' => null, 'network_target' => null, 'applied_rate' => null,
            'applied_package_id' => null, 'applied_at' => null, 'error' => $note !== null ? mb_substr($note, 0, 2000) : null,
        ]);
    }

    /** Koneksi perusahaan yang terjangkau & sudah dimigrasi. */
    private static function connections(): array
    {
        $out = [];
        foreach (array_unique([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (self::ready($conn)) $out[] = $conn;
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** Service jaringan (MikrotikDevice, RadiusService, dll.) memakai koneksi default → samakan sementara. */
    private static function onConnection(string $conn, callable $fn)
    {
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            return $fn();
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────

    public static function notifyCustomer(Customer $c, string $type, string $title, string $body, string $waMessage): void
    {
        $conn = self::conn($c);
        $url = null;
        try {
            $url = Route::has('pelanggan.fup') ? route('pelanggan.fup')
                : (Route::has('pelanggan.dashboard') ? route('pelanggan.dashboard') : null);
        } catch (\Throwable) {}
        CustomerNotifier::send((int) $c->id, $type, $title, $body, $url, ['screen' => 'fup', 'id' => null], true, $conn);

        if (!setting('whatsapp_enabled') || (string) setting('fup_notify_wa', '1') !== '1' || app()->runningUnitTests()) return;
        $phone = (string) ($c->whatsapp ?: ($c->phone ?? ''));
        if ($phone === '') return;
        try {
            app(\App\Services\WhatsappService::class)->send($phone, $waMessage, null, 'fup');
        } catch (\Throwable $e) {
            Log::warning('[FUP] WA gagal: ' . $e->getMessage());
        }
    }

    // ── Format ───────────────────────────────────────────────────────────────

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    public static function kbpsLabel(int $kbps): string
    {
        if ($kbps <= 0) return '-';
        if ($kbps >= 1024) {
            $m = round($kbps / 1024, 1);
            return (fmod($m, 1.0) === 0.0 ? (string) (int) $m : str_replace('.', ',', (string) $m)) . ' Mbps';
        }
        return $kbps . ' Kbps';
    }

    /** "5M" → "5 Mbps" (format rate MikroTik); tak terbaca → teks apa adanya. */
    public static function rateLabel(?string $rate): string
    {
        $k = Boost::kbps($rate);
        return $k > 0 ? self::kbpsLabel($k) : (trim((string) $rate) ?: '-');
    }

    public static function packageSpeed(Customer $c): string
    {
        $c->loadMissing('package');
        return self::kbpsLabel((int) ($c->package?->speed_download ?? 0));
    }

    public static function gbLabel(float|int $gb): string
    {
        $gb = round((float) $gb, 2);
        return rtrim(rtrim(number_format($gb, 2, ',', '.'), '0'), ',') . ' GB';
    }
}

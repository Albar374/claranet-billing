<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\CustomerNotification;
use App\Models\SpeedBoost;
use App\Services\CompanyContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * SPEED BOOST — tambahan kecepatan SEMENTARA, dibayar dari Saldo (Wallet::debit type 'boost').
 * Saat habis (command boost:expire tiap menit) kecepatan kembali ke PAKET SAAT INI.
 * Saklar: setting boost_enabled (default '0'). Penerapan jaringan: App\Support\Features\BoostNetwork.
 *
 * API publik (dipakai portal/API/aplikasi — lihat BoostView):
 *   Boost::enabled(): bool
 *   Boost::ready(?string $conn = null): bool
 *   Boost::products(Customer $c): Collection<SpeedBoost>
 *   Boost::active(Customer $c): ?CustomerBoost
 *   Boost::canBuy(Customer $c, SpeedBoost $b, ?float $price = null): ?string     — null = boleh
 *   Boost::purchase(Customer $c, SpeedBoost $b, string $source = 'portal', ?int $userId = null, ?float $price = null): CustomerBoost
 *   Boost::revert(CustomerBoost $cb, string $reason = 'expired', bool $force = false): void
 *   Boost::expireDue(?callable $log = null): array
 *
 * Isolir: pelanggan isolir/nonaktif tidak bisa membeli; revert memakai compare-and-swap sehingga
 * tidak pernah membuka isolir (lihat BoostNetwork).
 */
final class Boost
{
    public static function enabled(): bool
    {
        return (string) setting('boost_enabled', '0') === '1';
    }

    public static function ready(?string $conn = null): bool
    {
        try {
            $s = Schema::connection($conn ?? DB::getDefaultConnection());
            return $s->hasTable('speed_boosts') && $s->hasTable('customer_boosts');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function network(): BoostNetwork
    {
        return app(BoostNetwork::class);
    }

    private static function conn(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    // ── Baca ─────────────────────────────────────────────────────────────────

    /** Produk aktif yang bisa diterapkan ke koneksi pelanggan & lebih cepat dari paketnya. */
    public static function products(Customer $c): Collection
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return collect();
        $c->loadMissing(['package', 'mikrotikDevice']);
        $net = self::network();
        $pkgDown = (int) ($c->package?->speed_download ?? 0); // Kbps

        return SpeedBoost::on($conn)->active()->orderBy('sort_order')->orderBy('price')->orderBy('id')->get()
            ->filter(function (SpeedBoost $b) use ($c, $net, $pkgDown) {
                if ($net->supportReason($c, $b) !== null) return false;
                $down = self::kbps($b->rate_limit_down);
                return !($pkgDown > 0 && $down > 0 && $down <= $pkgDown); // tidak lebih cepat dari paket → sembunyikan
            })->values();
    }

    /** Boost yang sedang berjalan (status aktif & belum lewat ends_at). */
    public static function active(Customer $c): ?CustomerBoost
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return null;
        return CustomerBoost::on($conn)->with('boost')->where('customer_id', $c->id)
            ->where('status', 'active')->where('ends_at', '>', now())
            ->latest('id')->first();
    }

    /** Record status 'active' (termasuk yang sudah lewat ends_at tapi belum di-revert cron). */
    private static function running(Customer $c): ?CustomerBoost
    {
        return CustomerBoost::on(self::conn($c))->where('customer_id', $c->id)->where('status', 'active')->latest('id')->first();
    }

    /**
     * null = boleh beli; selain itu alasan (Indonesia). $price = harga override (pemberian admin;
     * 0 = gratis), default harga produk.
     */
    public static function canBuy(Customer $c, SpeedBoost $b, ?float $price = null): ?string
    {
        $conn = self::conn($c);
        if (!self::enabled()) return 'Fitur Speed Boost sedang tidak aktif.';
        if (!self::ready($conn)) return 'Fitur Speed Boost belum siap (migration belum dijalankan).';
        if (!$b->is_active) return 'Produk Speed Boost ini sedang tidak tersedia.';
        if ($c->status !== 'active') return 'Speed Boost hanya untuk pelanggan berstatus aktif.';
        if (BoostNetwork::isIsolir($c)) return 'Layanan Anda sedang diisolir. Lunasi tagihan terlebih dahulu.';
        if ($c->reseller_id && (string) setting('boost_allow_reseller', '0') !== '1') {
            return 'Speed Boost belum tersedia untuk pelanggan mitra.';
        }
        if ($run = self::running($c)) {
            return 'Masih ada Speed Boost yang aktif' . ($run->ends_at ? ' sampai ' . $run->ends_at->format('d/m/Y H:i') : '') . '.';
        }

        $c->loadMissing(['package', 'mikrotikDevice']);
        if ($reason = self::network()->supportReason($c, $b)) return $reason;

        $price ??= (float) $b->price;
        if ($price > 0) {
            if (!class_exists(Wallet::class) || !Wallet::ready($conn)) return 'Fitur Saldo belum siap.';
            $bal = Wallet::balance($c);
            if ($bal + 0.001 < $price) {
                return 'Saldo tidak cukup. Saldo Anda ' . self::rp($bal) . ', harga boost ' . self::rp($price) . '.';
            }
        }
        return null;
    }

    // ── Beli / berikan ───────────────────────────────────────────────────────

    /**
     * Debit saldo + buat record (1 transaksi DB), lalu terapkan ke jaringan. Penerapan gagal →
     * saldo dikembalikan (Wallet::credit 'refund') & record berstatus 'failed' + error (TIDAK melempar).
     * Melempar RuntimeException bila canBuy menolak / saldo tidak cukup.
     */
    public static function purchase(Customer $c, SpeedBoost $b, string $source = 'portal', ?int $userId = null, ?float $price = null): CustomerBoost
    {
        $conn  = self::conn($c);
        $price = round(max(0, $price ?? (float) $b->price), 2);
        $source = in_array($source, ['portal', 'app', 'admin'], true) ? $source : 'portal';

        if ($reason = self::canBuy($c, $b, $price)) throw new \RuntimeException($reason);

        // Kunci terpisah dari kunci tampilan (BoostView memakai "boost-buy:*").
        $lock = Cache::lock("boost-purchase:{$conn}:{$c->id}", 60);
        if (!$lock->get()) throw new \RuntimeException('Pembelian Speed Boost sebelumnya masih diproses.');

        try {
            $cb = DB::connection($conn)->transaction(function () use ($conn, $c, $b, $price, $source, $userId) {
                // Kunci baris pelanggan supaya dua pembelian paralel tidak sama-sama lolos.
                Customer::on($conn)->whereKey($c->id)->lockForUpdate()->first();
                if (CustomerBoost::on($conn)->where('customer_id', $c->id)->where('status', 'active')->exists()) {
                    throw new \RuntimeException('Masih ada Speed Boost yang aktif.');
                }
                $now = now();
                $cb = CustomerBoost::on($conn)->create([
                    'customer_id'    => $c->id,
                    'speed_boost_id' => $b->id,
                    'status'         => 'active',
                    'starts_at'      => $now,
                    'ends_at'        => $now->copy()->addHours(max(1, (int) $b->duration_hours)),
                    'price'          => $price,
                    'source'         => $source,
                    'created_by'     => $userId,
                ]);
                if ($price > 0) {
                    $tx = Wallet::debit($c, $price, 'boost', 'Speed Boost ' . $b->name . ' (' . self::durationLabel((int) $b->duration_hours) . ')', $cb, $userId);
                    $cb->update(['wallet_transaction_id' => $tx->id]);
                }
                return $cb;
            });

            // Service jaringan (MikrotikDevice::where, dll.) memakai koneksi default → samakan.
            $original = DB::getDefaultConnection();
            try {
                DB::setDefaultConnection($conn);
                $res = self::network()->apply($c, $b);
            } finally {
                DB::setDefaultConnection($original);
            }
            if (!$res['ok']) {
                $err = $res['message'];
                if ($cb->wallet_transaction_id && $price > 0) {
                    try {
                        Wallet::credit($c, $price, 'refund', 'Refund Speed Boost ' . $b->name . ' (gagal diterapkan)', $cb, $userId);
                    } catch (\Throwable $e) {
                        $err .= ' | REFUND GAGAL: ' . $e->getMessage();
                        Log::error("[Boost] refund gagal cb={$cb->id}: " . $e->getMessage());
                    }
                }
                $cb->update(['status' => 'failed', 'error' => mb_substr($err, 0, 2000), 'reverted_at' => now(),
                    'network_mode' => $res['mode'] ?: null]);
                Log::warning("[Boost] gagal diterapkan cb={$cb->id} cust={$c->id}: {$err}");
                return $cb->fresh(['boost']);
            }

            $cb->update(['network_mode' => $res['mode'], 'network_target' => $res['target'], 'error' => null]);
        } finally {
            $lock->release();
        }

        $cb = $cb->fresh(['boost']);
        $end = $cb->ends_at?->format('d/m/Y H:i');
        $speed = self::speedLabel($b);
        $extra = $price > 0 ? "\nBiaya: *" . self::rp($price) . '* (dipotong dari saldo)' : "\nBoost ini diberikan *gratis*.";
        self::notifyCustomer($c,
            "Halo {$c->name},\n\n*Speed Boost {$b->name}* sudah aktif.\nKecepatan: *{$speed}*\nBerlaku sampai: *{$end}*{$extra}\n\nJika internet belum terasa lebih cepat, matikan lalu nyalakan modem Anda.\nTerima kasih.",
            'Speed Boost aktif',
            "Speed Boost {$b->name} ({$speed}) aktif sampai {$end}.",
            'boost_started', (int) $cb->id
        );
        return $cb;
    }

    // ── Kembalikan ke paket ──────────────────────────────────────────────────

    /**
     * Kembalikan kecepatan ke PAKET SAAT INI lalu tutup record.
     * $reason: 'expired' (waktu habis → status expired) | lainnya, mis. 'cancelled'/'admin' (→ cancelled).
     * Gagal di jaringan → melempar RuntimeException; record tetap aktif (error dicatat, tampil merah di
     * halaman admin) dan dicoba lagi tiap menit oleh boost:expire — kecuali $force = true (admin "paksa"):
     * record ditutup tanpa revert jaringan & error dicatat untuk dicek manual.
     */
    public static function revert(CustomerBoost $cb, string $reason = 'expired', bool $force = false): void
    {
        $conn = $cb->getConnectionName() ?: DB::getDefaultConnection();
        $lock = Cache::lock("boost-revert:{$conn}:{$cb->id}", 120);
        if (!$lock->get()) throw new \RuntimeException('Boost sedang diproses.');

        $original = DB::getDefaultConnection();
        try {
            // Service jaringan (MikrotikDevice::find, dll.) memakai koneksi default → samakan.
            DB::setDefaultConnection($conn);
            $cb = CustomerBoost::on($conn)->with('boost')->find($cb->id);
            if (!$cb || $cb->status !== 'active') return;

            $status = $reason === 'expired' ? 'expired' : 'cancelled';
            $c = Customer::on($conn)->with(['package', 'mikrotikDevice'])->find($cb->customer_id);

            $msg = null;
            if ($c && $cb->network_mode) {
                $res = self::network()->revert($c, $cb);
                if (!$res['ok']) {
                    if (!$force) {
                        $cb->update(['error' => mb_substr('Revert gagal: ' . $res['message'], 0, 2000)]);
                        throw new \RuntimeException('Gagal mengembalikan kecepatan: ' . $res['message']);
                    }
                    $msg = 'Ditutup tanpa revert jaringan (periksa manual): ' . $res['message'];
                    Log::error("[Boost] revert dipaksa cb={$cb->id}: " . $res['message']);
                } elseif ($res['skipped']) {
                    $msg = $res['message'];
                }
            }

            $cb->update(['status' => $status, 'reverted_at' => now(), 'error' => $msg !== null ? mb_substr($msg, 0, 2000) : null]);
        } finally {
            DB::setDefaultConnection($original);
            $lock->release();
        }

        if ($c ?? null) {
            $name = $cb->boost?->name ?? 'Speed Boost';
            $pkg  = $c->package?->name;
            $body = $status === 'expired' ? "Masa Speed Boost {$name} telah berakhir." : "Speed Boost {$name} telah dihentikan.";
            // Pelanggan yang sedang isolir/nonaktif: jangan sebut "kembali ke paket" (layanannya tetap terisolir).
            $back = BoostNetwork::isIsolir($c) ? '' : 'Kecepatan internet Anda kembali ke paket' . ($pkg ? " *{$pkg}*" : '') . '.';
            self::notifyCustomer($c,
                "Halo {$c->name},\n\n{$body}" . ($back ? "\n{$back}" : '') . "\n\nIngin cepat lagi? Beli Speed Boost kapan saja dari aplikasi / portal pelanggan.\nTerima kasih.",
                $status === 'expired' ? 'Speed Boost berakhir' : 'Speed Boost dihentikan',
                trim($body . ' ' . str_replace('*', '', $back)),
                'boost_ended', (int) $cb->id
            );
        }
    }

    /**
     * Revert semua boost aktif yang ends_at-nya sudah lewat, di SEMUA perusahaan (A & B).
     * Tetap berjalan walau saklar fitur dimatikan (boost yang sudah jalan wajib dikembalikan).
     *
     * @return array{checked:int,reverted:int,failed:int,items:array}
     */
    public static function expireDue(?callable $log = null): array
    {
        $stats = ['checked' => 0, 'reverted' => 0, 'failed' => 0, 'items' => []];
        $original = DB::getDefaultConnection();

        foreach (array_unique([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (!self::ready($conn)) continue;
            } catch (\Throwable) {
                continue;
            }

            $due = CustomerBoost::on($conn)->where('status', 'active')->where('ends_at', '<=', now())
                ->orderBy('ends_at')->limit(200)->get();
            foreach ($due as $cb) {
                $stats['checked']++;
                $row = ['conn' => $conn, 'id' => $cb->id, 'customer_id' => $cb->customer_id];
                try {
                    self::revert($cb, 'expired');
                    $stats['reverted']++;
                    $row['result'] = 'expired';
                    $log && $log("[{$conn}] boost #{$cb->id} cust={$cb->customer_id} dikembalikan ke paket");
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    $row['result'] = 'gagal: ' . $e->getMessage();
                    Log::warning("[Boost] expire #{$cb->id}: " . $e->getMessage());
                    $log && $log("[{$conn}] ERROR boost #{$cb->id}: " . $e->getMessage());
                }
                $stats['items'][] = $row;
            }
        }
        DB::setDefaultConnection($original);
        return $stats;
    }

    // ── Notifikasi (pola Wallet::notifyCustomer) ────────────────────────────

    /** $type: boost_started | boost_ended (lainnya → 'boost'); $boostId = id customer_boosts (target aplikasi). */
    public static function notifyCustomer(Customer $c, string $waMessage, string $title, string $body, string $type = 'boost', ?int $boostId = null): void
    {
        $conn = self::conn($c);
        $url = Route::has('pelanggan.boost') ? route('pelanggan.boost')
            : (Route::has('pelanggan.dashboard') ? route('pelanggan.dashboard') : null);
        // Lonceng portal + feed aplikasi + push FCM (sekali) lewat CustomerNotifier.
        CustomerNotifier::send((int) $c->id, $type, $title, $body, $url, ['screen' => 'boost', 'id' => $boostId], true, $conn);

        if (!setting('whatsapp_enabled') || (string) setting('boost_notify_wa', '1') !== '1' || app()->runningUnitTests()) return;
        $phone = (string) ($c->whatsapp ?: ($c->phone ?? ''));
        if ($phone === '') return;
        try {
            app(\App\Services\WhatsappService::class)->send($phone, $waMessage, null, 'boost');
        } catch (\Throwable $e) {
            Log::warning('[Boost] WA gagal: ' . $e->getMessage());
        }
    }

    // ── Format ───────────────────────────────────────────────────────────────

    public static function rp(float|int|string|null $v): string
    {
        return Wallet::rp($v);
    }

    /** "50M" → 51200, "512k" → 512, "1G" → 1048576, angka polos dianggap bps. 0 = tak terbaca. */
    public static function kbps(?string $rate): int
    {
        if (!preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*([kKmMgG])?\s*$/', (string) $rate, $m)) return 0;
        $n = (float) str_replace(',', '.', $m[1]);
        return (int) round(match (strtolower($m[2] ?? '')) {
            'k' => $n, 'm' => $n * 1024, 'g' => $n * 1024 * 1024, default => $n / 1000,
        });
    }

    public static function speedLabel(SpeedBoost $b): string
    {
        $fmt = fn ($r) => preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*([kKmMgG])\s*$/', (string) $r, $m)
            ? $m[1] . ' ' . ['k' => 'Kbps', 'm' => 'Mbps', 'g' => 'Gbps'][strtolower($m[2])] : trim((string) $r);
        $down = $fmt($b->rate_limit_down);
        $up   = $fmt($b->rate_limit_up);
        if ($down !== '' && $up !== '' && $down !== $up) return "{$down} ↓ / {$up} ↑";
        return $down !== '' ? $down : ($up !== '' ? $up : ($b->mikrotik_profile ?: '-'));
    }

    public static function durationLabel(int $hours): string
    {
        if ($hours <= 0) return '-';
        return $hours % 24 === 0 ? ($hours / 24) . ' hari' : $hours . ' jam';
    }
}

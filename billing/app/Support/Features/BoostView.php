<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\SpeedBoost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SPEED BOOST — sisi tampilan (portal web, API aplikasi pelanggan, modul native staf, badge admin).
 * Logika bisnis tetap di App\Support\Features\Boost; kelas ini hanya guard + format + pembelian
 * dengan kunci anti dobel-klik. Semua method aman dipanggil saat fitur mati / tabel belum ada.
 */
final class BoostView
{
    public const STATUS_LABEL = [
        'active'    => 'Aktif',
        'expired'   => 'Selesai',
        'cancelled' => 'Dihentikan',
        'failed'    => 'Gagal',
    ];

    public const STATUS_TONE = [
        'active'    => 'success',
        'expired'   => 'neutral',
        'cancelled' => 'warning',
        'failed'    => 'danger',
    ];

    /** Kelas backend ada, tabel ada (koneksi aktif). Tidak melihat saklar. */
    public static function ready(?string $conn = null): bool
    {
        try {
            return class_exists(Boost::class) && Boost::ready($conn);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Saklar `boost_enabled` nyala DAN tabel siap — syarat tampil di portal/aplikasi pelanggan. */
    public static function available(?string $conn = null): bool
    {
        try {
            return self::ready($conn) && Boost::enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Boost aktif pelanggan (null bila fitur belum siap / error). */
    public static function activeFor(Customer $c): ?CustomerBoost
    {
        if (!self::ready($c->getConnectionName())) return null;
        try {
            return Boost::active($c)?->loadMissing('boost');
        } catch (\Throwable $e) {
            Log::warning('Boost active gagal: ' . $e->getMessage());
            return null;
        }
    }

    public static function balance(Customer $c): float
    {
        try {
            return class_exists(Wallet::class) && Wallet::ready($c->getConnectionName()) ? Wallet::balance($c) : 0.0;
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /** Produk dengan id tsb HANYA bila memang ditawarkan ke pelanggan ini (Boost::products). */
    public static function offered(Customer $c, int|string $id): ?SpeedBoost
    {
        if (!ctype_digit((string) $id)) return null;
        return Boost::products($c)->first(fn ($b) => (int) $b->id === (int) $id);
    }

    /**
     * Beli boost: canBuy → purchase (debit saldo + terapkan ke jaringan; gagal → refund di Boost).
     * @return array{0: bool, 1: string, 2: ?CustomerBoost} [berhasil, pesan Indonesia, record]
     */
    public static function buy(Customer $c, SpeedBoost $b, string $source, ?int $userId = null): array
    {
        if ($reason = Boost::canBuy($c, $b)) return [false, $reason, null];

        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        $lock = Cache::lock("boost-buy:{$conn}:{$c->id}", 30);
        if (!$lock->get()) return [false, 'Pembelian sebelumnya masih diproses. Coba lagi sebentar.', null];

        try {
            $cb = Boost::purchase($c, $b, $source, $userId);
        } catch (\Throwable $e) {
            Log::warning("Boost purchase gagal (customer {$c->id}, boost {$b->id}): " . $e->getMessage());
            // Pesan RuntimeException dari Boost (saldo kurang, boost aktif, dll.) aman ditampilkan;
            // error DB (PDOException juga RuntimeException) tidak boleh bocor ke pelanggan.
            $safe = ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException) && !$e instanceof \PDOException;
            return [false, $safe ? $e->getMessage() : 'Pembelian boost gagal. Silakan coba lagi.', null];
        } finally {
            $lock->release();
        }

        if ($cb->status !== 'active') {
            // Detail teknis ($cb->error) hanya untuk admin — pelanggan cukup pesan umum.
            return [false, 'Boost gagal diterapkan ke jaringan, saldo sudah dikembalikan. Silakan coba lagi nanti atau hubungi admin.', $cb];
        }

        $end = self::date($cb->ends_at);
        return [true, "Speed Boost {$b->name} aktif" . ($end ? ' sampai ' . $end->format('d/m/Y H:i') : '')
            . '. Saldo terpotong ' . self::rp((float) $cb->price) . '.', $cb];
    }

    // ── Format ───────────────────────────────────────────────────────────────

    public static function rp(float $n): string
    {
        return Boost::rp($n);
    }

    /** Label kecepatan produk (Boost::speedLabel): "50 Mbps" / "50 Mbps ↓ / 10 Mbps ↑". Null-safe. */
    public static function speedLabel(?SpeedBoost $b): string
    {
        return $b ? Boost::speedLabel($b) : '-';
    }

    /** 24 → "1 hari", 168 → "7 hari", 6 → "6 jam" (Boost::durationLabel). */
    public static function durationLabel(int|string|null $hours): string
    {
        return Boost::durationLabel((int) $hours);
    }

    /** Sisa waktu manusiawi: "2 hari 3 jam", "45 menit". */
    public static function remainingLabel(?CustomerBoost $cb): string
    {
        $end = self::date($cb?->ends_at);
        if (!$end || $end->isPast()) return '0 menit';
        $s = now()->diffInSeconds($end, true);
        $d = intdiv((int) $s, 86400); $h = intdiv((int) $s % 86400, 3600); $m = intdiv((int) $s % 3600, 60);
        $parts = array_filter([$d ? "{$d} hari" : null, $h ? "{$h} jam" : null, (!$d && $m) ? "{$m} menit" : null]);
        return $parts ? implode(' ', $parts) : 'kurang dari 1 menit';
    }

    public static function date(mixed $v): ?Carbon
    {
        if ($v === null || $v === '') return null;
        try {
            return $v instanceof \DateTimeInterface ? Carbon::instance($v) : Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }
    }

    /** JSON produk untuk aplikasi pelanggan. $reason = hasil canBuy (null = boleh beli). */
    public static function product(SpeedBoost $b, ?string $reason = null): array
    {
        return [
            'id'              => $b->id,
            'name'            => $b->name,
            'description'     => $b->description,
            'rate_limit_up'   => $b->rate_limit_up,
            'rate_limit_down' => $b->rate_limit_down,
            'speed_label'     => self::speedLabel($b),
            'duration_hours'  => (int) $b->duration_hours,
            'duration_label'  => self::durationLabel($b->duration_hours),
            'price'           => (float) $b->price,
            'price_label'     => self::rp((float) $b->price),
            'can_buy'         => $reason === null,
            'reason'          => $reason,
        ];
    }

    /** JSON record boost pelanggan (aktif / riwayat). */
    public static function record(CustomerBoost $cb): array
    {
        $b     = $cb->boost;
        $start = self::date($cb->starts_at);
        $end   = self::date($cb->ends_at);
        $live  = $cb->status === 'active' && $end && $end->isFuture();

        return [
            'id'                => $cb->id,
            'speed_boost_id'    => $cb->speed_boost_id,
            'name'              => $b?->name ?? 'Speed Boost',
            'speed_label'       => self::speedLabel($b),
            'rate_limit_up'     => $b?->rate_limit_up,
            'rate_limit_down'   => $b?->rate_limit_down,
            'status'            => $cb->status,
            'status_label'      => self::STATUS_LABEL[$cb->status] ?? ucfirst((string) $cb->status),
            'price'             => (float) $cb->price,
            'price_label'       => self::rp((float) $cb->price),
            'source'            => $cb->source,
            'starts_at'         => $start?->toIso8601String(),
            'ends_at'           => $end?->toIso8601String(),
            'remaining_seconds' => $live ? (int) now()->diffInSeconds($end, true) : 0,
            'remaining_label'   => $live ? self::remainingLabel($cb) : null,
            'created_at'        => $cb->created_at?->toIso8601String(),
        ];
    }
}

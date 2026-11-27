<?php

namespace App\Support\Features\Prepaid;

use App\Models\Customer;
use App\Models\Package;
use App\Models\PrepaidPeriod;
use App\Models\PrepaidProduct;
use App\Services\CompanyContext;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Wallet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * PAKET PRABAYAR — pelanggan ber-billing_type 'prepaid' membeli masa aktif (1/7/30 hari, dst.) dari
 * Saldo (Wallet::debit type 'prepaid'). Layanan aktif sampai expires_at; setelah lewat, command
 * prepaid:expire (tiap 5 menit) mengisolir lewat jalur isolir existing (PrepaidNetwork). Membeli lagi
 * → buka isolir. Pelanggan prabayar TIDAK dibuatkan invoice bulanan (InvoiceService::bulkGenerate) dan
 * tidak dibuka isolirnya oleh reaktivasi tagihan (InvoiceService::reactivateIfCleared) selama tidak
 * punya masa aktif. Pelanggan pascabayar (default) tidak terpengaruh sama sekali.
 *
 * Saklar: setting prepaid_enabled (default '0'), prepaid_notify_wa (default '1'). Group setting 'prepaid'.
 * Notifikasi pelanggan: prepaid_activated, prepaid_expiring (H-1, sekali), prepaid_expired —
 * target {"screen":"prepaid","id":null}.
 *
 * Produk dengan package_id hanya ditawarkan ke pelanggan berpaket itu; package_id null = untuk semua paket.
 * Kecepatan yang berlaku = paket pelanggan (pembelian tidak mengubah paket/profil jaringan).
 */
final class Prepaid
{
    public const SOURCES = ['portal', 'app', 'admin'];
    /** Status pelanggan yang di-OFF-kan admin — tidak bisa beli & tidak dibuka isolirnya otomatis. */
    public const OFF_STATUSES = ['suspended', 'temporarily_off', 'off_sementara', 'inactive'];

    /** @var array<string,bool> hanya hasil true yang di-cache (tabel dibuat → langsung terdeteksi) */
    private static array $ready = [];

    // ── Saklar & kesiapan ───────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) setting('prepaid_enabled', '0') === '1';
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
            $ok = $s->hasTable('prepaid_products') && $s->hasTable('prepaid_periods') && $s->hasColumn('customers', 'billing_type');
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

    public static function network(): PrepaidNetwork
    {
        return app(PrepaidNetwork::class);
    }

    public static function conn(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    public static function isPrepaid(Customer $c): bool
    {
        $attrs = $c->getAttributes();
        if (array_key_exists('billing_type', $attrs)) return $attrs['billing_type'] === 'prepaid';
        if (!$c->exists || !self::ready(self::conn($c))) return false;
        try {
            return DB::connection(self::conn($c))->table('customers')->where('id', $c->id)->value('billing_type') === 'prepaid';
        } catch (\Throwable) {
            return false;
        }
    }

    /** Ubah tipe tagihan pelanggan (query builder: tanpa observer RADIUS/MikroTik). */
    public static function setBillingType(Customer $c, string $type): void
    {
        $type = $type === 'prepaid' ? 'prepaid' : 'postpaid';
        DB::connection(self::conn($c))->table('customers')->where('id', $c->id)
            ->update(['billing_type' => $type, 'updated_at' => now()]);
        $c->setAttribute('billing_type', $type);
        $c->syncOriginalAttribute('billing_type');
    }

    // ── Hook untuk InvoiceService (gerbang minimal, aman bila fitur mati) ───

    /** true = pelanggan dikecualikan dari invoice bulanan (dipakai bulkGenerate pada koneksi default). */
    public static function excludeFromMonthlyInvoices(?string $conn = null): bool
    {
        return self::available($conn);
    }

    /** true = jangan buka isolir otomatis (pelanggan prabayar tanpa masa aktif). Tidak pernah melempar. */
    public static function blocksReactivation(Customer $c): bool
    {
        try {
            if (!self::available(self::conn($c)) || !self::isPrepaid($c)) return false;
            return self::active($c) === null;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * true = jangan isolir otomatis karena tunggakan invoice (pascabayar lama): pelanggan prabayar yang
     * masa aktifnya masih berjalan sudah membayar layanannya. Invoice lama tetap tercatat & bisa ditagih.
     * Tidak pernah melempar; fitur mati → false (perilaku lama).
     */
    public static function shieldsFromArrears(Customer $c): bool
    {
        try {
            if (!self::available(self::conn($c)) || !self::isPrepaid($c)) return false;
            return self::active($c) !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Jumlah & total invoice belum lunas pelanggan (untuk peringatan saat ubah ke prabayar). */
    public static function outstandingInvoices(Customer $c): array
    {
        try {
            $q = DB::connection(self::conn($c))->table('invoices')->where('customer_id', $c->id)
                ->whereIn('status', ['unpaid', 'overdue']);
            $count = (clone $q)->count();
            $sum = (float) (clone $q)->selectRaw('COALESCE(SUM(total_amount - COALESCE(paid_amount, 0)), 0) as s')->value('s');
            return ['count' => $count, 'amount' => max(0.0, $sum)];
        } catch (\Throwable) {
            return ['count' => 0, 'amount' => 0.0];
        }
    }

    // ── Baca ─────────────────────────────────────────────────────────────────

    /** Produk aktif yang ditawarkan ke pelanggan (umum + khusus paketnya). */
    public static function products(Customer $c): Collection
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return collect();
        return PrepaidProduct::on($conn)->with('package')->active()
            ->where(fn ($q) => $q->whereNull('package_id')->orWhere('package_id', (int) $c->package_id))
            ->orderBy('sort')->orderBy('days')->orderBy('id')->get();
    }

    public static function offered(Customer $c, $id): ?PrepaidProduct
    {
        if (!is_numeric($id)) return null;
        return self::products($c)->firstWhere('id', (int) $id);
    }

    /** Masa aktif terakhir (expires_at terjauh) yang masih berjalan; null = tidak aktif. */
    public static function active(Customer $c): ?PrepaidPeriod
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return null;
        return PrepaidPeriod::on($conn)->where('customer_id', $c->id)->where('status', 'active')
            ->where('expires_at', '>', now())->orderByDesc('expires_at')->orderByDesc('id')->first();
    }

    /** Ringkasan masa aktif untuk API/portal (kontrak C3 "active"); null bila tidak aktif. */
    public static function activeSummary(Customer $c): ?array
    {
        $last = self::active($c);
        if (!$last) return null;
        $first = PrepaidPeriod::on(self::conn($c))->where('customer_id', $c->id)->where('status', 'active')
            ->where('expires_at', '>', now())->orderBy('started_at')->orderBy('id')->first() ?? $last;
        $c->loadMissing('package');
        $product = $last->product_id ? PrepaidProduct::on(self::conn($c))->with('package')->find($last->product_id) : null;

        return [
            'product_name' => (string) ($last->product_name ?: ($product?->name ?? 'Masa aktif')),
            'speed'        => self::speedLabel($product, $c),
            'started_at'   => self::iso($first->started_at),
            'expires_at'   => self::iso($last->expires_at),
            'days_left'    => self::daysLeft($last->expires_at),
        ];
    }

    /** Format produk untuk API (kontrak C3 "products[]"). */
    public static function productArray(PrepaidProduct $p, Customer $c): array
    {
        return [
            'id'    => (int) $p->id,
            'name'  => (string) $p->name,
            'speed' => self::speedLabel($p, $c),
            'days'  => (int) $p->days,
            'price' => (int) round((float) $p->price),
        ];
    }

    /** Kecepatan: paket produk bila diikat ke paket, selain itu paket pelanggan. */
    public static function speedLabel(?PrepaidProduct $p, ?Customer $c = null): string
    {
        $pkg = $p?->package_id ? $p->package : null;
        $pkg ??= $c?->package;
        return $pkg ? self::packageSpeed($pkg) : '-';
    }

    /** speed_download (Kbps) → "20 Mbps" / "512 Kbps"; fallback speed_limit / '-'. */
    public static function packageSpeed(Package $pkg): string
    {
        $dl = (int) $pkg->speed_download;
        if ($dl > 0) {
            if ($dl >= 1024) {
                $m = round($dl / 1024, 1);
                return (fmod($m, 1.0) == 0.0 ? (string) (int) $m : str_replace('.', ',', (string) $m)) . ' Mbps';
            }
            return $dl . ' Kbps';
        }
        $lim = trim((string) ($pkg->speed_limit ?? ''));
        return $lim !== '' ? $lim : '-';
    }

    public static function daysLeft($expiresAt): int
    {
        if (!$expiresAt) return 0;
        $secs = Carbon::parse($expiresAt)->getTimestamp() - now()->getTimestamp();
        return $secs > 0 ? (int) ceil($secs / 86400) : 0;
    }

    // ── Beli / berikan ───────────────────────────────────────────────────────

    /** null = boleh beli; selain itu alasan (Indonesia). Saldo dicek terpisah (shortfall). */
    public static function canBuy(Customer $c, PrepaidProduct $p): ?string
    {
        $conn = self::conn($c);
        if (!self::enabled()) return 'Fitur Paket Prabayar sedang tidak aktif.';
        if (!self::ready($conn)) return 'Fitur Paket Prabayar belum siap (migration belum dijalankan).';
        if (!self::isPrepaid($c)) return 'Akun Anda bukan pelanggan prabayar.';
        if ($c->status !== 'active') return 'Paket prabayar hanya untuk pelanggan berstatus aktif.';
        if (!$p->is_active) return 'Paket prabayar ini sedang tidak tersedia.';
        if ($p->package_id && (int) $p->package_id !== (int) $c->package_id) return 'Paket prabayar ini tidak tersedia untuk paket Anda.';
        if ((int) $p->days < 1) return 'Paket prabayar ini belum diatur masa aktifnya.';
        if ((float) $p->price > 0 && (!class_exists(Wallet::class) || !Wallet::ready($conn))) return 'Fitur Saldo belum siap.';
        return null;
    }

    /**
     * Beli dari saldo (portal/app). Melempar PrepaidException (shortfall > 0 bila saldo kurang).
     */
    public static function purchase(Customer $c, PrepaidProduct $p, string $source = 'portal', ?int $userId = null): PrepaidPeriod
    {
        if ($reason = self::canBuy($c, $p)) throw new PrepaidException($reason);
        $price = round(max(0, (float) $p->price), 2);
        if ($price > 0) {
            $bal = Wallet::balance($c);
            if ($bal + 0.001 < $price) throw PrepaidException::insufficient($price - $bal);
        }
        $note = 'Paket Prabayar ' . $p->name . ' (' . (int) $p->days . ' hari)';
        return self::activate($c, $p, (int) $p->days, $price, $source, $userId, null, $note);
    }

    /**
     * Tambah masa aktif oleh admin (gratis, tercatat source=admin + created_by + catatan).
     * Pelanggan wajib prabayar; tidak menuntut saklar fitur aktif (admin tetap bisa menyiapkan).
     */
    public static function grant(Customer $c, int $days, ?int $userId = null, ?string $note = null, ?PrepaidProduct $p = null): PrepaidPeriod
    {
        if (!self::ready(self::conn($c))) throw new PrepaidException('Fitur Paket Prabayar belum siap (migration belum dijalankan).');
        if (!self::isPrepaid($c)) throw new PrepaidException('Pelanggan ini bukan pelanggan prabayar.');
        if ($days < 1 || $days > 3660) throw new PrepaidException('Jumlah hari tidak valid.');
        Log::info("[Prepaid] admin user={$userId} tambah {$days} hari cust={$c->id}" . ($note ? " ({$note})" : ''));
        return self::activate($c, $p, $days, 0.0, 'admin', $userId, $note, null);
    }

    private static function activate(Customer $c, ?PrepaidProduct $p, int $days, float $price, string $source, ?int $userId, ?string $note, ?string $walletNote): PrepaidPeriod
    {
        $conn = self::conn($c);
        $source = in_array($source, self::SOURCES, true) ? $source : 'portal';

        $lock = Cache::lock("prepaid-customer:{$conn}:{$c->id}", 60);
        if (!$lock->get()) throw new PrepaidException('Pembelian paket prabayar sebelumnya masih diproses.');

        try {
            $period = DB::connection($conn)->transaction(function () use ($conn, $c, $p, $days, $price, $source, $userId, $note, $walletNote) {
                // Kunci baris pelanggan supaya dua pembelian paralel tidak sama-sama menyambung dari expiry lama.
                Customer::on($conn)->whereKey($c->id)->lockForUpdate()->first();
                $now = now();
                $last = PrepaidPeriod::on($conn)->where('customer_id', $c->id)->where('status', 'active')
                    ->where('expires_at', '>', $now)->max('expires_at');
                $start = $last ? Carbon::parse($last) : $now->copy();

                $period = PrepaidPeriod::on($conn)->create([
                    'customer_id'  => $c->id,
                    'product_id'   => $p?->id,
                    'product_name' => $p?->name ?? 'Tambah masa aktif (admin)',
                    'days'         => $days,
                    'price'        => $price,
                    'started_at'   => $start,
                    'expires_at'   => $start->copy()->addDays($days),
                    'status'       => 'active',
                    'source'       => $source,
                    'created_by'   => $userId,
                    'note'         => $note !== null ? mb_substr($note, 0, 255) : null,
                ]);
                if ($price > 0) {
                    try {
                        $tx = Wallet::debit($c, $price, 'prepaid', $walletNote, $period, $userId);
                    } catch (\RuntimeException $e) {
                        throw PrepaidException::insufficient($price - Wallet::balance($c));
                    }
                    $period->update(['wallet_transaction_id' => $tx->id]);
                }
                return $period;
            });
        } finally {
            $lock->release();
        }

        // Buka isolir (di luar transaksi: panggilan jaringan) bila pelanggan sedang terisolir.
        $fresh = Customer::on($conn)->with(['package', 'mikrotikDevice'])->find($c->id) ?? $c;
        if ($fresh->service_status === 'isolir' && !in_array($fresh->status, self::OFF_STATUSES, true)) {
            $done = DB::connection($conn)->table('customers')->where('id', $c->id)->where('service_status', 'isolir')
                ->update(['service_status' => 'aktif', 'updated_at' => now()]);
            if ($done) {
                $fresh->service_status = 'aktif';
                $fresh->syncOriginalAttribute('service_status');
                self::onConnection($conn, fn () => self::network()->unisolate($fresh));
                $c->service_status = 'aktif';
            }
        }

        $period->refresh();
        $summary = self::activeSummary($fresh);
        $until = $summary ? Carbon::parse($summary['expires_at'])->format('d/m/Y H:i') : $period->expires_at?->format('d/m/Y H:i');
        $what = $p ? "*{$p->name}*" : "*{$days} hari*";
        $cost = $price > 0 ? "\nBiaya: *" . self::rp($price) . '* (dipotong dari saldo)' : '';
        self::notifyCustomer($fresh, 'prepaid_activated', 'Paket prabayar aktif',
            "Masa aktif internet Anda diperpanjang ({$days} hari). Aktif sampai {$until}.",
            "Halo {$fresh->name},\n\nPaket prabayar {$what} sudah aktif.\nLayanan aktif sampai: *{$until}*{$cost}\n\nJika internet belum tersambung, matikan lalu nyalakan modem Anda.\nTerima kasih."
        );
        return $period;
    }

    // ── Scheduler ────────────────────────────────────────────────────────────

    /**
     * Akhiri masa aktif yang lewat & isolir pelanggan prabayar yang tidak punya masa aktif lanjutan,
     * di SEMUA perusahaan. Tiap periode hanya sekali ditandai expired → isolir + notifikasi sekali.
     * Saklar mati → tidak melakukan apa-apa (pelanggan diperlakukan seperti biasa).
     *
     * @return array{checked:int,isolated:int,extended:int,failed:int}
     */
    public static function expireDue(?callable $log = null): array
    {
        $stats = ['checked' => 0, 'isolated' => 0, 'extended' => 0, 'failed' => 0];
        if (!self::enabled()) return $stats;

        foreach (self::connections() as $conn) {
            $ids = PrepaidPeriod::on($conn)->where('status', 'active')->where('expires_at', '<=', now())
                ->orderBy('expires_at')->limit(500)->pluck('customer_id')->unique()->values();
            foreach ($ids as $cid) {
                $stats['checked']++;
                try {
                    $r = self::expireCustomer($conn, (int) $cid);
                    if ($r === 'isolated') $stats['isolated']++;
                    if ($r === 'extended') $stats['extended']++;
                    $log && $log("[{$conn}] pelanggan #{$cid}: {$r}");
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    Log::warning("[Prepaid] expire cust={$cid}: " . $e->getMessage());
                    $log && $log("[{$conn}] ERROR pelanggan #{$cid}: " . $e->getMessage());
                }
            }
        }
        return $stats;
    }

    /** 'isolated' | 'already_isolated' | 'extended' | 'postpaid' | 'skipped' */
    private static function expireCustomer(string $conn, int $cid): string
    {
        $lock = Cache::lock("prepaid-customer:{$conn}:{$cid}", 60);
        if (!$lock->get()) return 'skipped';
        try {
            $n = PrepaidPeriod::on($conn)->where('customer_id', $cid)->where('status', 'active')
                ->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
            if ($n === 0) return 'skipped';

            $c = Customer::on($conn)->with(['package', 'mikrotikDevice'])->find($cid);
            if (!$c) return 'skipped';
            if (self::active($c)) return 'extended';
            if (!self::isPrepaid($c)) return 'postpaid';

            $result = 'already_isolated';
            $done = DB::connection($conn)->table('customers')->where('id', $cid)->where('service_status', '!=', 'isolir')
                ->update(['service_status' => 'isolir', 'updated_at' => now()]);
            if ($done) {
                $c->service_status = 'isolir';
                $c->syncOriginalAttribute('service_status');
                self::onConnection($conn, fn () => self::network()->isolate($c));
                $result = 'isolated';
            }
        } finally {
            $lock->release();
        }

        self::notifyCustomer($c, 'prepaid_expired', 'Masa aktif berakhir',
            'Masa aktif paket prabayar Anda telah berakhir. Beli paket lagi untuk mengaktifkan internet.',
            "Halo {$c->name},\n\nMasa aktif paket prabayar Anda telah *berakhir* dan layanan internet dinonaktifkan sementara.\nBeli paket prabayar lagi dari aplikasi / portal pelanggan (bayar dengan saldo) untuk mengaktifkan kembali.\nTerima kasih."
        );
        return $result;
    }

    /**
     * Pengingat H-1: masa aktif terakhir pelanggan berakhir ≤ 24 jam lagi → prepaid_expiring (sekali per periode).
     * @return array{checked:int,sent:int}
     */
    public static function remindDue(?callable $log = null): array
    {
        $stats = ['checked' => 0, 'sent' => 0];
        if (!self::enabled()) return $stats;

        foreach (self::connections() as $conn) {
            $rows = PrepaidPeriod::on($conn)->where('status', 'active')->whereNull('reminded_at')
                ->where('expires_at', '>', now())->where('expires_at', '<=', now()->addDay())
                ->orderBy('expires_at')->limit(500)->get();
            foreach ($rows as $row) {
                $stats['checked']++;
                // Klaim atomik supaya dua proses tidak sama-sama mengirim.
                $claimed = PrepaidPeriod::on($conn)->whereKey($row->id)->whereNull('reminded_at')->update(['reminded_at' => now()]);
                if (!$claimed) continue;
                $later = PrepaidPeriod::on($conn)->where('customer_id', $row->customer_id)->where('status', 'active')
                    ->where('expires_at', '>', $row->expires_at)->exists();
                if ($later) continue; // masih ada masa aktif lanjutan
                $c = Customer::on($conn)->find($row->customer_id);
                if (!$c || !self::isPrepaid($c)) continue;

                $until = $row->expires_at->format('d/m/Y H:i');
                self::notifyCustomer($c, 'prepaid_expiring', 'Masa aktif segera berakhir',
                    "Masa aktif paket prabayar Anda berakhir {$until}. Beli paket lagi agar internet tidak terputus.",
                    "Halo {$c->name},\n\nMasa aktif paket prabayar Anda akan berakhir pada *{$until}*.\nBeli paket prabayar dari aplikasi / portal pelanggan (bayar dengan saldo) agar internet tidak terputus.\nTerima kasih."
                );
                $stats['sent']++;
                $log && $log("[{$conn}] pengingat pelanggan #{$c->id} (berakhir {$until})");
            }
        }
        return $stats;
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
    private static function onConnection(string $conn, callable $fn): void
    {
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            $fn();
        } catch (\Throwable $e) {
            Log::warning('[Prepaid] jaringan: ' . $e->getMessage());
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
            $url = Route::has('pelanggan.prepaid') ? route('pelanggan.prepaid')
                : (Route::has('pelanggan.dashboard') ? route('pelanggan.dashboard') : null);
        } catch (\Throwable) {}
        CustomerNotifier::send((int) $c->id, $type, $title, $body, $url, ['screen' => 'prepaid', 'id' => null], true, $conn);

        if (!setting('whatsapp_enabled') || (string) setting('prepaid_notify_wa', '1') !== '1' || app()->runningUnitTests()) return;
        $phone = (string) ($c->whatsapp ?: ($c->phone ?? ''));
        if ($phone === '') return;
        try {
            app(\App\Services\WhatsappService::class)->send($phone, $waMessage, null, 'prepaid');
        } catch (\Throwable $e) {
            Log::warning('[Prepaid] WA gagal: ' . $e->getMessage());
        }
    }

    // ── Format ───────────────────────────────────────────────────────────────

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    public static function iso($v): ?string
    {
        return $v instanceof \DateTimeInterface ? $v->format(\DateTimeInterface::ATOM) : null;
    }
}

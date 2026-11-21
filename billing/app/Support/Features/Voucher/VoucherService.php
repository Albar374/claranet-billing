<?php

namespace App\Support\Features\Voucher;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\HotspotVoucher;
use App\Models\HotspotVoucherBatch;
use App\Models\HotspotVoucherProfile;
use App\Models\HotspotVoucherSale;
use App\Models\Reseller;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Logika bisnis Voucher Hotspot: generate kode, batch, penjualan (admin & mitra),
 * pencatatan pendapatan ke Finance, dan perhitungan status dari data router.
 * Semua operasi router (kirim/sync) ada di VoucherRouter — service ini TIDAK menyentuh router.
 */
class VoucherService
{
    public const MAX_BATCH = 1000;
    public const FINANCE_CATEGORY = 'Penjualan Voucher Hotspot';

    private const CHARSETS = [
        'num'         => '23456789',
        'upper'       => 'ABCDEFGHJKLMNPQRSTUVWXYZ',
        'lower'       => 'abcdefghjkmnpqrstuvwxyz',
        'alnum_upper' => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ',
        'alnum_lower' => '23456789abcdefghjkmnpqrstuvwxyz',
        'mixed'       => '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz',
    ];

    // ── Util ────────────────────────────────────────────────────────────────

    /** Durasi format RouterOS ("1w2d3h4m5s", "01:30:00", "3600") → detik. */
    public static function parseDuration(?string $v): int
    {
        $v = strtolower(trim((string) $v));
        if ($v === '' || $v === '0' || $v === '0s') return 0;
        if (ctype_digit($v)) return (int) $v;
        $total = 0;
        // Bagian hari/minggu + sisa "hh:mm:ss" (RouterOS lama: "1d02:03:04").
        if (preg_match('/(\d{1,2}):(\d{2}):(\d{2})$/', $v, $m)) {
            $total += (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3];
            $v = substr($v, 0, -strlen($m[0]));
        }
        if (preg_match_all('/(\d+)\s*([wdhms])/', $v, $mm, PREG_SET_ORDER)) {
            $mult = ['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];
            foreach ($mm as $p) $total += (int) $p[1] * $mult[$p[2]];
        }
        return $total;
    }

    public static function rp($n): string
    {
        return 'Rp ' . number_format((float) $n, 0, ',', '.');
    }

    /** Buat satu kode acak sesuai format profil (tanpa prefix). */
    public static function randomCode(string $format, int $length): string
    {
        $chars = self::CHARSETS[$format] ?? self::CHARSETS['num'];
        $max = strlen($chars) - 1;
        $s = '';
        for ($i = 0; $i < $length; $i++) $s .= $chars[random_int(0, $max)];
        return $s;
    }

    /**
     * Daftar pasangan [username, password] unik (cek DB + dalam batch).
     * @return array<int, array{0:string,1:string}>
     */
    public function generateCodes(HotspotVoucherProfile $p, int $qty): array
    {
        $len    = max(4, min(16, (int) $p->code_length ?: 6));
        $format = $p->code_format ?: 'num';
        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $p->prefix);
        $out = [];
        $seen = [];
        $guard = 0;
        while (count($out) < $qty) {
            if (++$guard > 50) {
                throw ValidationException::withMessages(['qty' => 'Kombinasi kode habis — perpanjang panjang kode / ganti format.']);
            }
            $need = $qty - count($out);
            $cand = [];
            for ($i = 0; $i < $need * 2 + 5; $i++) {
                $u = $prefix . self::randomCode($format, $len);
                if (!isset($seen[$u])) { $cand[$u] = true; }
            }
            $cand = array_keys($cand);
            $taken = HotspotVoucher::whereIn('username', $cand)->pluck('username')->flip();
            foreach ($cand as $u) {
                if (count($out) >= $qty) break;
                if (isset($taken[$u]) || isset($seen[$u])) continue;
                $seen[$u] = true;
                $pass = $p->user_mode === 'userpass' ? self::randomCode('num', max(4, min(8, $len))) : $u;
                $out[] = [$u, $pass];
            }
        }
        return $out;
    }

    // ── Batch ───────────────────────────────────────────────────────────────

    public function nextBatchCode(): string
    {
        $prefix = 'VC' . now()->format('ymd') . '-';
        do {
            $code = $prefix . strtoupper(self::randomCode('alnum_upper', 4));
        } while (HotspotVoucherBatch::where('code', $code)->exists());
        return $code;
    }

    public function generateBatch(HotspotVoucherProfile $p, int $qty, ?int $resellerId = null, ?int $userId = null, ?string $notes = null): HotspotVoucherBatch
    {
        if ($qty < 1 || $qty > self::MAX_BATCH) {
            throw ValidationException::withMessages(['qty' => 'Jumlah voucher 1–' . self::MAX_BATCH . ' per batch.']);
        }
        $codes = $this->generateCodes($p, $qty);

        return DB::transaction(function () use ($p, $qty, $resellerId, $userId, $notes, $codes) {
            $batch = HotspotVoucherBatch::create([
                'code'        => $this->nextBatchCode(),
                'profile_id'  => $p->id,
                'reseller_id' => $resellerId,
                'qty'         => $qty,
                'push_status' => 'pending',
                'notes'       => $notes,
                'created_by'  => $userId,
            ]);
            $now = now();
            foreach (array_chunk($codes, 200) as $chunk) {
                HotspotVoucher::insert(array_map(fn ($c) => [
                    'batch_id'    => $batch->id,
                    'profile_id'  => $p->id,
                    'reseller_id' => $resellerId,
                    'username'    => $c[0],
                    'password'    => $c[1],
                    'status'      => 'baru',
                    'price'       => $p->price,
                    'mitra_price' => $p->mitra_price,
                    'pushed'      => false,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ], $chunk));
            }
            return $batch;
        });
    }

    /** Batch boleh dihapus bila belum ada voucher yang dikirim ke router / terjual. */
    public function canDeleteBatch(HotspotVoucherBatch $b): bool
    {
        return !$b->vouchers()->where(fn ($q) => $q->where('pushed', true)->orWhereNotNull('sale_id')->orWhere('status', '!=', 'baru'))->exists();
    }

    // ── Penjualan ───────────────────────────────────────────────────────────

    public function nextSaleNumber(): string
    {
        $prefix = 'VS-' . now()->format('Ym') . '-';
        $last = HotspotVoucherSale::where('sale_number', 'like', $prefix . '%')->orderByDesc('sale_number')->value('sale_number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
        while (HotspotVoucherSale::where('sale_number', $candidate = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }
        return $candidate;
    }

    /** Stok siap jual: status baru, belum terjual, bukan milik mitra. Yang sudah di router didahulukan. */
    public function stockQuery(HotspotVoucherProfile $p)
    {
        return HotspotVoucher::where('profile_id', $p->id)
            ->where('status', 'baru')->whereNull('sale_id')->whereNull('reseller_id');
    }

    /**
     * Penjualan oleh admin/kasir (langsung lunas).
     * $data: qty | voucher_ids[], unit_price?, buyer_name?, buyer_phone?, payment_method?, account_id?, notes?
     */
    public function sell(HotspotVoucherProfile $p, array $data, ?int $userId = null): HotspotVoucherSale
    {
        return DB::transaction(function () use ($p, $data, $userId) {
            $q = $this->stockQuery($p)->lockForUpdate();
            if (!empty($data['voucher_ids'])) {
                $vouchers = $q->whereIn('id', (array) $data['voucher_ids'])->get();
            } else {
                $qty = (int) ($data['qty'] ?? 0);
                $vouchers = $q->orderByDesc('pushed')->orderBy('id')->limit(max(0, $qty))->get();
                if ($qty < 1 || $vouchers->count() < $qty) {
                    throw ValidationException::withMessages(['qty' => "Stok voucher {$p->name} tidak cukup (tersedia {$vouchers->count()})."]);
                }
            }
            if ($vouchers->isEmpty()) {
                throw ValidationException::withMessages(['voucher_ids' => 'Tidak ada voucher siap jual yang dipilih.']);
            }

            $unit = isset($data['unit_price']) && $data['unit_price'] !== '' ? (float) $data['unit_price'] : (float) $p->price;
            $sale = HotspotVoucherSale::create([
                'sale_number'    => $this->nextSaleNumber(),
                'channel'        => 'admin',
                'profile_id'     => $p->id,
                'buyer_name'     => $data['buyer_name'] ?? null,
                'buyer_phone'    => $data['buyer_phone'] ?? null,
                'qty'            => $vouchers->count(),
                'unit_price'     => $unit,
                'total'          => $unit * $vouchers->count(),
                'payment_status' => 'paid',
                'payment_method' => $data['payment_method'] ?? 'tunai',
                'paid_at'        => now(),
                'sold_by'        => $userId,
                'notes'          => $data['notes'] ?? null,
            ]);
            HotspotVoucher::whereIn('id', $vouchers->pluck('id'))->update([
                'status' => 'terjual', 'sale_id' => $sale->id, 'sold_at' => now(), 'price' => $unit,
            ]);
            if (!empty($data['account_id'])) {
                $this->recordFinance($sale, (int) $data['account_id'], $userId);
            }
            return $sale;
        });
    }

    /**
     * Mitra membeli voucher dengan harga mitra. Ambil dari stok ISP dulu; bila kurang dan
     * $allowGenerate, sisa dibuatkan batch baru (status pending — admin yang mengirim ke router).
     * Penjualan dicatat "unpaid" (tagihan ke mitra) sampai admin menandai lunas.
     */
    public function mitraPurchase(Reseller $r, HotspotVoucherProfile $p, int $qty, bool $allowGenerate = true, ?int $userId = null, ?string $notes = null): HotspotVoucherSale
    {
        if (!$p->is_active || !$p->mitra_enabled) {
            throw ValidationException::withMessages(['profile_id' => 'Profil voucher tidak tersedia untuk mitra.']);
        }
        if ($qty < 1 || $qty > self::MAX_BATCH) {
            throw ValidationException::withMessages(['qty' => 'Jumlah 1–' . self::MAX_BATCH . '.']);
        }

        // Kode baru dibuat di luar transaksi (cek unik), lalu semuanya dalam satu transaksi.
        $stockCount = $this->stockQuery($p)->count();
        $shortage = max(0, $qty - $stockCount);
        if ($shortage > 0 && !$allowGenerate) {
            throw ValidationException::withMessages(['qty' => "Stok voucher {$p->name} hanya {$stockCount}."]);
        }

        return DB::transaction(function () use ($r, $p, $qty, $userId, $notes) {
            $vouchers = $this->stockQuery($p)->lockForUpdate()->orderByDesc('pushed')->orderBy('id')->limit($qty)->get();
            $ids = $vouchers->pluck('id')->all();
            $shortage = $qty - count($ids);
            $newBatch = null;
            if ($shortage > 0) {
                $newBatch = $this->generateBatch($p, $shortage, $r->id, $userId, 'Pembelian mitra ' . $r->name);
                $ids = array_merge($ids, $newBatch->vouchers()->pluck('id')->all());
            }

            $unit = (float) $p->mitra_price;
            $sale = HotspotVoucherSale::create([
                'sale_number'    => $this->nextSaleNumber(),
                'channel'        => 'mitra',
                'profile_id'     => $p->id,
                'reseller_id'    => $r->id,
                'buyer_name'     => $r->name,
                'buyer_phone'    => $r->whatsapp ?: $r->phone,
                'qty'            => count($ids),
                'unit_price'     => $unit,
                'total'          => $unit * count($ids),
                'payment_status' => $unit > 0 ? 'unpaid' : 'paid',
                'paid_at'        => $unit > 0 ? null : now(),
                'sold_by'        => $userId,
                'notes'          => trim(($notes ?? '') . ($newBatch ? "\nBatch baru {$newBatch->code} ({$shortage} voucher) menunggu dikirim ke router." : '')) ?: null,
            ]);
            HotspotVoucher::whereIn('id', $ids)->update([
                'status' => 'terjual', 'sale_id' => $sale->id, 'reseller_id' => $r->id, 'sold_at' => now(), 'mitra_price' => $unit,
            ]);
            return $sale;
        });
    }

    /** Tandai penjualan (mitra) lunas + opsional catat ke kas Finance. */
    public function markPaid(HotspotVoucherSale $sale, ?int $accountId, ?int $userId, ?string $method = null): HotspotVoucherSale
    {
        return DB::transaction(function () use ($sale, $accountId, $userId, $method) {
            $row = HotspotVoucherSale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (!$row->isPaid()) {
                $row->forceFill(['payment_status' => 'paid', 'paid_at' => now(), 'payment_method' => $method ?: ($row->payment_method ?: 'transfer')])->save();
            }
            if ($accountId && !$row->finance_transaction_id) {
                $this->recordFinance($row, $accountId, $userId);
            }
            return $row->fresh();
        });
    }

    /** Catat pendapatan penjualan ke Finance → Transaksi Kas (income). Idempotent per penjualan. */
    public function recordFinance(HotspotVoucherSale $sale, int $accountId, ?int $userId = null): ?FinanceTransaction
    {
        if ($sale->finance_transaction_id || (float) $sale->total <= 0) return null;
        try {
            $account = FinanceAccount::where('is_active', true)->find($accountId);
            if (!$account) {
                throw ValidationException::withMessages(['account_id' => 'Akun kas/bank tidak valid.']);
            }
            $category = FinanceCategory::firstOrCreate(
                ['name' => self::FINANCE_CATEGORY, 'type' => 'income'],
                ['is_active' => true, 'sort_order' => 50],
            );
            $sale->loadMissing('profile', 'reseller');
            $trx = FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => 'income',
                'account_id'  => $account->id,
                'category_id' => $category->id,
                'amount'      => $sale->total,
                'trx_date'    => ($sale->paid_at ?? now())->toDateString(),
                'description' => "Penjualan voucher {$sale->profile?->name} x{$sale->qty}" . ($sale->reseller ? " (mitra {$sale->reseller->name})" : ($sale->buyer_name ? " — {$sale->buyer_name}" : '')),
                'reference'   => $sale->sale_number,
                'created_by'  => $userId,
            ]);
            $sale->forceFill(['finance_transaction_id' => $trx->id])->save();
            return $trx;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('[Voucher] gagal catat finance: ' . $e->getMessage(), ['sale' => $sale->id]);
            return null;
        }
    }

    // ── Status dari router ──────────────────────────────────────────────────

    /**
     * Hitung perubahan status voucher dari data router (murni, tanpa I/O).
     * @param array|null $row   baris /ip/hotspot/user/print (null = user tidak ada di router)
     * @param bool       $active sedang login (/ip/hotspot/active)
     * @return array atribut yang berubah (kosong = tidak ada perubahan)
     */
    public static function computeState(HotspotVoucher $v, HotspotVoucherProfile $p, ?array $row, bool $active, ?Carbon $now = null, ?string $mac = null): array
    {
        $now = $now ?? now();
        if (!$v->pushed || in_array($v->status, ['terpakai', 'kadaluarsa'], true)) return [];

        $attrs = ['last_synced_at' => $now];
        $first = $v->first_used_at;
        $expires = $v->expires_at;

        if ($row === null) {
            // User hilang dari router. Bila pernah dipakai → dihapus script expire (terpakai/kadaluarsa);
            // bila belum pernah dipakai → tandai belum di router agar bisa dikirim ulang.
            if ($first || $v->status === 'aktif') {
                $attrs['status'] = ($expires && $now->greaterThanOrEqualTo($expires)) ? 'kadaluarsa' : 'terpakai';
            } else {
                $attrs['pushed'] = false;
            }
            return $attrs;
        }

        $uptime = self::parseDuration($row['uptime'] ?? '0');
        $bytes  = (int) ($row['bytes-in'] ?? 0) + (int) ($row['bytes-out'] ?? 0);
        $attrs['uptime_seconds'] = $uptime;
        $attrs['bytes_used'] = $bytes;
        if ($mac) $attrs['last_mac'] = $mac;
        elseif (!empty($row['mac-address'])) $attrs['last_mac'] = $row['mac-address'];

        $used = $uptime > 0 || $active;
        if ($used && !$first) {
            $first = $now->copy()->subSeconds($uptime); // perkiraan login pertama
            $attrs['first_used_at'] = $first;
        }
        if ($used && !$expires && $p->validity_hours) {
            $expires = Carbon::parse($first)->addHours((int) $p->validity_hours);
            $attrs['expires_at'] = $expires;
        }

        $limitUp = self::parseDuration($row['limit-uptime'] ?? $p->limit_uptime);
        $limitBytes = (int) ($row['limit-bytes-total'] ?? 0) ?: ((int) $p->quota_mb * 1048576);

        if (!$active && (($limitUp > 0 && $uptime >= $limitUp) || ($limitBytes > 0 && $bytes >= $limitBytes))) {
            $attrs['status'] = 'terpakai';
        } elseif ($expires && $now->greaterThanOrEqualTo($expires)) {
            $attrs['status'] = 'kadaluarsa';
        } elseif ($used) {
            $attrs['status'] = 'aktif';
        }
        if (isset($attrs['status']) && $attrs['status'] === $v->status) unset($attrs['status']);
        return $attrs;
    }

    // ── Laporan ─────────────────────────────────────────────────────────────

    /** Ringkasan penjualan per profil & kanal dalam rentang tanggal. */
    public function report(Carbon $from, Carbon $to, ?int $resellerId = null): array
    {
        $base = HotspotVoucherSale::query()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId));

        $byProfile = (clone $base)->selectRaw('profile_id, channel, SUM(qty) qty, SUM(total) total, SUM(CASE WHEN payment_status = ? THEN total ELSE 0 END) paid', ['paid'])
            ->groupBy('profile_id', 'channel')->get();
        $byMitra = (clone $base)->where('channel', 'mitra')
            ->selectRaw('reseller_id, SUM(qty) qty, SUM(total) total, SUM(CASE WHEN payment_status = ? THEN total ELSE 0 END) paid', ['paid'])
            ->groupBy('reseller_id')->get();
        $byDay = (clone $base)->selectRaw('DATE(created_at) d, SUM(qty) qty, SUM(total) total')->groupBy('d')->orderBy('d')->get();

        return [
            'totals' => [
                'qty'    => (int) (clone $base)->sum('qty'),
                'total'  => (float) (clone $base)->sum('total'),
                'paid'   => (float) (clone $base)->where('payment_status', 'paid')->sum('total'),
                'unpaid' => (float) (clone $base)->where('payment_status', 'unpaid')->sum('total'),
                'count'  => (int) (clone $base)->count(),
            ],
            'by_profile' => $byProfile,
            'by_mitra'   => $byMitra,
            'by_day'     => $byDay,
        ];
    }

    /** Hitung voucher per status (opsional filter mitra). */
    public static function statusCounts(?int $resellerId = null, ?int $profileId = null): array
    {
        $rows = HotspotVoucher::query()
            ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId))
            ->when($profileId, fn ($q) => $q->where('profile_id', $profileId))
            ->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all();
        $out = [];
        foreach (array_keys(HotspotVoucher::STATUSES) as $s) $out[$s] = (int) ($rows[$s] ?? 0);
        return $out;
    }

    /** QR (data URI SVG) untuk login otomatis hotspot. */
    public static function qrDataUri(string $text): ?string
    {
        try {
            return (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions([
                'outputType'    => \chillerlan\QRCode\Output\QRMarkupSVG::class,
                'outputBase64'  => true,
                'quietzoneSize' => 1,
            ])))->render($text);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** URL login hotspot (auto-login) untuk QR kartu. */
    public static function loginUrl(HotspotVoucherProfile $p, HotspotVoucher $v): ?string
    {
        $base = trim((string) $p->login_url);
        if ($base === '') return null;
        if (!preg_match('~^https?://~i', $base)) $base = 'http://' . $base;
        if (!str_contains(parse_url($base, PHP_URL_PATH) ?? '', 'login')) $base = rtrim($base, '/') . '/login';
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query(['username' => $v->username, 'password' => $v->password]);
    }
}

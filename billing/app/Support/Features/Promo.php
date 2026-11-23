<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerPointLog;
use App\Models\Invoice;
use App\Models\PromoCoupon;
use App\Models\PromoCredit;
use App\Models\PromoRedemption;
use App\Models\PromoReferral;
use App\Models\PromoReferralCode;
use App\Models\PromoSignup;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Kode Promo & Referral — seluruh logika bisnis fitur PROMO.
 *
 * Penerapan diskon MEMAKAI mekanisme yang sudah ada:
 *  - "berlaku N bulan" → profil diskon pelanggan (customers.discount_type/value/period_from/to),
 *    yang otomatis dipakai InvoiceService (create & bulk generate) lewat Customer::resolveDiscount().
 *  - potongan ke satu invoice → invoices.discount_amount / discount_note (+ total_amount dikurangi).
 *  - kredit tertunda (reward referral "diskon invoice berikutnya") → promo_credits, dipotongkan ke
 *    invoice belum lunas berikutnya (saat invoice dibuat lewat Eloquent, atau oleh `promo:process`).
 *  - reward poin → CustomerPointLog::award(type 'referral').
 */
class Promo
{
    public const DB = 'mysql';

    public const DEFAULTS = [
        'promo_referral_enabled'          => '1',
        'promo_referral_reward_type'      => 'points',   // points | discount | wallet
        'promo_referral_reward_points'    => '100',
        'promo_referral_reward_amount'    => '25000',
        'promo_referral_trigger'          => 'first_paid', // first_paid | installed
        'promo_referee_discount_type'     => 'nominal',  // none | percent | nominal
        'promo_referee_discount_value'    => '25000',
        'promo_referee_discount_months'   => '1',
        'promo_referral_wa'               => '1',
    ];

    /** Invoice baru yang menunggu pemotongan kredit (diproses saat request/command selesai). */
    private static array $deferredInvoices = [];
    private static bool $terminatingHooked = false;
    private static ?bool $ready = null;

    // ── Util ────────────────────────────────────────────────────────────────

    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::connection(self::DB)->hasTable('promo_coupons')
                    && Schema::connection(self::DB)->hasTable('promo_credits');
            } catch (\Throwable) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    /** Reset cache "ready" (dipakai test). */
    public static function resetReady(): void { self::$ready = null; }

    public static function setting(string $key)
    {
        return Setting::get($key, self::DEFAULTS[$key] ?? null);
    }

    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) $code)));
    }

    public static function connOf(Model $m): string
    {
        return $m->getConnectionName() ?: DB::getDefaultConnection();
    }

    public static function rupiah(float $v): string
    {
        return 'Rp ' . number_format($v, 0, ',', '.');
    }

    // ── Kupon ───────────────────────────────────────────────────────────────

    public static function findCoupon(?string $code): ?PromoCoupon
    {
        $code = self::normalize($code);
        if ($code === '' || !self::ready()) return null;
        return PromoCoupon::where('code', $code)->first();
    }

    /** Pelanggan "baru" = belum pernah membayar invoice bernominal (selain $exceptInvoiceId). */
    public static function isNewCustomer(Customer $c, ?int $exceptInvoiceId = null): bool
    {
        return !Invoice::on(self::connOf($c))
            ->where('customer_id', $c->id)
            ->where('status', 'paid')->where('paid_amount', '>', 0)
            ->when($exceptInvoiceId, fn ($q) => $q->where('id', '!=', $exceptInvoiceId))
            ->exists();
    }

    /**
     * Validasi kupon. Return null bila valid, atau pesan error (Bahasa Indonesia).
     * $customer null = validasi saat pendaftaran (belum jadi pelanggan → dianggap pelanggan baru).
     */
    public static function checkCoupon(PromoCoupon $c, ?Customer $customer = null, ?int $packageId = null, ?int $exceptInvoiceId = null): ?string
    {
        if (!$c->is_active) return 'Kode promo tidak aktif.';
        $today = today();
        if ($c->valid_from && $c->valid_from->gt($today)) return 'Kode promo belum berlaku (mulai ' . $c->valid_from->isoFormat('D MMM YYYY') . ').';
        if ($c->valid_until && $c->valid_until->lt($today)) return 'Kode promo sudah kadaluarsa.';
        if ($c->quota_total !== null && $c->used_count >= $c->quota_total) return 'Kuota kode promo sudah habis.';

        $pkgs = array_filter(array_map('intval', (array) ($c->package_ids ?? [])));
        $packageId = $packageId ?: ($customer?->package_id ? (int) $customer->package_id : null);
        if ($pkgs && $packageId && !in_array((int) $packageId, $pkgs, true)) return 'Kode promo tidak berlaku untuk paket ini.';

        if ($customer) {
            if ($c->new_customer_only && !self::isNewCustomer($customer, $exceptInvoiceId)) {
                return 'Kode promo hanya untuk pelanggan baru.';
            }
            $perCust = max(1, (int) $c->quota_per_customer);
            $used = PromoRedemption::where('coupon_id', $c->id)->where('conn', self::connOf($customer))
                ->where('customer_id', $customer->id)->where('status', 'applied')->count();
            if ($used >= $perCust) return 'Kode promo sudah pernah dipakai pelanggan ini (maks ' . $perCust . 'x).';
        }
        return null;
    }

    /** Nominal potongan kupon atas $base (sudah memperhitungkan maks potongan & tidak > base). */
    public static function couponDiscount(PromoCoupon $c, float $base): float
    {
        $amount = $c->type === 'percent'
            ? round($base * (float) $c->value / 100, 0)
            : (float) $c->value;
        if ($c->type === 'percent' && $c->max_discount !== null && (float) $c->max_discount > 0) {
            $amount = min($amount, (float) $c->max_discount);
        }
        return max(0, min($amount, $base));
    }

    /** Cek publik (form pendaftaran): kode kupon ATAU kode referal. */
    public static function publicCheck(?string $code, ?int $packageId = null): array
    {
        $code = self::normalize($code);
        if ($code === '' || !self::ready()) return ['ok' => false, 'message' => 'Kode tidak valid.'];

        if ($c = self::findCoupon($code)) {
            $err = self::checkCoupon($c, null, $packageId);
            if ($err) return ['ok' => false, 'message' => $err];
            $months = max(1, (int) $c->months);
            return ['ok' => true, 'kind' => 'coupon', 'message' => 'Kode promo "' . $c->name . '": potongan ' . $c->valueLabel()
                . ($months > 1 ? " selama {$months} bulan" : '') . '.'];
        }
        if ((string) self::setting('promo_referral_enabled') === '1' && ($ref = self::findReferrer($code))) {
            $first = trim(Str::before((string) $ref->name, ' '));
            $msg = 'Kode referal dari ' . Str::mask($first, '*', 2) . ' valid.';
            if ($d = self::refereeDiscountLabel()) $msg .= ' Anda mendapat ' . $d . '.';
            return ['ok' => true, 'kind' => 'referral', 'message' => $msg];
        }
        return ['ok' => false, 'message' => 'Kode promo / referal tidak ditemukan.'];
    }

    public static function refereeDiscountLabel(): ?string
    {
        $type = (string) self::setting('promo_referee_discount_type');
        $val  = (float) self::setting('promo_referee_discount_value');
        if ($type === 'none' || $val <= 0) return null;
        $months = max(1, (int) self::setting('promo_referee_discount_months'));
        $l = 'diskon ' . ($type === 'percent' ? rtrim(rtrim(number_format($val, 2, ',', '.'), '0'), ',') . '%' : self::rupiah($val));
        return $l . ($months > 1 ? " selama {$months} bulan" : ' bulan pertama');
    }

    /**
     * Tambah potongan ke satu invoice (belum lunas). Return nominal yang benar-benar dipotong.
     */
    public static function addInvoiceDiscount(Invoice $inv, float $amount, string $note): float
    {
        $remaining = max(0, (float) $inv->total_amount - (float) $inv->paid_amount);
        $amount = round(min($amount, $remaining), 2);
        if ($amount <= 0) return 0;

        $newNote = trim(($inv->discount_note ? $inv->discount_note . '; ' : '') . $note);
        $inv->discount_amount = (float) $inv->discount_amount + $amount;
        $inv->discount_note   = Str::limit($newNote, 250, '');
        $inv->total_amount    = (float) $inv->total_amount - $amount;
        // Lunas penuh oleh pembayaran parsial sebelumnya + diskon → tandai lunas.
        if ((float) $inv->total_amount > 0 && (float) $inv->paid_amount >= (float) $inv->total_amount) {
            $inv->status  = 'paid';
            $inv->paid_at = $inv->paid_at ?? now();
        }
        $inv->save(); // hook Invoice::saving menangani total 0 → lunas
        return $amount;
    }

    /** Terapkan kupon ke SATU invoice (oleh admin). */
    public static function applyCouponToInvoice(PromoCoupon $c, Invoice $inv, ?int $by = null): PromoRedemption
    {
        if (!in_array($inv->status, ['unpaid', 'overdue', 'partial'], true)) {
            throw new \RuntimeException('Invoice sudah lunas / dibatalkan — kupon tidak bisa diterapkan.');
        }
        $customer = $inv->customer;
        if (!$customer) throw new \RuntimeException('Pelanggan invoice tidak ditemukan.');
        if ($err = self::checkCoupon($c, $customer, $inv->package_id ? (int) $inv->package_id : null, $inv->id)) {
            throw new \RuntimeException($err);
        }
        $base = (float) $inv->subtotal > 0 ? (float) $inv->subtotal : (float) $inv->total_amount;
        $want = self::couponDiscount($c, $base);
        if ($want <= 0) throw new \RuntimeException('Nilai potongan Rp 0 untuk invoice ini.');

        return DB::connection(self::DB)->transaction(function () use ($c, $inv, $customer, $want, $by) {
            $applied = self::addInvoiceDiscount($inv, $want, 'Promo ' . $c->code);
            if ($applied <= 0) throw new \RuntimeException('Sisa tagihan sudah 0.');
            $c->increment('used_count');
            return PromoRedemption::create([
                'coupon_id' => $c->id, 'code' => $c->code, 'kind' => 'coupon',
                'conn' => self::connOf($inv), 'customer_id' => $customer->id, 'invoice_id' => $inv->id,
                'method' => 'invoice', 'amount' => $applied, 'months' => 1, 'status' => 'applied',
                'note' => 'Diterapkan ke invoice ' . $inv->invoice_number, 'created_by' => $by,
            ]);
        });
    }

    /** Bulan tagihan pertama yang kena diskon untuk pelanggan. */
    public static function discountStartMonth(Customer $c): Carbon
    {
        $conn = self::connOf($c);
        $now  = now()->startOfMonth();
        // Sudah ada invoice bulan ini → mulai bulan depan.
        $hasThisMonth = Invoice::on($conn)->where('customer_id', $c->id)
            ->whereNotNull('period_start')
            ->whereBetween('period_start', [$now->toDateString(), $now->copy()->endOfMonth()->toDateString()])
            ->where('total_amount', '>', 0)
            ->exists();
        if ($hasThisMonth) return $now->copy()->addMonth();
        // Pelanggan baru aktif tgl >= 26 → bulan ini gratis (InvoiceService), mulai bulan depan.
        $join = $c->join_date ? Carbon::parse($c->join_date) : now();
        if ($join->isSameMonth($now) && $join->day >= 26) return $now->copy()->addMonth();
        return $now;
    }

    /**
     * Pasang diskon N bulan ke profil diskon pelanggan (dipakai otomatis oleh pembuatan invoice).
     * Pelanggan yang sudah punya diskon aktif → ditolak kecuali $force (ditimpa).
     */
    public static function setCustomerDiscount(Customer $cust, string $type, float $value, int $months, string $note, bool $force = false): array
    {
        $months = max(1, $months);
        $start  = self::discountStartMonth($cust);
        if (!$force && $cust->discount_type && (float) $cust->discount_value > 0) {
            $to = $cust->discount_period_to ? Carbon::parse($cust->discount_period_to)->startOfMonth() : null;
            if (!$to || $to->gte(now()->startOfMonth())) {
                throw new \RuntimeException('Pelanggan sudah memiliki diskon aktif (' . ($cust->discount_note ?: $cust->discount_type) . '). Centang "timpa" untuk mengganti.');
            }
        }
        $end = $start->copy()->addMonths($months - 1)->endOfMonth();
        $cust->forceFill([
            'discount_type'        => $type === 'percent' ? 'percentage' : 'fixed',
            'discount_value'       => $value,
            'discount_period_from' => $start->toDateString(),
            'discount_period_to'   => $end->toDateString(),
            'discount_note'        => Str::limit($note, 250, ''),
        ])->saveQuietly();
        return ['from' => $start, 'to' => $end];
    }

    /** Terapkan kupon ke PELANGGAN (berlaku N bulan tagihan mendatang). */
    public static function applyCouponToCustomer(PromoCoupon $c, Customer $cust, ?int $by = null, ?int $signupId = null, bool $force = false): PromoRedemption
    {
        if ($err = self::checkCoupon($c, $cust)) throw new \RuntimeException($err);

        $type  = $c->type;
        $value = (float) $c->value;
        $price = (float) ($cust->package?->price ?? 0);
        // Persen dengan batas maks → ubah ke nominal bila potongan melebihi batas.
        if ($type === 'percent' && $c->max_discount && $price > 0 && $price * $value / 100 > (float) $c->max_discount) {
            $type = 'nominal';
            $value = (float) $c->max_discount;
        }
        $months = max(1, (int) $c->months);

        return DB::connection(self::DB)->transaction(function () use ($c, $cust, $type, $value, $months, $by, $signupId, $force, $price) {
            $p = self::setCustomerDiscount($cust, $type, $value, $months, 'Promo ' . $c->code, $force);
            $c->increment('used_count');
            $perMonth = $type === 'percent' ? round($price * $value / 100) : $value;
            return PromoRedemption::create([
                'coupon_id' => $c->id, 'code' => $c->code, 'kind' => 'coupon',
                'conn' => self::connOf($cust), 'customer_id' => $cust->id, 'signup_id' => $signupId,
                'method' => 'customer_discount', 'amount' => min($perMonth, $price ?: $perMonth), 'months' => $months, 'status' => 'applied',
                'note' => 'Diskon ' . ($type === 'percent' ? rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',') . '%' : self::rupiah($value))
                    . ' periode ' . $p['from']->isoFormat('MMM YYYY') . ' – ' . $p['to']->isoFormat('MMM YYYY'),
                'created_by' => $by,
            ]);
        });
    }

    // ── Referral ────────────────────────────────────────────────────────────

    public static function referralCodeFor(Customer $c): string
    {
        $conn = self::connOf($c);
        $row = PromoReferralCode::where('conn', $conn)->where('customer_id', $c->id)->first();
        if ($row) return $row->code;

        $base = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', Str::ascii((string) $c->name)), 0, 4)) ?: 'REF';
        for ($i = 0; $i < 20; $i++) {
            $code = $base . strtoupper(Str::random(4));
            $code = preg_replace('/[^A-Z0-9]/', 'X', $code);
            if (PromoCoupon::where('code', $code)->exists() || PromoReferralCode::where('code', $code)->exists()) continue;
            try {
                return PromoReferralCode::create(['conn' => $conn, 'customer_id' => $c->id, 'code' => $code])->code;
            } catch (\Illuminate\Database\QueryException) {
                $row = PromoReferralCode::where('conn', $conn)->where('customer_id', $c->id)->first();
                if ($row) return $row->code;
            }
        }
        throw new \RuntimeException('Gagal membuat kode referal.');
    }

    public static function findReferrer(?string $code): ?Customer
    {
        $code = self::normalize($code);
        if ($code === '' || !self::ready()) return null;
        $row = PromoReferralCode::where('code', $code)->first();
        if (!$row) return null;
        try {
            return Customer::on($row->conn ?: self::DB)->find($row->customer_id);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function shareUrl(string $code): string
    {
        return url('/') . '?ref=' . urlencode($code) . '#paket';
    }

    public static function shareText(Customer $c, string $code): string
    {
        $app = (string) Setting::get('app_name', config('app.name'));
        $msg = "Yuk pasang internet {$app}! Daftar pakai kode referal saya *{$code}*";
        if ($d = self::refereeDiscountLabel()) $msg .= " dan dapatkan {$d}";
        return $msg . ".\nDaftar di sini: " . self::shareUrl($code);
    }

    // ── Pendaftaran (landing / portal sales) ────────────────────────────────

    /** Catat kode promo/referal dari form pendaftaran. Dipanggil dari hook InstallationRequest::created. */
    public static function recordSignup(Model $ir, ?string $promo, ?string $referral, string $source): ?PromoSignup
    {
        $promo = self::normalize($promo);
        $referral = self::normalize($referral);
        if ($promo === '' && $referral === '') return null;
        // Satu field "kode promo / referal": tentukan jenisnya.
        if ($promo !== '' && $referral === '' && !self::findCoupon($promo) && self::findReferrer($promo)) {
            [$promo, $referral] = ['', $promo];
        }
        $notes = [];
        if ($promo !== '' && ($c = self::findCoupon($promo)) && ($e = self::checkCoupon($c, null, $ir->package_id ? (int) $ir->package_id : null))) {
            $notes[] = "Kupon {$promo}: {$e}";
        } elseif ($promo !== '' && !self::findCoupon($promo)) {
            $notes[] = "Kupon {$promo} tidak ditemukan";
        }
        if ($referral !== '' && !self::findReferrer($referral)) $notes[] = "Referal {$referral} tidak ditemukan";

        return PromoSignup::create([
            'source' => $source,
            'installation_request_id' => $ir->id,
            'name' => $ir->name ?? null,
            'whatsapp' => $ir->whatsapp ?? null,
            'package_id' => $ir->package_id ?? null,
            'promo_code' => $promo ?: null,
            'referral_code' => $referral ?: null,
            'status' => 'pending',
            'note' => $notes ? implode('; ', $notes) : null,
        ]);
    }

    /** Hook Customer::created — cocokkan dgn pendaftaran ber-kode berdasarkan nomor WA. */
    public static function onCustomerCreated(Customer $c): void
    {
        if (!self::ready() || !$c->whatsapp) return;
        $variants = Customer::phoneVariants((string) $c->whatsapp);
        $signup = PromoSignup::where('status', 'pending')
            ->whereIn('whatsapp', $variants)
            ->where('created_at', '>=', now()->subMonths(6))
            ->latest('id')->first();
        if ($signup) self::linkSignup($signup, $c, null);
    }

    /**
     * Tautkan pendaftaran ke pelanggan: terapkan kupon (N bulan) & buat relasi referral
     * (+ diskon untuk yang diajak). Return daftar pesan hasil.
     */
    public static function linkSignup(PromoSignup $s, Customer $c, ?int $by = null, bool $force = false): array
    {
        $msgs = [];
        $couponApplied = false;
        if ($s->promo_code && ($coupon = self::findCoupon($s->promo_code))) {
            try {
                self::applyCouponToCustomer($coupon, $c, $by, $s->id, $force);
                $couponApplied = true;
                $msgs[] = "Kupon {$coupon->code} diterapkan.";
            } catch (\Throwable $e) {
                $msgs[] = "Kupon {$s->promo_code} gagal: " . $e->getMessage();
            }
        }
        if ($s->referral_code) {
            try {
                $msgs[] = self::createReferral($s->referral_code, $c, $s->id, $couponApplied, $force);
            } catch (\Throwable $e) {
                $msgs[] = "Referal {$s->referral_code} gagal: " . $e->getMessage();
            }
        }
        $s->forceFill([
            'status' => 'linked', 'customer_conn' => self::connOf($c), 'customer_id' => $c->id, 'linked_at' => now(),
            'note' => Str::limit(trim(($s->note ? $s->note . ' | ' : '') . implode(' ', $msgs)), 1000, ''),
        ])->save();
        return $msgs;
    }

    /** Buat relasi referral + diskon untuk yang diajak. */
    public static function createReferral(string $code, Customer $referee, ?int $signupId = null, bool $couponAlreadyApplied = false, bool $force = false): string
    {
        if ((string) self::setting('promo_referral_enabled') !== '1') return 'Program referal nonaktif.';
        $code = self::normalize($code);
        $referrer = self::findReferrer($code);
        if (!$referrer) throw new \RuntimeException('kode referal tidak ditemukan');
        $conn = self::connOf($referee);
        $refConn = self::connOf($referrer);
        if ($refConn !== $conn) throw new \RuntimeException('pengajak berada di perusahaan lain');
        if ((int) $referrer->id === (int) $referee->id) throw new \RuntimeException('tidak bisa mereferensikan diri sendiri');
        if (PromoReferral::where('conn', $conn)->where('referee_customer_id', $referee->id)->exists()) {
            return 'Pelanggan sudah tercatat sebagai referal.';
        }

        $ref = PromoReferral::create([
            'conn' => $conn, 'referrer_customer_id' => $referrer->id, 'referee_customer_id' => $referee->id,
            'code' => $code, 'signup_id' => $signupId, 'status' => 'pending',
        ]);
        $msg = "Referal dari {$referrer->name} tercatat.";

        // Diskon untuk yang diajak.
        $type = (string) self::setting('promo_referee_discount_type');
        $val  = (float) self::setting('promo_referee_discount_value');
        $months = max(1, (int) self::setting('promo_referee_discount_months'));
        if ($type !== 'none' && $val > 0) {
            $note = 'Referal ' . $code;
            if (!$couponAlreadyApplied) {
                try {
                    self::setCustomerDiscount($referee, $type, $val, $months, $note, $force);
                    $applied = true;
                } catch (\RuntimeException) {
                    $applied = false;
                }
            } else {
                $applied = false;
            }
            if ($applied) {
                $price = (float) ($referee->package?->price ?? 0);
                PromoRedemption::create([
                    'code' => $code, 'kind' => 'referral_referee', 'conn' => $conn, 'customer_id' => $referee->id,
                    'signup_id' => $signupId, 'method' => 'customer_discount',
                    'amount' => $type === 'percent' ? round($price * $val / 100) : $val, 'months' => $months,
                    'status' => 'applied', 'note' => 'Diskon yang diajak (' . self::refereeDiscountLabel() . ')',
                ]);
                $msg .= ' Diskon yang diajak dipasang.';
            } else {
                // Sudah ada diskon/kupon → jadikan kredit sekali potong (nilai 1 bulan).
                $price = (float) ($referee->package?->price ?? 0);
                $amt = $type === 'percent' ? round($price * $val / 100) : $val;
                if ($amt > 0) {
                    $credit = self::addCredit($referee, $amt, 'Diskon referal ' . $code, 'referral_referee', $ref->id);
                    PromoRedemption::create([
                        'code' => $code, 'kind' => 'referral_referee', 'conn' => $conn, 'customer_id' => $referee->id,
                        'signup_id' => $signupId, 'method' => 'credit', 'amount' => $amt, 'months' => 1,
                        'status' => 'applied', 'note' => 'Kredit diskon yang diajak #' . $credit->id,
                    ]);
                    $msg .= ' Diskon yang diajak dijadikan kredit.';
                }
            }
        }

        if ((string) self::setting('promo_referral_trigger') === 'installed') {
            self::rewardReferral($ref, null);
            $msg .= ' Reward pengajak diberikan.';
        }
        return $msg;
    }

    /** Hook Invoice::updated → status jadi lunas dengan pembayaran nyata. */
    public static function onInvoicePaid(Invoice $inv): void
    {
        if (!self::ready() || (float) $inv->paid_amount <= 0) return;
        $ref = PromoReferral::where('conn', self::connOf($inv))
            ->where('referee_customer_id', $inv->customer_id)->where('status', 'pending')->first();
        if ($ref) self::rewardReferral($ref, $inv);
    }

    /** Beri reward ke pengajak (idempotent: hanya dari status pending). */
    public static function rewardReferral(PromoReferral $ref, ?Invoice $trigger = null, bool $dryRun = false): ?string
    {
        $ref->refresh();
        if ($ref->status !== 'pending') return null;
        $referrer = $ref->referrer();
        $referee  = $ref->referee();
        if (!$referrer || !$referee) {
            if (!$dryRun) $ref->update(['status' => 'cancelled', 'note' => 'Pelanggan tidak ditemukan']);
            return 'batal: pelanggan tidak ditemukan';
        }

        $type = (string) self::setting('promo_referral_reward_type');
        if ($type === 'wallet' && !(class_exists(\App\Support\Features\Wallet::class) && method_exists(\App\Support\Features\Wallet::class, 'credit'))) {
            $type = 'discount'; // fallback bila fitur Saldo belum ada
        }
        $points = (int) self::setting('promo_referral_reward_points');
        $amount = (float) self::setting('promo_referral_reward_amount');
        $label  = $type === 'points' ? number_format($points, 0, ',', '.') . ' poin' : self::rupiah($amount);
        if ($dryRun) return "reward {$label} → {$referrer->name}";

        $desc = 'Reward referal: ' . $referee->name . ' bergabung';
        DB::connection(self::DB)->transaction(function () use ($ref, $referrer, $type, $points, $amount, $desc) {
            if ($type === 'points') {
                if ($points > 0) CustomerPointLog::award($referrer, $points, 'referral', $desc, null, (($__u = auth()->user()) instanceof \App\Models\User ? $__u->id : null));
                $val = $points;
            } elseif ($type === 'wallet') {
                \App\Support\Features\Wallet::credit($referrer, $amount, 'referral', $desc, 'promo_referral:' . $ref->id);
                $val = $amount;
            } else {
                $credit = self::addCredit($referrer, $amount, $desc, 'referral_reward', $ref->id);
                self::applyCredits($referrer);
                $val = $amount;
            }
            PromoRedemption::create([
                'code' => $ref->code, 'kind' => 'referral_reward', 'conn' => $ref->conn, 'customer_id' => $referrer->id,
                'method' => $type === 'points' ? 'points' : ($type === 'wallet' ? 'wallet' : 'credit'),
                'amount' => $val, 'status' => 'applied', 'note' => $desc,
            ]);
            $ref->update(['status' => 'rewarded', 'reward_type' => $type, 'reward_value' => $val, 'rewarded_at' => now()]);
        });

        if ((string) self::setting('promo_referral_wa') === '1') {
            $first = trim(Str::before((string) $referee->name, ' '));
            self::notifyWa($referrer, "Halo {$referrer->name}, terima kasih! Teman yang Anda ajak ({$first}) sudah bergabung. "
                . "Anda mendapat reward referal *{$label}*"
                . ($type === 'discount' ? ' sebagai potongan tagihan berikutnya' : '') . '.');
        }
        return "reward {$label} → {$referrer->name}";
    }

    // ── Kredit diskon ───────────────────────────────────────────────────────

    public static function addCredit(Customer $c, float $amount, string $note, string $source, ?int $sourceId = null): PromoCredit
    {
        return PromoCredit::create([
            'conn' => self::connOf($c), 'customer_id' => $c->id, 'amount' => $amount, 'original_amount' => $amount,
            'note' => Str::limit($note, 250, ''), 'source' => $source, 'source_id' => $sourceId, 'status' => 'pending',
        ]);
    }

    /**
     * Potongkan kredit pending pelanggan ke invoice belum lunas (terlama dulu, atau hanya $only).
     * Return total nominal yang dipotong.
     */
    public static function applyCredits(Customer $c, ?Invoice $only = null, bool $dryRun = false): float
    {
        $conn = self::connOf($c);
        $credits = PromoCredit::where('conn', $conn)->where('customer_id', $c->id)
            ->where('status', 'pending')->where('amount', '>', 0)->orderBy('id')->get();
        if ($credits->isEmpty()) return 0;

        $invoices = $only ? collect([$only]) : Invoice::on($conn)->where('customer_id', $c->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->whereRaw('total_amount - paid_amount > 0')
            ->orderBy('period_start')->orderBy('id')->get();

        $total = 0.0;
        foreach ($invoices as $inv) {
            if (!in_array($inv->status, ['unpaid', 'overdue', 'partial'], true)) continue;
            foreach ($credits as $cr) {
                if ($cr->status !== 'pending' || (float) $cr->amount <= 0) continue;
                $remaining = max(0, (float) $inv->total_amount - (float) $inv->paid_amount);
                if ($remaining <= 0) break;
                $use = min((float) $cr->amount, $remaining);
                if ($dryRun) { $total += $use; $cr->amount = (float) $cr->amount - $use; continue; }
                $applied = self::addInvoiceDiscount($inv, $use, 'Kredit promo: ' . Str::limit((string) $cr->note, 60, ''));
                if ($applied <= 0) continue;
                $left = round((float) $cr->amount - $applied, 2);
                $cr->update([
                    'amount' => $left, 'invoice_id' => $inv->id,
                    'status' => $left <= 0 ? 'applied' : 'pending', 'applied_at' => now(),
                ]);
                $total += $applied;
            }
        }
        return $total;
    }

    /** Hook Invoice::created — potong kredit setelah request/command selesai (tidak bentrok alur pembuatan). */
    public static function deferInvoice(Invoice $inv): void
    {
        if (!self::ready()) return;
        $conn = self::connOf($inv);
        $has = PromoCredit::where('conn', $conn)->where('customer_id', $inv->customer_id)->where('status', 'pending')->exists();
        if (!$has) return;
        self::$deferredInvoices[$conn . ':' . $inv->id] = [$conn, (int) $inv->id];
        if (!self::$terminatingHooked) {
            self::$terminatingHooked = true;
            app()->terminating(fn () => self::flushDeferred());
        }
    }

    public static function flushDeferred(): void
    {
        $list = self::$deferredInvoices;
        self::$deferredInvoices = [];
        foreach ($list as [$conn, $id]) {
            try {
                $inv = Invoice::on($conn)->find($id);
                if ($inv && $inv->customer_id && ($c = Customer::on($conn)->find($inv->customer_id))) {
                    self::applyCredits($c, $inv);
                }
            } catch (\Throwable $e) {
                Log::warning('[promo] apply credit gagal: ' . $e->getMessage());
            }
        }
    }

    // ── Notifikasi ──────────────────────────────────────────────────────────

    public static function notifyWa(Customer $c, string $msg): void
    {
        if (!$c->whatsapp) return;
        try {
            app(\App\Services\WhatsappService::class)->send((string) $c->whatsapp, $msg, null, 'promo_referral');
        } catch (\Throwable $e) {
            Log::info('[promo] WA gagal: ' . $e->getMessage());
        }
    }
}

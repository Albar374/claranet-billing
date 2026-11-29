<?php

namespace App\Support\Features\Audit;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use App\Support\Features\Collector\CollectorDeposit;
use App\Support\ResellerSetoran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan deteksi Audit & Anti-Kecurangan. Satu instance per pemindaian per koneksi (perusahaan).
 * Tiap metode grup mengembalikan jumlah temuan BARU, atau null bila saklar aturannya mati.
 *
 *  logs()       (a) diskon pelanggan/invoice besar, (b) invoice dihapus/dibatalkan + pembayaran
 *               dibatalkan/dihapus/dikurangi, (f) harga paket diturunkan / paket pelanggan diturunkan tanpa
 *               pengajuan — dari system_logs (AuditableObserver: nilai lama/baru + user) dalam jendela
 *               audit_lookback_hours. Aksi (b) & diskon invoice hanya yang dilakukan user (bukan sistem/cron).
 *  cash()       (c) tunai per user hari ini ≥ kelipatan rata-rata harian 30 hari & ≥ minimal; tunai dicatat di
 *               luar jam kerja (per user per hari).
 *  deposits()   (d) setoran kolektor kurang (selisih / pengakuan kurang), tunai kolektor belum disetor > N hari,
 *               setoran mitra (mode setoran) periode lalu terlambat & kurang (dicek sekali per hari).
 *  missingInvoices() (e) pelanggan aktif tanpa invoice bulan berjalan (mulai tanggal audit_missing_invoice_day),
 *               kecuali prabayar, sedang cuti, paket gratis (harga 0), punya tunggakan jatuh tempo (memang
 *               dilewati generate massal), pelanggan mitra yang baru bergabung bulan ini. Maks. 300 per pindai.
 *  duplicateRefs() (g) gateway_transaction_id yang sama dipakai > 1 pembayaran.
 */
final class AuditRules
{
    /** metode => label log. Urutan = urutan eksekusi. */
    public const GROUPS = [
        'logs'            => 'Log perubahan (diskon, hapus/batal, paket)',
        'cash'            => 'Tunai per user',
        'deposits'        => 'Setoran kolektor & mitra',
        'missingInvoices' => 'Pelanggan tanpa invoice',
        'duplicateRefs'   => 'Referensi pembayaran ganda',
    ];

    private const MISSING_LIMIT = 300;

    /** @var AuditFinding[] */
    private array $created = [];
    private Carbon $since;
    private array $userNames = [];

    public function __construct(private string $conn, private array $cfg)
    {
        $this->since = now()->subHours((int) $cfg['audit_lookback_hours']);
    }

    /** @return AuditFinding[] temuan baru dari pemindaian ini */
    public function created(): array
    {
        return $this->created;
    }

    private function add(array $f, bool $refresh = false): int
    {
        $m = Audit::record($f, $refresh);
        if ($m) {
            $this->created[] = $m;
            return 1;
        }
        return 0;
    }

    private function on(string $flag): bool
    {
        return !empty($this->cfg[$flag]);
    }

    private function db()
    {
        return DB::connection($this->conn);
    }

    private function has(string $table): bool
    {
        return Audit::hasTable($this->conn, $table);
    }

    private function userName(?int $id): string
    {
        if (!$id) return 'Sistem';
        if (!array_key_exists($id, $this->userNames)) {
            try {
                $this->userNames[$id] = (string) (User::query()->whereKey($id)->value('name') ?? "User #{$id}");
            } catch (\Throwable) {
                $this->userNames[$id] = "User #{$id}";
            }
        }
        return $this->userNames[$id];
    }

    private static function num(mixed $v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    private static function rp(float $v): string
    {
        return Audit::rp($v);
    }

    // ── (a)(b)(f) dari system_logs ──────────────────────────────────────────

    public function logs(): ?int
    {
        if (!$this->on('audit_rule_discount') && !$this->on('audit_rule_cancel') && !$this->on('audit_rule_package')) return null;
        if (!$this->has('system_logs')) return 0;

        $n = 0;
        $this->db()->table('system_logs')
            ->where('type', 'model_changed')
            ->whereIn('subject_type', [Invoice::class, Customer::class, Package::class, Payment::class])
            ->where('created_at', '>=', $this->since->toDateTimeString())
            ->select(['id', 'action', 'subject_type', 'subject_id', 'user_id', 'user_name', 'old_values', 'new_values', 'created_at'])
            ->chunkById(500, function ($rows) use (&$n) {
                foreach ($rows as $r) {
                    $n += $this->handleLog($r);
                }
            });
        return $n;
    }

    private function handleLog(object $r): int
    {
        $old = is_string($r->old_values) ? (json_decode($r->old_values, true) ?: []) : (array) ($r->old_values ?? []);
        $new = is_string($r->new_values) ? (json_decode($r->new_values, true) ?: []) : (array) ($r->new_values ?? []);
        $ctx = [
            'log_id'     => (int) $r->id,
            'action'     => (string) $r->action,
            'sid'        => (int) $r->subject_id,
            'actor_id'   => $r->user_id ? (int) $r->user_id : null,
            'actor_name' => $r->user_name ?: ($r->user_id ? "User #{$r->user_id}" : 'Sistem'),
            'at'         => Carbon::parse($r->created_at),
        ];

        return match ($r->subject_type) {
            Invoice::class  => $this->invoiceLog($ctx, $old, $new),
            Customer::class => $this->customerLog($ctx, $old, $new),
            Package::class  => $this->packageLog($ctx, $old, $new),
            Payment::class  => $this->paymentLog($ctx, $old, $new),
            default         => 0,
        };
    }

    private function base(array $ctx, string $rule, string $subjectType, string $period, array $f): array
    {
        return array_merge([
            'rule_key'      => $rule,
            'dedup_key'     => $rule . '|' . class_basename($subjectType) . '|' . $ctx['sid'] . '|' . $period,
            'subject_type'  => $subjectType,
            'subject_id'    => $ctx['sid'],
            'actor_user_id' => $ctx['actor_id'],
            'actor_name'    => $ctx['actor_name'],
            'period'        => $ctx['at']->toDateString(),
            'occurred_at'   => $ctx['at'],
        ], $f);
    }

    private function invoiceLog(array $ctx, array $old, array $new): int
    {
        $n = 0;
        $min = (float) $this->cfg['audit_cancel_min_amount'];

        // (b) Invoice dihapus oleh user.
        if ($ctx['action'] === 'deleted' && $this->on('audit_rule_cancel') && $ctx['actor_id']) {
            $total = self::num($old['total_amount'] ?? 0);
            $paid  = self::num($old['paid_amount'] ?? 0);
            $num   = (string) ($old['invoice_number'] ?? ('#' . $ctx['sid']));
            if (max($total, $paid) >= $min) {
                $n += $this->add($this->base($ctx, 'invoice_deleted', Invoice::class, 'del', [
                    'severity'      => ($paid > 0 || ($old['status'] ?? '') === 'paid') ? 'high' : 'medium',
                    'subject_label' => $num,
                    'customer_id'   => $old['customer_id'] ?? null,
                    'amount'        => $total,
                    'title'         => "Invoice {$num} dihapus oleh {$ctx['actor_name']}",
                    'details'       => [
                        'status_sebelum' => $old['status'] ?? null,
                        'total'          => self::rp($total),
                        'sudah_dibayar'  => self::rp($paid),
                        'periode'        => trim(($old['period_start'] ?? '') . ' s/d ' . ($old['period_end'] ?? '')),
                        'log_id'         => $ctx['log_id'],
                    ],
                ]));
            }
            return $n;
        }

        if (!in_array($ctx['action'], ['created', 'updated'], true)) return 0;
        $inv = null;
        $loadInv = function () use (&$inv, $ctx) {
            if ($inv === null) {
                $inv = $this->db()->table('invoices')->where('id', $ctx['sid'])->first() ?: false;
            }
            return $inv ?: null;
        };

        // (b) Invoice dibatalkan oleh user.
        if ($ctx['action'] === 'updated' && $this->on('audit_rule_cancel') && $ctx['actor_id']
            && ($new['status'] ?? null) === 'cancelled' && ($old['status'] ?? null) !== 'cancelled') {
            $row   = $loadInv();
            $total = self::num($row->total_amount ?? ($new['total_amount'] ?? 0));
            $paid  = self::num($old['paid_amount'] ?? ($row->paid_amount ?? 0));
            $num   = (string) ($row->invoice_number ?? ('#' . $ctx['sid']));
            if (max($total, $paid) >= $min) {
                $n += $this->add($this->base($ctx, 'invoice_cancelled', Invoice::class, 'log' . $ctx['log_id'], [
                    'severity'      => ($paid > 0 || ($old['status'] ?? '') === 'paid') ? 'high' : 'medium',
                    'subject_label' => $num,
                    'customer_id'   => $row->customer_id ?? null,
                    'amount'        => $total,
                    'title'         => "Invoice {$num} dibatalkan oleh {$ctx['actor_name']}",
                    'details'       => [
                        'status_sebelum' => $old['status'] ?? null,
                        'total'          => self::rp($total),
                        'sudah_dibayar'  => self::rp($paid),
                        'log_id'         => $ctx['log_id'],
                    ],
                ]));
            }
        }

        // (b) Pembayaran dibatalkan lewat InvoiceService::cancelPayment (penanda catatan "Pembayaran dibatalkan").
        if ($ctx['action'] === 'updated' && $this->on('audit_rule_cancel')
            && array_key_exists('paid_amount', $new) && self::num($new['paid_amount']) <= 0
            && self::num($old['paid_amount'] ?? 0) > 0
            && str_contains((string) ($new['notes'] ?? ''), 'Pembayaran dibatalkan')) {
            $paid = self::num($old['paid_amount']);
            $row  = $loadInv();
            $num  = (string) ($row->invoice_number ?? ('#' . $ctx['sid']));
            $reason = '';
            foreach (array_reverse(preg_split('/\r?\n/', (string) $new['notes']) ?: []) as $line) {
                if (str_contains($line, 'Pembayaran dibatalkan')) { $reason = trim($line); break; }
            }
            if ($paid >= $min) {
                $n += $this->add($this->base($ctx, 'payment_cancelled', Invoice::class, 'log' . $ctx['log_id'], [
                    'severity'      => 'high',
                    'subject_label' => $num,
                    'customer_id'   => $row->customer_id ?? null,
                    'amount'        => $paid,
                    'title'         => "Pembayaran {$num} (" . self::rp($paid) . ") dibatalkan oleh {$ctx['actor_name']}",
                    'details'       => [
                        'status_sebelum' => $old['status'] ?? null,
                        'status_sesudah' => $new['status'] ?? null,
                        'dibatalkan'     => self::rp($paid),
                        'keterangan'     => mb_substr($reason, 0, 250),
                        'log_id'         => $ctx['log_id'],
                    ],
                ]));
            }
        }

        // (a) Diskon invoice manual besar (oleh user; diskon profil pelanggan dicek di aturan pelanggan).
        if ($this->on('audit_rule_discount') && $ctx['actor_id'] && array_key_exists('discount_amount', $new)) {
            $newD = self::num($new['discount_amount']);
            $oldD = self::num($old['discount_amount'] ?? 0);
            if ($newD > $oldD + 0.5) {
                $n += $this->invoiceDiscount($ctx, $loadInv(), $new, $newD, $oldD);
            }
        }
        return $n;
    }

    private function invoiceDiscount(array $ctx, ?object $inv, array $new, float $newD, float $oldD): int
    {
        $subtotal = self::num($inv->subtotal ?? ($new['subtotal'] ?? 0));
        $adminFee = self::num($inv->admin_fee ?? ($new['admin_fee'] ?? 0));
        $base = $subtotal + $adminFee;
        if ($base <= 0) $base = self::num($inv->total_amount ?? ($new['total_amount'] ?? 0)) + $newD;
        $pct = $base > 0 ? round($newD / $base * 100, 1) : 100.0;

        $limitPct = (float) $this->cfg['audit_discount_percent'];
        $limitRp  = (float) $this->cfg['audit_discount_amount'];
        if (!(($limitPct > 0 && $pct >= $limitPct) || ($limitRp > 0 && $newD >= $limitRp))) return 0;

        $customerId = (int) ($inv->customer_id ?? ($new['customer_id'] ?? 0));
        // Diskon yang sama persis dengan profil diskon pelanggan → sudah diawasi aturan diskon pelanggan.
        if ($inv && $customerId) {
            try {
                $c = Customer::on($this->conn)->find($customerId);
                if ($c && $inv->period_start && $c->isDiscountActiveFor(Carbon::parse($inv->period_start))) {
                    $prof = $c->resolveDiscount(Carbon::parse($inv->period_start), $subtotal);
                    if (abs((float) $prof['amount'] - $newD) < 1) return 0;
                }
            } catch (\Throwable) {}
        }

        $num = (string) ($inv->invoice_number ?? ($new['invoice_number'] ?? ('#' . $ctx['sid'])));
        return $this->add($this->base($ctx, 'discount_invoice', Invoice::class, 'd' . (int) round($newD), [
            'severity'      => ($pct >= 100 || ($limitPct > 0 && $pct >= 2 * $limitPct)) ? 'high' : 'medium',
            'subject_label' => $num,
            'customer_id'   => $customerId ?: null,
            'amount'        => $newD,
            'title'         => "Diskon {$pct}% (" . self::rp($newD) . ") pada invoice {$num} oleh {$ctx['actor_name']}",
            'details'       => [
                'diskon'          => self::rp($newD),
                'diskon_sebelum'  => self::rp($oldD),
                'persen'          => $pct . '%',
                'dasar'           => self::rp($base),
                'catatan_diskon'  => (string) ($inv->discount_note ?? ($new['discount_note'] ?? '')),
                'batas'           => $limitPct . '% / ' . self::rp($limitRp),
                'log_id'          => $ctx['log_id'],
            ],
        ]));
    }

    private function customerLog(array $ctx, array $old, array $new): int
    {
        $n = 0;
        if (!in_array($ctx['action'], ['created', 'updated'], true)) return 0;

        // (a) Diskon profil pelanggan besar.
        if ($this->on('audit_rule_discount')
            && (array_key_exists('discount_value', $new) || array_key_exists('discount_type', $new))) {
            $n += $this->customerDiscount($ctx);
        }

        // (f) Paket pelanggan diturunkan ke paket lebih murah tanpa pengajuan ubah paket.
        if ($ctx['action'] === 'updated' && $this->on('audit_rule_package')
            && array_key_exists('package_id', $new) && !empty($old['package_id']) && !empty($new['package_id'])
            && (int) $old['package_id'] !== (int) $new['package_id']) {
            $n += $this->customerDowngrade($ctx, (int) $old['package_id'], (int) $new['package_id']);
        }
        return $n;
    }

    private function customerDiscount(array $ctx): int
    {
        $c = $this->db()->table('customers')->leftJoin('packages', 'packages.id', '=', 'customers.package_id')
            ->where('customers.id', $ctx['sid'])
            ->first(['customers.id', 'customers.customer_id as code', 'customers.name', 'customers.discount_type',
                'customers.discount_value', 'customers.discount_period_to', 'customers.discount_note', 'packages.price as package_price']);
        if (!$c || !$c->discount_type || self::num($c->discount_value) <= 0) return 0;
        if ($c->discount_period_to && Carbon::parse($c->discount_period_to)->startOfMonth()->lt(now()->startOfMonth())) return 0;

        $value = self::num($c->discount_value);
        $price = self::num($c->package_price);
        if ($c->discount_type === 'percentage') {
            $pct = $value;
            $rp  = round($price * $value / 100, 2);
        } else {
            $rp  = $value;
            $pct = $price > 0 ? round($value / $price * 100, 1) : 100.0;
        }
        $limitPct = (float) $this->cfg['audit_discount_percent'];
        $limitRp  = (float) $this->cfg['audit_discount_amount'];
        if (!(($limitPct > 0 && $pct >= $limitPct) || ($limitRp > 0 && $rp >= $limitRp))) return 0;

        $label = trim(($c->code ? $c->code . ' · ' : '') . $c->name);
        return $this->add($this->base($ctx, 'discount_customer', Customer::class, $c->discount_type . ':' . $value, [
            'severity'      => ($pct >= 100 || ($limitPct > 0 && $pct >= 2 * $limitPct)) ? 'high' : 'medium',
            'subject_label' => $label,
            'customer_id'   => (int) $c->id,
            'amount'        => $rp,
            'period'        => now()->format('Y-m'),
            'title'         => "Diskon pelanggan {$c->name} " . ($c->discount_type === 'percentage' ? "{$value}%" : self::rp($value)) . " / bulan oleh {$ctx['actor_name']}",
            'details'       => [
                'tipe'         => $c->discount_type === 'percentage' ? 'Persentase' : 'Nominal',
                'nilai'        => $c->discount_type === 'percentage' ? $value . '%' : self::rp($value),
                'per_bulan'    => self::rp($rp),
                'persen_paket' => $pct . '%',
                'harga_paket'  => self::rp($price),
                'berlaku_s_d'  => $c->discount_period_to ?: 'Selamanya',
                'catatan'      => (string) ($c->discount_note ?? ''),
                'log_id'       => $ctx['log_id'],
            ],
        ]));
    }

    private function customerDowngrade(array $ctx, int $fromPkg, int $toPkg): int
    {
        $prices = $this->db()->table('packages')->whereIn('id', [$fromPkg, $toPkg])->get(['id', 'name', 'price'])->keyBy('id');
        $from = $prices[$fromPkg] ?? null;
        $to   = $prices[$toPkg] ?? null;
        if (!$from || !$to) return 0;
        $diff = self::num($from->price) - self::num($to->price);
        if ($diff < 0.5) return 0;

        // Ada pengajuan ubah paket yang diterapkan di sekitar waktu perubahan → wajar.
        if ($this->has('package_change_requests')) {
            $req = $this->db()->table('package_change_requests')
                ->where('customer_id', $ctx['sid'])->where('to_package_id', $toPkg)
                ->whereIn('status', ['applied', 'processing'])
                ->whereBetween('updated_at', [$ctx['at']->copy()->subDays(2)->toDateTimeString(), $ctx['at']->copy()->addDay()->toDateTimeString()])
                ->exists();
            if ($req) return 0;
        }

        $c = $this->db()->table('customers')->where('id', $ctx['sid'])->first(['id', 'customer_id', 'name']);
        $name = $c->name ?? ('#' . $ctx['sid']);
        return $this->add($this->base($ctx, 'package_downgrade', Customer::class, 'log' . $ctx['log_id'], [
            'severity'      => 'medium',
            'subject_label' => trim((($c->customer_id ?? '') ? $c->customer_id . ' · ' : '') . $name),
            'customer_id'   => $ctx['sid'],
            'amount'        => $diff,
            'title'         => "Paket {$name} diturunkan {$from->name} → {$to->name} oleh {$ctx['actor_name']}",
            'details'       => [
                'paket_lama'   => $from->name . ' (' . self::rp(self::num($from->price)) . ')',
                'paket_baru'   => $to->name . ' (' . self::rp(self::num($to->price)) . ')',
                'selisih'      => self::rp($diff) . ' / bulan',
                'pengajuan'    => 'Tidak ada pengajuan ubah paket yang diterapkan',
                'log_id'       => $ctx['log_id'],
            ],
        ]));
    }

    private function packageLog(array $ctx, array $old, array $new): int
    {
        if ($ctx['action'] !== 'updated' || !$this->on('audit_rule_package')) return 0;
        if (!array_key_exists('price', $new) || !array_key_exists('price', $old)) return 0;
        $oldP = self::num($old['price']);
        $newP = self::num($new['price']);
        $diff = $oldP - $newP;
        if ($diff < 0.5) return 0;

        $pkg = $this->db()->table('packages')->where('id', $ctx['sid'])->first(['id', 'name']);
        $active = (int) $this->db()->table('customers')->where('package_id', $ctx['sid'])->where('status', 'active')->count();
        $name = $pkg->name ?? ($new['name'] ?? ('#' . $ctx['sid']));
        return $this->add($this->base($ctx, 'package_price_down', Package::class, 'log' . $ctx['log_id'], [
            'severity'      => $active > 0 ? 'medium' : 'low',
            'subject_label' => $name,
            'amount'        => $diff * max(1, $active),
            'title'         => "Harga paket {$name} diturunkan " . self::rp($oldP) . ' → ' . self::rp($newP) . " oleh {$ctx['actor_name']}",
            'details'       => [
                'harga_lama'         => self::rp($oldP),
                'harga_baru'         => self::rp($newP),
                'pelanggan_aktif'    => $active,
                'dampak_per_bulan'   => self::rp($diff * $active),
                'log_id'             => $ctx['log_id'],
            ],
        ]));
    }

    private function paymentLog(array $ctx, array $old, array $new): int
    {
        if (!$this->on('audit_rule_cancel')) return 0;
        $min = (float) $this->cfg['audit_cancel_min_amount'];

        if ($ctx['action'] === 'deleted') {
            $amount = self::num($old['amount'] ?? 0);
            if ($amount <= 0 || $amount < $min) return 0;
            $num = (string) ($old['payment_number'] ?? ('#' . $ctx['sid']));
            $invNum = !empty($old['invoice_id'])
                ? (string) ($this->db()->table('invoices')->where('id', (int) $old['invoice_id'])->value('invoice_number') ?? '')
                : '';
            return $this->add($this->base($ctx, 'payment_cancelled', Payment::class, 'del', [
                'severity'      => 'high',
                'subject_label' => $num,
                'customer_id'   => $old['customer_id'] ?? null,
                'amount'        => $amount,
                'title'         => "Pembayaran {$num} (" . self::rp($amount) . ") dihapus oleh {$ctx['actor_name']}",
                'details'       => [
                    'invoice'  => $invNum ?: ('#' . ($old['invoice_id'] ?? '-')),
                    'metode'   => $old['method'] ?? null,
                    'nominal'  => self::rp($amount),
                    'dicatat'  => $old['created_at'] ?? null,
                    'log_id'   => $ctx['log_id'],
                ],
            ]));
        }

        if ($ctx['action'] === 'updated' && array_key_exists('amount', $new) && array_key_exists('amount', $old)) {
            $diff = self::num($old['amount']) - self::num($new['amount']);
            if ($diff < 0.5 || $diff < $min) return 0;
            $p = $this->db()->table('payments')->where('id', $ctx['sid'])->first(['payment_number', 'customer_id', 'method']);
            $num = (string) ($p->payment_number ?? ('#' . $ctx['sid']));
            return $this->add($this->base($ctx, 'payment_cancelled', Payment::class, 'log' . $ctx['log_id'], [
                'severity'      => 'high',
                'subject_label' => $num,
                'customer_id'   => $p->customer_id ?? null,
                'amount'        => $diff,
                'title'         => "Nominal pembayaran {$num} dikurangi " . self::rp(self::num($old['amount'])) . ' → ' . self::rp(self::num($new['amount'])) . " oleh {$ctx['actor_name']}",
                'details'       => [
                    'nominal_lama' => self::rp(self::num($old['amount'])),
                    'nominal_baru' => self::rp(self::num($new['amount'])),
                    'metode'       => $p->method ?? null,
                    'log_id'       => $ctx['log_id'],
                ],
            ]));
        }
        return 0;
    }

    // ── (c) Tunai per user ──────────────────────────────────────────────────

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);
        return $h * 60 + $m;
    }

    public function cash(): ?int
    {
        if (!$this->on('audit_rule_cash')) return null;
        if (!$this->has('payments')) return 0;
        $n = 0;
        $today = now()->startOfDay();

        // Lonjakan: total tunai hari ini vs rata-rata hari aktif 30 hari sebelumnya.
        $mult = (float) $this->cfg['audit_cash_multiplier'];
        $min  = (float) $this->cfg['audit_cash_min_amount'];
        $todayRows = $this->db()->table('payments')
            ->where('method', 'cash')->whereNotNull('received_by')
            ->where('created_at', '>=', $today->toDateTimeString())
            ->groupBy('received_by')
            ->selectRaw('received_by, SUM(amount) as total, COUNT(*) as cnt')
            ->get();
        foreach ($todayRows as $row) {
            $uid = (int) $row->received_by;
            $total = (float) $row->total;
            if ($total < $min || $total <= 0) continue;
            $hist = $this->db()->table('payments')
                ->where('method', 'cash')->where('received_by', $uid)
                ->where('created_at', '>=', $today->copy()->subDays(30)->toDateTimeString())
                ->where('created_at', '<', $today->toDateTimeString())
                ->selectRaw('COUNT(DISTINCT DATE(created_at)) as days, COALESCE(SUM(amount), 0) as total')
                ->first();
            $days = (int) ($hist->days ?? 0);
            if ($days < 3) continue; // riwayat terlalu sedikit untuk rata-rata
            $avg = (float) $hist->total / $days;
            if ($avg <= 0 || $total < $mult * $avg) continue;

            $name = $this->userName($uid);
            $n += $this->add([
                'rule_key'      => 'cash_spike',
                'severity'      => $total >= 2 * $mult * $avg ? 'high' : 'medium',
                'dedup_key'     => 'cash_spike|User|' . $uid . '|' . $today->toDateString(),
                'subject_type'  => User::class,
                'subject_id'    => $uid,
                'subject_label' => $name,
                'actor_user_id' => $uid,
                'actor_name'    => $name,
                'amount'        => $total,
                'period'        => $today->toDateString(),
                'title'         => "Tunai {$name} hari ini " . self::rp($total) . ' (' . round($total / $avg, 1) . '× rata-rata)',
                'details'       => [
                    'tunai_hari_ini'  => self::rp($total),
                    'jumlah_transaksi'=> (int) $row->cnt,
                    'rata_rata_harian'=> self::rp($avg),
                    'hari_aktif_30h'  => $days,
                    'kelipatan_batas' => $mult . '×',
                ],
                'occurred_at'   => now(),
            ], true);
        }

        // Di luar jam kerja (per user per hari).
        $start = self::minutes($this->cfg['audit_work_start']);
        $end   = self::minutes($this->cfg['audit_work_end']);
        if ($start !== $end) {
            $groups = [];
            $this->db()->table('payments')
                ->where('method', 'cash')->whereNotNull('received_by')
                ->where('created_at', '>=', $this->since->toDateTimeString())
                ->select(['id', 'payment_number', 'amount', 'received_by', 'created_at'])
                ->orderBy('id')->limit(5000)->get()
                ->each(function ($p) use (&$groups, $start, $end) {
                    $t = Carbon::parse($p->created_at);
                    $m = $t->hour * 60 + $t->minute;
                    $inside = $start < $end ? ($m >= $start && $m < $end) : ($m >= $start || $m < $end);
                    if ($inside) return;
                    $k = (int) $p->received_by . '|' . $t->toDateString();
                    $groups[$k]['uid'] = (int) $p->received_by;
                    $groups[$k]['date'] = $t->toDateString();
                    $groups[$k]['sum'] = ($groups[$k]['sum'] ?? 0) + (float) $p->amount;
                    $groups[$k]['items'][] = $p->payment_number . ' ' . $t->format('H:i') . ' ' . self::rp((float) $p->amount);
                });
            foreach ($groups as $g) {
                $name = $this->userName($g['uid']);
                $cnt = count($g['items']);
                $n += $this->add([
                    'rule_key'      => 'cash_after_hours',
                    'severity'      => $g['sum'] >= (float) $this->cfg['audit_cash_min_amount'] && (float) $this->cfg['audit_cash_min_amount'] > 0 ? 'medium' : 'low',
                    'dedup_key'     => 'cash_after_hours|User|' . $g['uid'] . '|' . $g['date'],
                    'subject_type'  => User::class,
                    'subject_id'    => $g['uid'],
                    'subject_label' => $name,
                    'actor_user_id' => $g['uid'],
                    'actor_name'    => $name,
                    'amount'        => $g['sum'],
                    'period'        => $g['date'],
                    'title'         => "{$cnt} pembayaran tunai dicatat {$name} di luar jam kerja (" . Carbon::parse($g['date'])->format('d/m/Y') . ')',
                    'details'       => [
                        'jam_kerja'    => $this->cfg['audit_work_start'] . '–' . $this->cfg['audit_work_end'],
                        'jumlah'       => $cnt,
                        'total'        => self::rp($g['sum']),
                        'pembayaran'   => array_slice($g['items'], 0, 20),
                    ],
                    'occurred_at'   => now(),
                ], true);
            }
        }
        return $n;
    }

    // ── (d) Setoran kolektor & mitra ────────────────────────────────────────

    public function deposits(): ?int
    {
        if (!$this->on('audit_rule_deposit')) return null;
        $n = 0;
        $tol = (float) $this->cfg['audit_deposit_tolerance'];

        if ($this->has('collector_deposits') && $this->has('collector_visits')) {
            $rows = $this->db()->table('collector_deposits')
                ->where('deposit_date', '>=', now()->subDays(30)->toDateString())
                ->whereIn('status', ['pending', 'approved'])
                ->get(['id', 'number', 'user_id', 'deposit_date', 'collections_count', 'expected_amount', 'declared_amount', 'received_amount', 'variance', 'status', 'note', 'review_note', 'reviewed_by']);
            foreach ($rows as $d) {
                $expected = (float) $d->expected_amount;
                if ($d->status === 'approved') {
                    $short = $d->variance !== null ? -(float) $d->variance : $expected - (float) $d->received_amount;
                } else {
                    $short = $expected - (float) $d->declared_amount;
                }
                if ($short <= $tol || $short <= 0) continue;
                $name = $this->userName((int) $d->user_id);
                $num = $d->number ?: ('#' . $d->id);
                $n += $this->add([
                    'rule_key'      => 'collector_shortfall',
                    'severity'      => $d->status === 'approved' ? 'high' : 'medium',
                    'dedup_key'     => 'collector_shortfall|CollectorDeposit|' . $d->id,
                    'subject_type'  => CollectorDeposit::class,
                    'subject_id'    => (int) $d->id,
                    'subject_label' => $num,
                    'actor_user_id' => (int) $d->user_id,
                    'actor_name'    => $name,
                    'amount'        => $short,
                    'period'        => (string) $d->deposit_date,
                    'title'         => "Setoran {$num} kolektor {$name} kurang " . self::rp($short) . ($d->status === 'approved' ? '' : ' (menunggu)'),
                    'details'       => [
                        'status'          => $d->status,
                        'tagihan'         => (int) $d->collections_count,
                        'tertagih'        => self::rp($expected),
                        'diakui_kolektor' => self::rp((float) $d->declared_amount),
                        'diterima_kasir'  => $d->received_amount !== null ? self::rp((float) $d->received_amount) : '-',
                        'catatan'         => trim((string) $d->note . ' ' . (string) $d->review_note),
                    ],
                    'occurred_at'   => Carbon::parse($d->deposit_date),
                ], true);
            }

            $cutoff = now()->subDays((int) $this->cfg['audit_deposit_max_days'])->toDateTimeString();
            $late = $this->db()->table('collector_visits')
                ->where('outcome', 'paid')->whereNull('deposit_id')
                ->where(fn ($q) => $q->where('visited_at', '<', $cutoff)
                    ->orWhere(fn ($w) => $w->whereNull('visited_at')->where('created_at', '<', $cutoff)))
                ->groupBy('user_id')
                ->selectRaw('user_id, COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total, MIN(COALESCE(visited_at, created_at)) as oldest')
                ->get();
            foreach ($late as $v) {
                if ((float) $v->total <= $tol) continue;
                $name = $this->userName((int) $v->user_id);
                $oldest = Carbon::parse($v->oldest);
                $n += $this->add([
                    'rule_key'      => 'collector_undeposited',
                    'severity'      => 'medium',
                    'dedup_key'     => 'collector_undeposited|User|' . (int) $v->user_id . '|' . $oldest->toDateString(),
                    'subject_type'  => User::class,
                    'subject_id'    => (int) $v->user_id,
                    'subject_label' => $name,
                    'actor_user_id' => (int) $v->user_id,
                    'actor_name'    => $name,
                    'amount'        => (float) $v->total,
                    'period'        => $oldest->toDateString(),
                    'title'         => "Tunai {$name} " . self::rp((float) $v->total) . " ({$v->cnt} tagihan) belum disetor sejak " . $oldest->format('d/m/Y'),
                    'details'       => [
                        'tagihan'           => (int) $v->cnt,
                        'total'             => self::rp((float) $v->total),
                        'tertua'            => $oldest->format('d/m/Y H:i'),
                        'batas_hari'        => (int) $this->cfg['audit_deposit_max_days'],
                    ],
                    'occurred_at'   => $oldest,
                ], true);
            }
        }

        // Setoran mitra (mode setoran): periode 1–2 bulan lalu yang terlambat & masih kurang. Sekali per hari.
        if ($this->has('reseller_deposits') && Schema::connection($this->conn)->hasColumn('resellers', 'revenue_mode')
            && Cache::add('audit-reseller:' . $this->conn . ':' . now()->toDateString(), 1, now()->addDays(2))) {
            foreach (Reseller::query()->where('revenue_mode', Reseller::MODE_SETORAN)->get() as $r) {
                foreach ([1, 2] as $back) {
                    $period = now()->startOfMonth()->subMonthsNoOverflow($back)->format('Y-m');
                    try {
                        $s = ResellerSetoran::periodSummary($r, $period);
                    } catch (\Throwable) {
                        continue;
                    }
                    if (($s['status'] ?? '') !== 'terlambat' || (float) $s['outstanding'] <= $tol) continue;
                    $n += $this->add([
                        'rule_key'      => 'reseller_setoran',
                        'severity'      => 'medium',
                        'dedup_key'     => 'reseller_setoran|Reseller|' . $r->id . '|' . $period,
                        'subject_type'  => Reseller::class,
                        'subject_id'    => (int) $r->id,
                        'subject_label' => (string) $r->name,
                        'amount'        => (float) $s['outstanding'],
                        'period'        => $period,
                        'title'         => "Setoran mitra {$r->name} {$s['label']} kurang " . self::rp((float) $s['outstanding']) . ' (lewat jatuh tempo)',
                        'details'       => [
                            'kewajiban'   => self::rp((float) $s['obligation']['amount']),
                            'disetujui'   => self::rp((float) $s['approved']),
                            'menunggu'    => self::rp((float) $s['pending']),
                            'kurang'      => self::rp((float) $s['outstanding']),
                            'jatuh_tempo' => $s['due_date']->format('d/m/Y'),
                        ],
                        'occurred_at'   => $s['due_date'],
                    ], true);
                }
            }
        }
        return $n;
    }

    // ── (e) Pelanggan aktif tanpa invoice bulan berjalan ────────────────────

    public function missingInvoices(): ?int
    {
        if (!$this->on('audit_rule_missing_invoice')) return null;
        if (now()->day < (int) $this->cfg['audit_missing_invoice_day']) return 0;

        $start = now()->startOfMonth();
        $end   = now()->endOfMonth();
        $period = $start->format('Y-m');
        $schema = Schema::connection($this->conn);

        $q = Customer::on($this->conn)
            ->where('status', 'active')
            ->whereHas('package', fn ($p) => $p->where('price', '>', 0))
            ->whereDoesntHave('invoices', fn ($w) => $w->where('status', '!=', 'cancelled')
                ->where('period_start', '<=', $end->toDateString())
                ->where('period_end', '>=', $start->toDateString()))
            // Punya tagihan jatuh tempo belum lunas → memang dilewati generate massal.
            ->whereDoesntHave('invoices', fn ($w) => $w->whereNotIn('status', ['paid', 'verified', 'cancelled'])
                ->whereDate('due_date', '<', today()->toDateString()))
            // Pelanggan mitra yang baru bergabung bulan ini → dilewati generate massal.
            ->where(fn ($w) => $w->whereNull('reseller_id')->orWhereNull('join_date')->orWhere('join_date', '<', $start->toDateString()));
        if ($schema->hasColumn('customers', 'billing_type')) {
            $q->where(fn ($w) => $w->whereNull('billing_type')->orWhere('billing_type', '!=', 'prepaid'));
        }
        if ($this->has('subscription_holds')) {
            $q->whereNotIn('id', fn ($s) => $s->select('customer_id')->from('subscription_holds')->where('status', 'active'));
        }

        $n = 0;
        foreach ($q->with('package:id,name,price')->orderBy('id')->limit(self::MISSING_LIMIT)
                     ->get(['id', 'customer_id', 'name', 'package_id', 'reseller_id', 'join_date']) as $c) {
            $price = (float) ($c->package?->price ?? 0);
            $n += $this->add([
                'rule_key'      => 'missing_invoice',
                'severity'      => 'medium',
                'dedup_key'     => 'missing_invoice|Customer|' . $c->id . '|' . $period,
                'subject_type'  => Customer::class,
                'subject_id'    => (int) $c->id,
                'subject_label' => trim(($c->customer_id ? $c->customer_id . ' · ' : '') . $c->name),
                'customer_id'   => (int) $c->id,
                'amount'        => $price,
                'period'        => $period,
                'title'         => "Pelanggan aktif {$c->name} belum punya invoice " . $start->locale('id')->isoFormat('MMMM YYYY'),
                'details'       => [
                    'paket'      => $c->package?->name,
                    'harga'      => self::rp($price),
                    'mitra'      => $c->reseller_id ? 'Ya (#' . $c->reseller_id . ')' : 'Tidak',
                    'bergabung'  => $c->join_date ? Carbon::parse($c->join_date)->format('d/m/Y') : '-',
                ],
                'occurred_at'   => now(),
            ]);
        }
        return $n;
    }

    // ── (g) Referensi pembayaran ganda ──────────────────────────────────────

    public function duplicateRefs(): ?int
    {
        if (!$this->on('audit_rule_duplicate_ref')) return null;
        if (!$this->has('payments')) return 0;
        $n = 0;
        $dups = $this->db()->table('payments')
            ->whereNotNull('gateway_transaction_id')->where('gateway_transaction_id', '!=', '')
            ->where('created_at', '>=', now()->subDays((int) $this->cfg['audit_duplicate_days'])->toDateTimeString())
            ->groupBy('gateway_transaction_id')
            ->havingRaw('COUNT(*) > 1')
            ->selectRaw('gateway_transaction_id as ref, COUNT(*) as cnt, MIN(id) as first_id')
            ->limit(200)->get();
        foreach ($dups as $d) {
            $pays = $this->db()->table('payments')->where('gateway_transaction_id', $d->ref)->orderBy('id')
                ->get(['id', 'payment_number', 'invoice_id', 'customer_id', 'amount', 'method', 'received_by', 'created_at']);
            if ($pays->count() < 2) continue;
            $first = $pays->first();
            $excess = (float) $pays->slice(1)->sum(fn ($p) => (float) $p->amount);
            $invNums = $this->db()->table('invoices')->whereIn('id', $pays->pluck('invoice_id')->filter()->unique()->all())->pluck('invoice_number', 'id');
            $actor = $pays->pluck('received_by')->filter()->last();
            $n += $this->add([
                'rule_key'      => 'duplicate_reference',
                'severity'      => 'high',
                'dedup_key'     => 'duplicate_reference|Payment|' . (int) $first->id . '|' . substr(sha1((string) $d->ref), 0, 16),
                'subject_type'  => Payment::class,
                'subject_id'    => (int) $first->id,
                'subject_label' => (string) $first->payment_number,
                'customer_id'   => $first->customer_id ? (int) $first->customer_id : null,
                'actor_user_id' => $actor ? (int) $actor : null,
                'actor_name'    => $actor ? $this->userName((int) $actor) : 'Sistem / gateway',
                'amount'        => $excess,
                'period'        => Carbon::parse($first->created_at)->toDateString(),
                'title'         => 'Referensi ' . mb_substr((string) $d->ref, 0, 60) . " dipakai {$pays->count()} pembayaran",
                'details'       => [
                    'referensi'  => (string) $d->ref,
                    'kelebihan'  => self::rp($excess),
                    'pembayaran' => $pays->map(fn ($p) => $p->payment_number . ' · ' . ($invNums[$p->invoice_id] ?? ('inv #' . $p->invoice_id))
                        . ' · ' . $p->method . ' · ' . self::rp((float) $p->amount) . ' · ' . $p->created_at)->values()->all(),
                ],
                'occurred_at'   => Carbon::parse($pays->last()->created_at),
            ], true);
        }
        return $n;
    }
}

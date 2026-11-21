<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Invoice extends Model {
    protected $fillable = ['invoice_number','public_token','customer_id','package_id','period_start','period_end','invoice_date','due_date','due_at','pending_due_date','subtotal','tax_percent','tax_amount','discount_amount','discount_note','admin_fee','total_amount','paid_amount','status','payment_method','payment_gateway','gateway_transaction_id','gateway_payment_url','gateway_order_id','gateway_order_id_history','gateway_expires_at','gateway_bank_code','gateway_va_number','notes','is_new_customer','is_manual','manual_type','created_by','paid_at','wa_notified_at'];
    protected $casts = ['period_start'=>'date','period_end'=>'date','invoice_date'=>'date','due_date'=>'date','due_at'=>'datetime','pending_due_date'=>'date','paid_at'=>'datetime','wa_notified_at'=>'datetime','gateway_expires_at'=>'datetime','gateway_order_id_history'=>'array','is_new_customer'=>'boolean','is_manual'=>'boolean','subtotal'=>'decimal:2','tax_amount'=>'decimal:2','discount_amount'=>'decimal:2','admin_fee'=>'decimal:2','total_amount'=>'decimal:2','paid_amount'=>'decimal:2'];
    protected static function boot()
    {
        parent::boot();

        // Auto-lunas: invoice bernominal 0 (mis. diskon 100%) tak bisa "dibayar" lewat
        // gateway/pay(), jadi tandai langsung 'paid' supaya tidak menggantung 'unpaid'
        // selamanya (dan tidak memicu overdue/isolir). Kecuali sengaja 'cancelled'.
        // Pakai 'saving' agar berlaku saat CREATE maupun UPDATE (mis. edit invoice yang
        // diberi diskon sampai total 0 lewat InvoiceController::update).
        static::saving(function (Invoice $invoice) {
            if ((float) $invoice->total_amount <= 0 && $invoice->status !== 'cancelled') {
                $invoice->status      = 'paid';
                $invoice->paid_amount = $invoice->total_amount ?? 0;
                $invoice->paid_at     = $invoice->paid_at ?? now();
            }
        });
    }

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function package(): BelongsTo { return $this->belongsTo(Package::class); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function items(): HasMany { return $this->hasMany(InvoiceItem::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }

    /** True jika invoice punya pembayaran titip bayar (settled atau belum). */
    public function getHasTitipAttribute(): bool { return $this->payments->contains(fn($p) => $p->is_titip); }
    /** Pembayaran titip yang belum disetor (untuk tombol "Terima Uang"). Null jika tidak ada. */
    public function getUnsettledTitipPaymentAttribute(): ?Payment { return $this->payments->first(fn($p) => $p->is_titip && empty($p->titip_settled_at)); }
    /** Pembayaran titip yang sudah disetor (untuk tombol "Batalkan Terima Uang"). Null jika tidak ada. */
    public function getSettledTitipPaymentAttribute(): ?Payment { return $this->payments->first(fn($p) => $p->is_titip && !empty($p->titip_settled_at)); }
    public static function generateNumber(bool $reseller = false): string {
        $prefix = static::companyPrefix($reseller);
        $date   = now()->format('Ym');
        do {
            $seq    = str_pad(random_int(1, 99999), 5, '0', STR_PAD_LEFT);
            $number = "$prefix-$date-$seq";
        } while (static::existsAcrossCompanies($number));
        return $number;
    }

    /**
     * Prefix nomor invoice yang MEMBEDAKAN perusahaan, supaya nomor A & B tak pernah bentrok
     * (mis. generate massal yang sekuensial per-DB). Perusahaan A → "INV-PDW", B → "INV-PGT".
     * Kode perusahaan diambil dari koneksi default aktif (tempat invoice akan disimpan):
     * mysql_b = Perusahaan B (PGT), selain itu = Perusahaan A (PDW).
     *
     * Invoice RESELLER diberi akhiran "-RES" (INV-PDW-RES / INV-PGT-RES) supaya
     * nomornya tidak mungkin bertabrakan dengan invoice ISP walau seri sekuensial.
     */
    public static function companyPrefix(bool $reseller = false): string
    {
        $base = setting('invoice_prefix', 'INV');

        // Mode satu perusahaan: tanpa kode A/B. Nomor jadi "INV-..." / "INV-RES-...".
        if (\App\Services\CompanyContext::singleCompany()) {
            return $base . ($reseller ? '-RES' : '');
        }

        $code = \Illuminate\Support\Facades\DB::getDefaultConnection() === \App\Services\CompanyContext::CONNECTION_B
            ? 'PGT'   // Perusahaan B — PT. Pandawa Global Telematika
            : 'PDW';  // Perusahaan A — Pandawa NET
        return $base . '-' . $code . ($reseller ? '-RES' : '');
    }

    /** Cek invoice_number sudah ada di salah satu DB (Perusahaan A atau B). */
    public static function existsAcrossCompanies(string $invoiceNumber): bool
    {
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                if (static::on($conn)->where('invoice_number', $invoiceNumber)->exists()) return true;
            } catch (\Throwable) {
                // koneksi tidak tersedia → skip
            }
        }
        return false;
    }
    public function getStatusColorAttribute(): string {
        return match($this->status) {
            'paid' => 'green', 'unpaid' => 'red', 'partial' => 'yellow', 'overdue' => 'red', 'temporarily_off' => 'purple', default => 'gray'
        };
    }
    public function getRemainingAttribute(): float {
        return max(0, $this->total_amount - $this->paid_amount);
    }
    public function scopeUnpaid($query) { return $query->whereIn('status', ['unpaid','overdue']); }
    public function scopeOverdue($query) { return $query->where('due_date', '<', now())->whereIn('status', ['unpaid','partial']); }
    /** "Dipending": belum lunas tapi punya tenggat penundaan yang belum lewat. */
    public function scopePendingDue($query) {
        return $query->whereIn('status', ['unpaid','overdue','partial'])
            ->whereNotNull('pending_due_date')
            ->whereDate('pending_due_date', '>=', today());
    }

    public function ensurePublicToken(): static
    {
        if (!$this->public_token) {
            $this->update(['public_token' => \Illuminate\Support\Str::random(48)]);
        }
        return $this;
    }

    public function publicUrl(): string
    {
        $this->ensurePublicToken();
        return route('invoices.public', $this->public_token);
    }

    public function payUrl(): string
    {
        $this->ensurePublicToken();
        return route('invoices.public.pay', $this->public_token);
    }

    /**
     * Tampilkan periode tagihan:
     * - Jika period_start hari 1–7 dan period_end adalah akhir bulan → hanya tampilkan "Maret 2025"
     * - Selain itu (prorate) → tampilkan range "15 Mar – 31 Mar 2025"
     */
    public function periodLabel(): string
    {
        if (!$this->period_start) {
            return $this->invoice_date?->isoFormat('D MMMM YYYY') ?? '—';
        }

        $lastDayOfMonth = (int) $this->period_start->format('t');
        $isFullMonth = $this->period_start->day <= 7
            && $this->period_end?->day === $lastDayOfMonth
            && $this->period_end?->month === $this->period_start->month
            && $this->period_end?->year  === $this->period_start->year;

        if ($isFullMonth) {
            return $this->period_start->isoFormat('MMMM YYYY');
        }
        return $this->period_start->isoFormat('D MMM') . ' – ' . ($this->period_end?->isoFormat('D MMM YYYY') ?? '—');
    }
}

<?php

namespace App\Support\Features\Audit;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Temuan Audit & Anti-Kecurangan. Per perusahaan (koneksi default). status: open | ok | ditindaklanjuti. */
class AuditFinding extends Model
{
    public const STATUSES = [
        'open'            => 'Belum ditinjau',
        'ok'              => 'Wajar',
        'ditindaklanjuti' => 'Ditindaklanjuti',
    ];

    public const STATUS_BADGE = [
        'open'            => 'bg-amber-100 text-amber-700',
        'ok'              => 'bg-green-100 text-green-700',
        'ditindaklanjuti' => 'bg-blue-100 text-blue-700',
    ];

    public const STATUS_TONE = ['open' => 'warning', 'ok' => 'success', 'ditindaklanjuti' => 'info'];

    public const SEVERITIES = ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah'];

    public const SEVERITY_BADGE = [
        'high'   => 'bg-red-100 text-red-700',
        'medium' => 'bg-amber-100 text-amber-700',
        'low'    => 'bg-gray-100 text-gray-600',
    ];

    public const SEVERITY_TONE = ['high' => 'danger', 'medium' => 'warning', 'low' => 'neutral'];

    /** Label aturan (rule_key → [label, grup setting audit_rule_*]). */
    public const RULES = [
        'discount_customer'     => 'Diskon pelanggan besar',
        'discount_invoice'      => 'Diskon invoice manual besar',
        'invoice_deleted'       => 'Invoice dihapus',
        'invoice_cancelled'     => 'Invoice dibatalkan',
        'payment_cancelled'     => 'Pembayaran dibatalkan / dihapus / dikurangi',
        'cash_spike'            => 'Penerimaan tunai jauh di atas rata-rata',
        'cash_after_hours'      => 'Penerimaan tunai di luar jam kerja',
        'collector_shortfall'   => 'Setoran kolektor kurang',
        'collector_undeposited' => 'Tunai kolektor belum disetor',
        'reseller_setoran'      => 'Setoran mitra kurang / terlambat',
        'missing_invoice'       => 'Pelanggan aktif tanpa invoice bulan ini',
        'package_price_down'    => 'Harga paket diturunkan',
        'package_downgrade'     => 'Paket pelanggan diturunkan tanpa pengajuan',
        'duplicate_reference'   => 'Referensi pembayaran dipakai ganda',
    ];

    protected $table = 'audit_findings';

    protected $fillable = [
        'rule_key', 'severity', 'dedup_key', 'subject_type', 'subject_id', 'subject_label', 'customer_id',
        'actor_user_id', 'actor_name', 'amount', 'period', 'title', 'details', 'occurred_at', 'status',
        'reviewed_by', 'reviewer_name', 'review_note', 'reviewed_at', 'digested_at',
    ];

    protected $casts = [
        'details'     => 'array',
        'amount'      => 'decimal:2',
        'occurred_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'digested_at' => 'datetime',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }

    public function ruleLabel(): string     { return self::RULES[$this->rule_key] ?? (string) $this->rule_key; }
    public function statusLabel(): string   { return self::STATUSES[$this->status] ?? (string) $this->status; }
    public function statusBadge(): string   { return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600'; }
    public function severityLabel(): string { return self::SEVERITIES[$this->severity] ?? (string) $this->severity; }
    public function severityBadge(): string { return self::SEVERITY_BADGE[$this->severity] ?? 'bg-gray-100 text-gray-600'; }

    /** Nama pendek model subjek (App\Models\Invoice → Invoice). */
    public function subjectShort(): ?string
    {
        return $this->subject_type ? class_basename($this->subject_type) : null;
    }

    /** URL halaman subjek di admin (bila route-nya ada), selain itu null. */
    public function subjectUrl(): ?string
    {
        $map = [
            \App\Models\Invoice::class  => 'invoices.show',
            \App\Models\Customer::class => 'customers.show',
            \App\Models\Payment::class  => 'payments.show',
            \App\Models\Package::class  => 'packages.edit',
        ];
        $route = $map[$this->subject_type] ?? null;
        if (!$route || !$this->subject_id || !\Illuminate\Support\Facades\Route::has($route)) {
            if ($this->customer_id && \Illuminate\Support\Facades\Route::has('customers.show')) {
                return route('customers.show', $this->customer_id);
            }
            return null;
        }
        if ($this->rule_key === 'invoice_deleted') return null; // subjek sudah tidak ada
        try { return route($route, $this->subject_id); } catch (\Throwable) { return null; }
    }

    /** Rincian details JSON sebagai pasangan label → teks untuk tampilan. */
    public function detailLines(): array
    {
        $out = [];
        foreach ((array) ($this->details ?? []) as $k => $v) {
            if (is_array($v)) {
                $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (is_bool($v)) {
                $v = $v ? 'Ya' : 'Tidak';
            }
            $out[str_replace('_', ' ', ucfirst((string) $k))] = (string) $v;
        }
        return $out;
    }
}

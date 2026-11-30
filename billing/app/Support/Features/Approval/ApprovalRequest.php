<?php

namespace App\Support\Features\Approval;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Permintaan persetujuan (tabel approval_requests, per perusahaan — koneksi default).
 * status: pending | executed | rejected | cancelled | expired | failed.
 */
class ApprovalRequest extends Model
{
    public const STATUSES = [
        'pending'   => 'Menunggu',
        'executed'  => 'Disetujui & dijalankan',
        'rejected'  => 'Ditolak',
        'cancelled' => 'Dibatalkan pembuat',
        'expired'   => 'Kedaluwarsa',
        'failed'    => 'Disetujui, gagal dijalankan',
    ];

    public const STATUS_BADGE = [
        'pending'   => 'bg-amber-100 text-amber-700',
        'executed'  => 'bg-green-100 text-green-700',
        'rejected'  => 'bg-red-100 text-red-700',
        'cancelled' => 'bg-gray-100 text-gray-600',
        'expired'   => 'bg-gray-100 text-gray-500',
        'failed'    => 'bg-orange-100 text-orange-700',
    ];

    public const STATUS_TONE = [
        'pending'   => 'warning',
        'executed'  => 'success',
        'rejected'  => 'danger',
        'cancelled' => 'neutral',
        'expired'   => 'neutral',
        'failed'    => 'danger',
    ];

    protected $table = 'approval_requests';

    protected $fillable = [
        'action_key', 'subject_type', 'subject_id', 'subject_label', 'summary', 'payload', 'amount', 'reason',
        'status', 'fingerprint', 'requested_by', 'requested_name', 'decided_by', 'decided_name', 'decision_note',
        'decided_at', 'executed_at', 'result_message', 'error',
    ];

    protected $casts = [
        'payload'     => 'array',
        'amount'      => 'decimal:2',
        'decided_at'  => 'datetime',
        'executed_at' => 'datetime',
    ];

    public function isPending(): bool { return $this->status === 'pending'; }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }
    public function statusBadge(): string { return self::STATUS_BADGE[$this->status] ?? 'bg-gray-100 text-gray-600'; }

    /** Label aksi dari registry (fallback: action_key). */
    public function actionLabel(): string
    {
        return Approval::actionLabel((string) $this->action_key);
    }

    /** Nilai payload (notasi titik), mis. $r->payloadValue('invoice_id'). */
    public function payloadValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->payload ?? [], $key, $default);
    }

    /** Batas kedaluwarsa (created_at + approval_expire_hours) — hanya informasi tampilan. */
    public function expiresAt(): ?\Illuminate\Support\Carbon
    {
        return $this->created_at?->copy()->addHours(Approval::expireHours());
    }

    public function subjectShort(): ?string
    {
        return $this->subject_type ? class_basename($this->subject_type) : null;
    }

    /** URL halaman subjek di admin bila route-nya ada. */
    public function subjectUrl(): ?string
    {
        $map = [
            \App\Models\Invoice::class  => 'invoices.show',
            \App\Models\Customer::class => 'customers.show',
            \App\Models\Payment::class  => 'payments.show',
            \App\Models\Package::class  => 'packages.edit',
        ];
        $route = $map[$this->subject_type] ?? null;
        if (!$route || !$this->subject_id || !Route::has($route)) return null;
        try {
            return route($route, $this->subject_id);
        } catch (\Throwable) {
            return null;
        }
    }
}

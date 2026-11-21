<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerWithdrawal extends Model
{
    // Workflow 3 tahap pencairan dana
    public const STATUS_PENDING    = 'pending';     // menunggu — reseller masih bisa cancel/edit
    public const STATUS_PROCESSING = 'processing';  // di proses oleh admin — reseller terkunci
    public const STATUS_COMPLETED  = 'completed';   // selesai — bukti pembayaran sudah diupload
    public const STATUS_REJECTED   = 'rejected';    // ditolak — final, tidak bisa diubah

    /** Status yang menahan reseller dari membuat pencairan baru / cancel / edit. */
    public const LOCKED_STATUSES = [self::STATUS_PENDING, self::STATUS_PROCESSING];

    protected $fillable = ['reseller_id','amount','pph21_amount','net_amount','status','notes','created_by','approved_by','approved_at','proof_image','surat_signed_file','kwitansi_admin_file','kwitansi_signed_file'];
    protected $casts    = ['amount' => 'decimal:2', 'pph21_amount' => 'decimal:2', 'net_amount' => 'decimal:2', 'approved_at' => 'datetime'];

    /** Reseller hanya boleh modify/cancel saat status = pending. */
    public function canResellerModify(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING    => 'Menunggu',
            self::STATUS_PROCESSING => 'Di Proses',
            self::STATUS_COMPLETED  => 'Selesai',
            self::STATUS_REJECTED   => 'Ditolak',
            default                 => ucfirst($this->status),
        };
    }

    /**
     * Auto-hitung PPh 21 setiap kali pencairan dibuat/diubah jumlahnya,
     * sehingga tidak peduli dari controller mana — selalu konsisten dengan
     * setting `pph21_percent` saat ini.
     */
    protected static function booted(): void
    {
        static::saving(function (ResellerWithdrawal $w) {
            // Hitung ulang hanya saat pertama kali dibuat atau saat nominal diubah
            if ($w->exists && !$w->isDirty('amount')) return;

            $pct          = (float) setting('pph21_percent', 2.5);
            $amount       = (float) ($w->amount ?? 0);
            $pph21Amount  = (int) round($amount * $pct / 100);
            $w->pph21_amount = $pph21Amount;
            $w->net_amount   = $amount - $pph21Amount;
        });

        // Backstop integritas dana: pencairan yang SUDAH SELESAI tidak boleh dihapus
        // oleh jalur mana pun (admin, reseller, script). Menghapus record completed akan
        // mengembalikan nominalnya ke saldo reseller → berisiko pembayaran ganda.
        static::deleting(function (ResellerWithdrawal $w) {
            if ($w->status === self::STATUS_COMPLETED) {
                throw new \RuntimeException('Pencairan yang sudah selesai tidak dapat dihapus.');
            }
        });
    }

    public function reseller(): BelongsTo { return $this->belongsTo(Reseller::class); }
    public function creator(): BelongsTo  { return $this->belongsTo(User::class, 'created_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
}

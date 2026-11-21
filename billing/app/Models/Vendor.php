<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    protected $fillable = [
        'user_id', 'name', 'owner_name', 'phone', 'email', 'address',
        'bank_name', 'bank_account', 'bank_holder',
        'profit_share_percent', 'notes', 'is_active',
    ];

    protected $casts = [
        'is_active'            => 'boolean',
        'profit_share_percent' => 'decimal:2',
    ];

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(VendorWithdrawal::class)->latest();
    }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /**
     * Total bagi hasil dari SEMUA invoice pelanggan vendor yang TERBAYAR (all-time),
     * dihitung LINTAS-DB (Perusahaan A & B) by vendor_id supaya konsisten untuk
     * vendor teknisi (shared staff) apa pun konteks perusahaan aktif.
     * = SUM(invoice.total_amount paid) × profit_share_percent / 100.
     */
    public function profitShareTotal(): float
    {
        $paid = 0.0;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $ids = Customer::on($conn)->where('vendor_id', $this->id)->pluck('id');
                if ($ids->isEmpty()) continue;
                $paid += (float) Invoice::on($conn)->where('status', 'paid')
                    ->whereIn('customer_id', $ids)->sum('total_amount');
            } catch (\Throwable) { /* koneksi B mungkin tak ada → abaikan */ }
        }
        return round($paid * ((float) $this->profit_share_percent) / 100, 2);
    }

    /** Total pencairan yang mengurangi saldo (pending + processing + completed). */
    public function withdrawnTotal(): float
    {
        return (float) $this->withdrawals()
            ->whereIn('status', ['pending', 'processing', 'completed'])
            ->sum('amount');
    }

    /**
     * Saldo tersedia (di-clamp ≥ 0). Bisa terjadi withdrawnTotal > profitShareTotal
     * bila persen diturunkan / invoice dibatalkan setelah pencairan — dicegah
     * agar tak negatif & tak bisa dicairkan lagi. Gunakan overWithdrawn() utk info.
     */
    public function availableBalance(): float
    {
        return max(0, round($this->profitShareTotal() - $this->withdrawnTotal(), 2));
    }

    /** Kelebihan pencairan (bila pencairan sudah melebihi bagi hasil sekarang). */
    public function overWithdrawn(): float
    {
        return max(0, round($this->withdrawnTotal() - $this->profitShareTotal(), 2));
    }
}

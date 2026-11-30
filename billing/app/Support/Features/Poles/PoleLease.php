<?php

namespace App\Support\Features\Poles;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kontrak sewa tiang (lihat migration 2026_12_01_150000). */
class PoleLease extends Model
{
    protected $table = 'pole_leases';

    protected $fillable = [
        'name', 'lessor_type', 'lessor_name', 'lessor_contact', 'contract_number', 'pole_count', 'price_per_pole',
        'billing_period', 'start_date', 'end_date', 'next_due_date', 'status', 'finance_account_id', 'finance_category_id',
        'reminded_for', 'overdue_notified_for', 'notes', 'created_by',
    ];

    protected $casts = [
        'pole_count'           => 'integer',
        'price_per_pole'       => 'decimal:2',
        'start_date'           => 'date',
        'end_date'             => 'date',
        'next_due_date'        => 'date',
        'reminded_for'         => 'date',
        'overdue_notified_for' => 'date',
    ];

    public function poles(): BelongsToMany
    {
        return $this->belongsToMany(Pole::class, 'pole_lease_items', 'lease_id', 'pole_id')->withTimestamps();
    }

    public function payments(): HasMany { return $this->hasMany(PoleLeasePayment::class, 'lease_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** Jumlah tiang yang ditagih: daftar tiang bila ada, selain itu pole_count. */
    public function billedPoles(): int
    {
        $listed = array_key_exists('poles_count', $this->attributes) ? (int) $this->attributes['poles_count'] : $this->poles()->count();
        return $listed > 0 ? $listed : max(0, (int) $this->pole_count);
    }

    /** Tagihan satu periode = jumlah tiang × harga per tiang. */
    public function periodAmount(): float
    {
        return round($this->billedPoles() * (float) $this->price_per_pole, 2);
    }

    /** Perkiraan biaya per bulan (tahunan ÷ 12). */
    public function monthlyCost(): float
    {
        $a = $this->periodAmount();
        return $this->billing_period === 'yearly' ? round($a / 12, 2) : $a;
    }

    public function periodLabel(): string { return Poles::PERIODS[$this->billing_period] ?? (string) $this->billing_period; }
    public function lessorLabel(): string { return Poles::OWNER_TYPES[$this->lessor_type] ?? (string) $this->lessor_type; }
    public function statusLabel(): string { return Poles::LEASE_STATUSES[$this->status] ?? (string) $this->status; }

    /** Status tampilan: overdue | due_soon | ok | ended | cancelled. */
    public function dueState(?Carbon $today = null, ?int $days = null): string
    {
        if ($this->status !== 'active') return (string) $this->status;
        if (!$this->next_due_date) return 'ok';
        $today = ($today ?? now())->copy()->startOfDay();
        if ($this->next_due_date->lt($today)) return 'overdue';
        if ($this->next_due_date->lte($today->copy()->addDays($days ?? Poles::remindDays()))) return 'due_soon';
        return 'ok';
    }

    public function daysToDue(?Carbon $today = null): ?int
    {
        if (!$this->next_due_date) return null;
        $today = ($today ?? now())->copy()->startOfDay();
        return (int) $today->diffInDays($this->next_due_date, false);
    }
}

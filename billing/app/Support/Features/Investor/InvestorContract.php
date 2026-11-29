<?php

namespace App\Support\Features\Investor;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kontrak investasi: investor ↔ cakupan area. basis paid (pembayaran diterima di bulan tsb) | billed (tagihan
 * periode bulan tsb). status: active | paused (tidak dibuatkan laporan) | completed (balik modal tercapai,
 * stop_at_payback) | ended (diakhiri manual).
 */
class InvestorContract extends Model
{
    public const STATUSES = [
        'active'    => 'Aktif',
        'paused'    => 'Dijeda',
        'completed' => 'Balik Modal',
        'ended'     => 'Berakhir',
    ];

    public const STATUS_TONE = [
        'active'    => 'success',
        'paused'    => 'warning',
        'completed' => 'info',
        'ended'     => 'neutral',
    ];

    public const BASIS = [
        'paid'   => 'Pembayaran diterima',
        'billed' => 'Tagihan terbit',
    ];

    protected $table = 'investor_contracts';

    protected $fillable = [
        'investor_id', 'name', 'capital_amount', 'start_date', 'end_date', 'share_percent', 'basis', 'exclude_tax',
        'monthly_cost', 'cost_note', 'stop_at_payback', 'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'capital_amount'  => 'decimal:2',
        'start_date'      => 'date',
        'end_date'        => 'date',
        'share_percent'   => 'decimal:2',
        'exclude_tax'     => 'boolean',
        'monthly_cost'    => 'decimal:2',
        'stop_at_payback' => 'boolean',
    ];

    public function investor(): BelongsTo { return $this->belongsTo(Investor::class, 'investor_id'); }
    public function areas(): HasMany { return $this->hasMany(InvestorContractScope::class, 'contract_id'); }
    public function statements(): HasMany { return $this->hasMany(InvestorStatement::class, 'contract_id'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }
    public function basisLabel(): string { return self::BASIS[$this->basis] ?? (string) $this->basis; }

    /** "ODP A, ODC B, Zona C" (dari relasi areas yang sudah dimuat). */
    public function areaLabel(): string
    {
        $types = InvestorService::SCOPE_TYPES;
        $out = [];
        foreach ($this->areas as $s) {
            $out[] = ($types[$s->scope_type] ?? strtoupper((string) $s->scope_type)) . ' ' . ($s->scope_name ?: '#' . $s->scope_id);
        }
        return $out ? implode(', ', $out) : '-';
    }
}

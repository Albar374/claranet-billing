<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerImportRequest extends Model
{
    protected $fillable = [
        'reseller_id', 'type', 'filename', 'status',
        'rows', 'total_rows', 'admin_notes', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'rows'        => 'array',
        'reviewed_at' => 'datetime',
    ];

    public static array $typeLabels = [
        'customer'       => 'Pelanggan',
        'vlan'           => 'VLAN',
        'zona'           => 'Zona',
        'jenis-gangguan' => 'Jenis Gangguan',
    ];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function typeLabel(): string
    {
        return static::$typeLabels[$this->type] ?? $this->type;
    }

    public function isPending(): bool  { return $this->status === 'pending'; }
    public function isApproved(): bool { return $this->status === 'approved'; }
    public function isRejected(): bool { return $this->status === 'rejected'; }

    /** Return column keys from the first row */
    public function columns(): array
    {
        $rows = $this->rows ?? [];
        return !empty($rows) ? array_keys($rows[0]) : [];
    }

    /** Count remaining (non-removed) rows */
    public function rowCount(): int
    {
        return count($this->rows ?? []);
    }
}

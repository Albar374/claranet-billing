<?php

namespace App\Support\Features\SalesTarget;

use App\Models\Sales;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Target bulanan satu sales (scope=sales, sales_id → master `sales` di DB A) atau satu area (scope=area, zone_id → zones
 * perusahaan aktif). Unik per (period, scope_key). Lihat migration 2026_12_06_120000_create_sales_targets_table.
 * Capaian dihitung SalesPerformance (tidak disimpan).
 */
class SalesTarget extends Model
{
    public const SCOPES = [
        'sales' => 'Per Sales',
        'area'  => 'Per Area',
    ];

    protected $table = 'sales_targets';

    protected $fillable = [
        'period', 'scope', 'scope_key', 'sales_id', 'zone_id',
        'target_customers', 'target_mrc', 'target_leads', 'notes', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'sales_id'         => 'integer',
        'zone_id'          => 'integer',
        'target_customers' => 'integer',
        'target_mrc'       => 'float',
        'target_leads'     => 'integer',
    ];

    public static function keyFor(string $scope, int $id): string
    {
        return ($scope === 'area' ? 'area:' : 'sales:') . $id;
    }

    /** Master sales (dipin ke DB A oleh model Sales). */
    public function sales(): BelongsTo
    {
        return $this->belongsTo(Sales::class, 'sales_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'zone_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeLabel(): string
    {
        return self::SCOPES[$this->scope] ?? (string) $this->scope;
    }

    /** Nama sales / area target ini. */
    public function targetName(): string
    {
        if ($this->scope === 'area') return (string) ($this->zone?->name ?? ('Area #' . $this->zone_id));
        return (string) ($this->sales?->name ?? ('Sales #' . $this->sales_id));
    }
}

<?php

namespace App\Support\Features\Maintenance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Rencana perawatan berkala satu aset (lihat migration 2026_11_30_110000). */
class MaintenancePlan extends Model
{
    protected $table = 'maintenance_plans';

    protected $fillable = [
        'name', 'asset_type', 'asset_id', 'asset_label', 'interval_value', 'interval_unit', 'checklist',
        'assigned_user_id', 'assigned_role', 'next_due_at', 'last_done_at', 'is_active', 'notes', 'created_by',
    ];

    protected $casts = [
        'checklist'      => 'array',
        'next_due_at'    => 'date',
        'last_done_at'   => 'date',
        'is_active'      => 'boolean',
        'interval_value' => 'integer',
        'asset_id'       => 'integer',
    ];

    public function tasks(): HasMany { return $this->hasMany(MaintenanceTask::class, 'plan_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_user_id'); }

    public function openTask(): ?MaintenanceTask
    {
        return $this->tasks()->whereIn('status', Maintenance::OPEN)->orderBy('due_date')->first();
    }

    public function assetTypeLabel(): string { return Maintenance::ASSET_TYPES[$this->asset_type] ?? (string) $this->asset_type; }

    public function intervalLabel(): string
    {
        return 'Tiap ' . (int) $this->interval_value . ' ' . strtolower(Maintenance::UNITS[$this->interval_unit] ?? (string) $this->interval_unit);
    }

    public function assigneeLabel(): string
    {
        if ($this->assigned_user_id) return $this->assignee?->name ?? ('User #' . $this->assigned_user_id);
        if ($this->assigned_role) return 'Tim ' . $this->assigned_role;
        return 'Semua teknisi';
    }

    /** @return array<int, array{label:string, require_photo:bool, require_value:bool, unit:?string}> */
    public function checklistItems(): array
    {
        return Maintenance::normalizeChecklist(is_array($this->checklist) ? $this->checklist : []);
    }
}

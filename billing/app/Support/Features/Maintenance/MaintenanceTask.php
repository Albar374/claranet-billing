<?php

namespace App\Support\Features\Maintenance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tugas perawatan untuk satu jatuh tempo (pending | overdue | done | cancelled). */
class MaintenanceTask extends Model
{
    protected $table = 'maintenance_tasks';

    protected $fillable = [
        'plan_id', 'title', 'asset_type', 'asset_id', 'asset_label', 'due_date', 'status', 'assigned_user_id', 'assigned_role',
        'items_ok', 'items_not_ok', 'notes', 'notified_at', 'overdue_notified_at', 'completed_at', 'completed_by', 'created_by',
    ];

    protected $casts = [
        'due_date'            => 'date',
        'notified_at'         => 'datetime',
        'overdue_notified_at' => 'datetime',
        'completed_at'        => 'datetime',
        'asset_id'            => 'integer',
        'items_ok'            => 'integer',
        'items_not_ok'        => 'integer',
    ];

    public function plan(): BelongsTo { return $this->belongsTo(MaintenancePlan::class, 'plan_id'); }
    public function items(): HasMany { return $this->hasMany(MaintenanceTaskItem::class, 'task_id')->orderBy('position')->orderBy('id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_user_id'); }
    public function completer(): BelongsTo { return $this->belongsTo(User::class, 'completed_by'); }

    public function isOpen(): bool { return in_array($this->status, Maintenance::OPEN, true); }

    public function isLate(): bool
    {
        return $this->status === 'overdue'
            || ($this->status === 'pending' && $this->due_date && $this->due_date->lt(now()->startOfDay()));
    }

    /** Selesai tepat waktu (tanggal selesai <= jatuh tempo). */
    public function onTime(): bool
    {
        return $this->status === 'done' && $this->completed_at && $this->due_date
            && $this->completed_at->copy()->startOfDay()->lte($this->due_date);
    }

    public function statusKey(): string
    {
        return $this->status === 'pending' && $this->isLate() ? 'overdue' : (string) $this->status;
    }

    public function statusLabel(): string { return Maintenance::STATUSES[$this->statusKey()] ?? (string) $this->status; }
    public function statusTone(): string { return Maintenance::STATUS_TONE[$this->statusKey()] ?? 'neutral'; }
    public function assetTypeLabel(): string { return Maintenance::ASSET_TYPES[$this->asset_type] ?? (string) $this->asset_type; }

    public function assigneeLabel(): string
    {
        if ($this->assigned_user_id) return $this->assignee?->name ?? ('User #' . $this->assigned_user_id);
        if ($this->assigned_role) return 'Tim ' . $this->assigned_role;
        return 'Semua teknisi';
    }
}

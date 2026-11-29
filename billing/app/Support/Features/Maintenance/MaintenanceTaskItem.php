<?php

namespace App\Support\Features\Maintenance;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu butir checklist tugas perawatan + hasilnya. */
class MaintenanceTaskItem extends Model
{
    protected $table = 'maintenance_task_items';

    protected $fillable = [
        'task_id', 'position', 'label', 'require_photo', 'require_value', 'value_unit', 'result', 'value', 'photo', 'note',
        'ticket_id', 'checked_by', 'checked_at',
    ];

    protected $casts = [
        'require_photo' => 'boolean',
        'require_value' => 'boolean',
        'value'         => 'float',
        'checked_at'    => 'datetime',
        'position'      => 'integer',
    ];

    public function task(): BelongsTo { return $this->belongsTo(MaintenanceTask::class, 'task_id'); }
    public function ticket(): BelongsTo { return $this->belongsTo(Ticket::class, 'ticket_id'); }
    public function checker(): BelongsTo { return $this->belongsTo(User::class, 'checked_by'); }

    public function photoUrl(): ?string
    {
        if (!$this->photo) return null;
        return str_starts_with($this->photo, 'http') ? $this->photo : asset('storage/' . ltrim($this->photo, '/'));
    }

    public function resultLabel(): string { return $this->result ? (Maintenance::RESULTS[$this->result] ?? $this->result) : 'Belum diisi'; }

    public function valueDisplay(): ?string
    {
        if ($this->value === null) return null;
        $v = (float) $this->value;
        $s = floor($v) == $v ? number_format($v, 0, ',', '.') : rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
        return trim($s . ' ' . (string) $this->value_unit);
    }
}

<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemLog extends Model
{
    // Tidak ada updated_at — append-only audit log.
    public $timestamps = false;

    protected $fillable = [
        'type', 'action', 'level',
        'subject_type', 'subject_id',
        'user_id', 'user_name', 'user_role',
        'ip_address', 'location', 'latitude', 'longitude', 'method', 'url', 'user_agent',
        'description', 'old_values', 'new_values', 'metadata',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'metadata'   => 'array',
        'created_at' => 'datetime',
        'latitude'   => 'float',
        'longitude'  => 'float',
    ];

    /** Apakah log punya koordinat GPS. */
    public function hasGps(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** URL Google Maps ke koordinat GPS (null bila tak ada). */
    public function mapsUrl(): ?string
    {
        return $this->hasGps()
            ? "https://www.google.com/maps?q={$this->latitude},{$this->longitude}"
            : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Ambil instance subjek (kalau type adalah model_changed).
     * Return null kalau record sudah dihapus / tidak ada.
     */
    public function subject()
    {
        if (!$this->subject_type || !$this->subject_id) return null;
        if (!class_exists($this->subject_type)) return null;
        try {
            return $this->subject_type::find($this->subject_id);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Nama model pendek untuk display. App\Models\Customer → Customer. */
    public function getSubjectShortNameAttribute(): ?string
    {
        if (!$this->subject_type) return null;
        $parts = explode('\\', $this->subject_type);
        return end($parts);
    }

    public function levelColor(): string
    {
        return match ($this->level) {
            'error' => 'bg-red-100 text-red-700',
            'warn'  => 'bg-amber-100 text-amber-700',
            default => 'bg-blue-100 text-blue-700',
        };
    }

    public function typeIcon(): string
    {
        return match ($this->type) {
            'model_changed' => 'fa-database',
            'http_request'  => 'fa-globe',
            'login'         => 'fa-sign-in-alt',
            'logout'        => 'fa-sign-out-alt',
            'login_failed'  => 'fa-user-shield',
            'error'         => 'fa-circle-exclamation',
            'warning'       => 'fa-triangle-exclamation',
            default         => 'fa-circle-info',
        };
    }
}

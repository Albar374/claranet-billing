<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProjectTicket extends Model
{
    // Project ticket bersifat internal & terhubung ke inventory (stok teknisi) yang
    // di-pin ke DB A. Pin ke 'mysql' supaya related_id di InventoryTransaction
    // konsisten & bisa diakses admin A maupun B (shared, seperti ItemRequest).
    protected $connection = 'mysql';

    protected $fillable = [
        'project_number', 'name', 'type', 'client_name', 'location', 'latitude', 'longitude', 'description',
        'priority', 'status', 'start_date', 'target_date', 'notes',
        'created_by', 'completed_at', 'closed_at', 'closed_by',
        'photo_1', 'photo_2', 'photo_3', 'photo_4', 'photo_5',
    ];

    protected $casts = [
        'start_date'   => 'datetime',   // Waktu Mulai (tanggal + jam)
        'target_date'  => 'datetime',   // Waktu Selesai (tanggal + jam)
        'completed_at' => 'datetime',
        'closed_at'    => 'datetime',
        'latitude'     => 'float',
        'longitude'    => 'float',
    ];

    /** Notifikasi Grup (Telegram/WA): tiket baru & perubahan status — lihat App\Services\GroupNotifier. */
    protected static function booted(): void
    {
        static::created(function (self $m) {
            \App\Services\GroupNotifier::ticketCreated($m);
        });
        static::updated(function (self $m) {
            if ($m->wasChanged('status')) {
                \App\Services\GroupNotifier::ticketStatusChanged($m, $m->getOriginal('status'));
            }
        });
    }

    /** Jumlah foto terisi (photo_1..5). */
    public function photoCount(): int
    {
        return collect(self::PHOTO_COLUMNS)->filter(fn ($c) => !empty($this->{$c}))->count();
    }

    /** Kolom foto project (maks 5). */
    public const PHOTO_COLUMNS = ['photo_1', 'photo_2', 'photo_3', 'photo_4', 'photo_5'];

    public static function generateNumber(): string
    {
        $prefix = 'PRJ-' . now()->format('Ymd') . '-';
        $last   = static::where('project_number', 'like', $prefix . '%')
                        ->orderByDesc('id')->value('project_number');
        $seq    = $last ? ((int) substr($last, -4) + 1) : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_ticket_technicians')->withTimestamps();
    }

    /** Rencana/kebutuhan barang yang dipilih admin (bukan konsumsi stok). */
    public function plannedItems()
    {
        return $this->hasMany(ProjectTicketItem::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'odp'    => 'ODP',
            'odc'    => 'ODC',
            'fo_cut' => 'FO CUT',
            'umum'   => 'Umum',
            default  => ucfirst((string) $this->type),
        };
    }

    /** URL foto project yang terisi. */
    public function photoUrls(): array
    {
        $urls = [];
        foreach (self::PHOTO_COLUMNS as $col) {
            if (!empty($this->{$col})) {
                $urls[$col] = \Illuminate\Support\Facades\Storage::disk('public')->url($this->{$col});
            }
        }
        return $urls;
    }

    /**
     * Barang yang dipakai untuk project — dicatat sebagai InventoryTransaction 'out'
     * dari stok teknisi (related ke project ini). Mengikuti pola tiket biasa.
     */
    public function items()
    {
        return $this->hasMany(InventoryTransaction::class, 'related_id')
            ->where('related_type', self::class)
            ->where('type', 'out')
            ->latest('id');
    }

    public function getPriorityColorAttribute(): string
    {
        return match($this->priority) {
            'low'      => 'bg-gray-100 text-gray-600',
            'medium'   => 'bg-blue-100 text-blue-700',
            'high'     => 'bg-orange-100 text-orange-700',
            'critical' => 'bg-red-100 text-red-700',
            default    => 'bg-gray-100 text-gray-600',
        };
    }

    public function getPriorityLabelAttribute(): string
    {
        return match($this->priority) {
            'low'      => 'Rendah',
            'medium'   => 'Sedang',
            'high'     => 'Tinggi',
            'critical' => 'Kritis',
            default    => ucfirst((string) $this->priority),
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'open'        => 'bg-yellow-100 text-yellow-700',
            'in_progress' => 'bg-blue-100 text-blue-700',
            'done'        => 'bg-green-100 text-green-700',
            'closed'      => 'bg-slate-700 text-white',
            'cancelled'   => 'bg-gray-100 text-gray-500',
            default       => 'bg-gray-100 text-gray-500',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'open'        => 'Terbuka',
            'in_progress' => 'Dikerjakan',
            'done'        => 'Selesai',
            'closed'      => 'Ditutup',
            'cancelled'   => 'Dibatalkan',
            default       => ucfirst((string) $this->status),
        };
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}

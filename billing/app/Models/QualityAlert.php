<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peringatan Kualitas Koneksi (flapping / offline lama). Per perusahaan (koneksi default). */
class QualityAlert extends Model
{
    public const TYPES = [
        'flapping'     => 'Koneksi tidak stabil',
        'long_offline' => 'Offline lama',
    ];

    public const STATUSES = [
        'open'           => ['label' => 'Terbuka',      'badge' => 'bg-amber-100 text-amber-700'],
        'ticket_created' => ['label' => 'Tiket dibuat', 'badge' => 'bg-blue-100 text-blue-700'],
        'dismissed'      => ['label' => 'Diabaikan',    'badge' => 'bg-gray-100 text-gray-600'],
    ];

    protected $fillable = ['customer_id', 'type', 'detail', 'status', 'ticket_id', 'handled_by'];

    protected $casts = ['detail' => 'array'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function ticket(): BelongsTo   { return $this->belongsTo(Ticket::class); }

    public function typeLabel(): string   { return self::TYPES[$this->type] ?? (string) $this->type; }
    public function statusLabel(): string { return self::STATUSES[$this->status]['label'] ?? (string) $this->status; }
    public function statusBadge(): string { return self::STATUSES[$this->status]['badge'] ?? 'bg-gray-100 text-gray-600'; }

    /** Ringkasan satu baris untuk tabel admin / notifikasi. */
    public function summary(): string
    {
        $d = (array) ($this->detail ?? []);
        if ($this->type === 'flapping') {
            return sprintf('Terputus %d× dalam %d jam terakhir', (int) ($d['disconnects'] ?? 0), (int) ($d['window_hours'] ?? 0));
        }
        if ($this->type === 'long_offline') {
            return sprintf('Offline sejak %s (≥ %d jam)', (string) ($d['last_stop'] ?? '-'), (int) ($d['hours'] ?? 0));
        }
        return $this->typeLabel();
    }
}

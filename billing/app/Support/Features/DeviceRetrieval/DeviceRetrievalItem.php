<?php

namespace App\Support\Features\DeviceRetrieval;

use App\Models\Customer;
use App\Models\DismantleTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu perangkat yang harus ditarik dari pelanggan berhenti (baris tabel device_retrieval_items).
 * Per perusahaan — mengikuti koneksi default (sama seperti dismantle_tickets), tidak di-pin.
 * outcome null = belum kembali.
 */
class DeviceRetrievalItem extends Model
{
    protected $table = 'device_retrieval_items';

    protected $fillable = [
        'dismantle_ticket_id', 'customer_id', 'source', 'inventory_transaction_id', 'inventory_item_id',
        'name', 'sn', 'qty', 'unit_value', 'outcome', 'notes', 'photo', 'processed_by', 'processed_at',
        'stock_transaction_id', 'stock_note', 'charge_flag', 'charged_at', 'charge_note',
        'reminded_at', 'reminder_count', 'created_by',
    ];

    protected $casts = [
        'qty'            => 'integer',
        'unit_value'     => 'decimal:2',
        'charge_flag'    => 'boolean',
        'processed_at'   => 'datetime',
        'charged_at'     => 'datetime',
        'reminded_at'    => 'datetime',
        'reminder_count' => 'integer',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(DismantleTicket::class, 'dismantle_ticket_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function isPending(): bool
    {
        return $this->outcome === null;
    }

    public function outcomeLabel(): string
    {
        return $this->outcome ? (DeviceRetrieval::OUTCOMES[$this->outcome] ?? $this->outcome) : 'Belum kembali';
    }

    public function outcomeBadge(): string
    {
        return DeviceRetrieval::OUTCOME_BADGES[$this->outcome ?? 'pending'] ?? 'bg-gray-100 text-gray-600';
    }

    public function sourceLabel(): string
    {
        return DeviceRetrieval::SOURCES[$this->source] ?? $this->source;
    }

    public function totalValue(): float
    {
        return round((float) $this->unit_value * max(1, (int) $this->qty), 2);
    }

    public function ageDays(): int
    {
        return $this->created_at ? (int) $this->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()) : 0;
    }

    public function photoUrl(): ?string
    {
        if (!$this->photo) return null;
        return str_starts_with($this->photo, 'http') ? $this->photo : asset('storage/' . ltrim($this->photo, '/'));
    }
}

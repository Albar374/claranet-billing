<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kontrak Digital pelanggan. status: draft | sent | signed | void.
 * body_snapshot = HTML aman hasil Contract::render() saat kontrak dibuat/dikirim.
 */
class CustomerContract extends Model
{
    public const STATUSES = [
        'draft'  => 'Draf',
        'sent'   => 'Menunggu Tanda Tangan',
        'signed' => 'Sudah Ditandatangani',
        'void'   => 'Dibatalkan',
    ];

    protected $fillable = [
        'customer_id', 'customer_name', 'customer_code', 'template_id', 'number', 'token', 'status', 'body_snapshot',
        'signer_name', 'signature_path', 'signed_at', 'signed_ip', 'signed_user_agent',
        'document_hash', 'pdf_path', 'sent_at', 'created_by', 'voided_reason',
    ];

    protected $hidden = ['token'];

    protected $casts = [
        'signed_at' => 'datetime',
        'sent_at'   => 'datetime',
    ];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function template(): BelongsTo { return $this->belongsTo(ContractTemplate::class, 'template_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** Nama/ID pelanggan: data terkini, atau salinan saat kontrak dibuat (pelanggan sudah dihapus). */
    public function customerName(): string { return (string) ($this->customer?->name ?? $this->customer_name ?? '-'); }
    public function customerCode(): string { return (string) ($this->customer?->customer_id ?? $this->customer_code ?? '-'); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst((string) $this->status); }

    public function isSigned(): bool { return $this->status === 'signed'; }
    public function isVoid(): bool { return $this->status === 'void'; }
    /** Masih bisa ditandatangani (draf/terkirim). */
    public function isSignable(): bool { return in_array($this->status, ['draft', 'sent'], true); }
}

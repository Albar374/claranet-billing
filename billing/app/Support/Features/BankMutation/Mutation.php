<?php

namespace App\Support\Features\BankMutation;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu mutasi rekening masuk (kredit). Global: selalu di koneksi `mysql` (sama seperti settings &
 * daftar rekening bank); invoice tujuan bisa di perusahaan mana pun → (invoice_connection, invoice_id).
 *
 * status: matched (sudah jadi pembayaran) | review (kandidat > 1 / rekening tak dikenal / auto-cocok mati)
 *         | unmatched (tidak ada kandidat) | ignored (diabaikan admin)
 */
class Mutation extends Model
{
    protected $connection = 'mysql';
    protected $table = 'bank_mutations';

    protected $guarded = ['id'];

    protected $casts = [
        'amount'        => 'decimal:2',
        'paid_amount'   => 'decimal:2',
        'extra_amount'  => 'decimal:2',
        'candidates'    => 'array',
        'mutation_date' => 'datetime',
        'matched_at'    => 'datetime',
    ];

    public const STATUS_LABELS = [
        'matched'   => 'Cocok',
        'review'    => 'Perlu Ditinjau',
        'unmatched' => 'Tidak Ada Kandidat',
        'ignored'   => 'Diabaikan',
    ];

    public function isOpen(): bool
    {
        return in_array($this->status, ['review', 'unmatched'], true);
    }

    public function rawArray(): ?array
    {
        if ($this->raw === null || $this->raw === '') return null;
        $d = json_decode((string) $this->raw, true);
        return is_array($d) ? $d : null;
    }
}

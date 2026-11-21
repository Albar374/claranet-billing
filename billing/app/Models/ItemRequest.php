<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemRequest extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical), data di-mirror ke DB B via observer
    protected $connection = 'mysql';
    protected $fillable = [
        'reference_number', 'requester_id', 'approver_id',
        'location_from', 'status', 'notes', 'rejected_reason',
        'approved_at', 'rejected_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemRequestItem::class);
    }

    public static function generateRef(): string
    {
        $today  = date('Ymd');
        $prefix = 'REQ-' . $today . '-';
        $last   = static::where('reference_number', 'like', $prefix . '%')
                        ->orderByDesc('id')->value('reference_number');
        // Ambil SELURUH digit di ujung (bukan 4 terakhir): setelah nomor ke-9999
        // dalam sehari, bumpRef() menghasilkan 5 digit dan substr(-4) akan
        // mengembalikan urutan ke 0001 → bentrok terus.
        $seq    = ($last && preg_match('/(\d+)$/', $last, $m)) ? ((int) $m[1] + 1) : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    /** Naikkan nomor urut referensi 1 langkah: REQ-20261021-0003 → ...-0004. */
    public static function bumpRef(string $ref): string
    {
        if (!preg_match('/^(.*-)(\d{4,})$/', $ref, $m)) {
            return static::generateRef();
        }
        $len = strlen($m[2]);
        return $m[1] . str_pad((string) ((int) $m[2] + 1), $len, '0', STR_PAD_LEFT);
    }

    /**
     * Ulangi insert dengan nomor berikutnya bila reference_number (UNIQUE)
     * bentrok karena dua teknisi membuat permintaan bersamaan.
     * Penjelasan lengkap: InventoryTransaction::performInsert().
     */
    protected function performInsert(\Illuminate\Database\Eloquent\Builder $query)
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return parent::performInsert($query);
            } catch (\Illuminate\Database\QueryException $e) {
                $isDupRef = (int) ($e->errorInfo[1] ?? 0) === 1062
                    && str_contains((string) $e->getMessage(), 'reference_number');
                if ($attempt >= 10 || !$isDupRef) throw $e;
                $this->reference_number = static::bumpRef((string) $this->reference_number);
            }
        }
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'pending'   => 'bg-yellow-100 text-yellow-700',
            'approved'  => 'bg-green-100 text-green-700',
            'rejected'  => 'bg-red-100 text-red-700',
            'delivered' => 'bg-blue-100 text-blue-700',
            'cancelled' => 'bg-gray-100 text-gray-500',
            default     => 'bg-gray-100 text-gray-500',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'pending'   => 'Menunggu',
            'approved'  => 'Disetujui',
            'rejected'  => 'Ditolak',
            'delivered' => 'Terkirim',
            'cancelled' => 'Dibatalkan',
            default     => ucfirst($this->status),
        };
    }
}

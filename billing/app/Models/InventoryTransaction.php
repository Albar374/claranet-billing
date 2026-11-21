<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use App\Models\Customer;

class InventoryTransaction extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical), data di-mirror ke DB B via observer
    protected $connection = 'mysql';
    protected $fillable = [
        'reference_number', 'inventory_item_id', 'type',
        'quantity', 'stock_before', 'stock_after', 'unit_price',
        'reason', 'related_type', 'related_id', 'created_by', 'notes',
        'returned_at', 'sn',
        'approved_at', 'approved_by', 'rejected_at', 'rejected_reason',
    ];

    protected $casts = [
        'unit_price'  => 'decimal:2',
        'quantity'    => 'integer',
        'stock_before'=> 'integer',
        'stock_after' => 'integer',
        'returned_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /**
     * Default transaksi → "sudah approved" (dianggap dibuat oleh user sistem/gudang langsung).
     * Teknisi report akan secara eksplisit set approved_at = null agar masuk antrian approval.
     */
    protected static function booted()
    {
        static::creating(function (self $trx) {
            $attrs = $trx->getAttributes();
            if (!array_key_exists('approved_at', $attrs)) {
                $trx->approved_at = now();
                if (!isset($attrs['approved_by']) && auth()->check()) {
                    $trx->approved_by = auth()->id();
                }
            }
        });
    }

    /** Transaksi ditolak admin (dianggap tak pernah terjadi utk state SN/stok). */
    public function isRejected(): bool
    {
        return $this->rejected_at !== null;
    }

    /**
     * Menunggu persetujuan admin gudang. Hanya submission teknisi
     * (submitToGudang / relokasi) yang eksplisit set approved_at=null; semua
     * transaksi lain otomatis approved via booted(). Jadi approved_at IS NULL
     * ⟺ pending. Belum boleh memengaruhi ketersediaan SN & stok.
     */
    public function isPendingApproval(): bool
    {
        return $this->approved_at === null && $this->rejected_at === null;
    }

    /** Boleh dihitung utk state SN (bukan pending & bukan rejected). */
    public function countsForSnState(): bool
    {
        return $this->approved_at !== null && $this->rejected_at === null;
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    public function relatedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'related_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateRef(): string
    {
        $today  = date('Ymd');
        $prefix = 'TRX-' . $today . '-';
        $last   = static::where('reference_number', 'like', $prefix . '%')
                        ->orderByDesc('id')->value('reference_number');
        // Ambil SELURUH digit di ujung (bukan 4 terakhir): setelah nomor ke-9999
        // dalam sehari, bumpRef() menghasilkan 5 digit dan substr(-4) akan
        // mengembalikan urutan ke 0001 → bentrok terus.
        $seq    = ($last && preg_match('/(\d+)$/', $last, $m)) ? ((int) $m[1] + 1) : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    /** Naikkan nomor urut sebuah referensi 1 langkah: TRX-20261021-0003 → ...-0004. */
    public static function bumpRef(string $ref): string
    {
        if (!preg_match('/^(.*-)(\d{4,})$/', $ref, $m)) {
            return static::generateRef();
        }
        $len = strlen($m[2]);
        return $m[1] . str_pad((string) ((int) $m[2] + 1), $len, '0', STR_PAD_LEFT);
    }

    /**
     * generateRef() memakai pola "baca nomor terakhir + 1" sementara kolom
     * reference_number UNIQUE. Dua transaksi bersamaan (mis. gudang approve
     * permintaan saat teknisi menyerahkan barang) bisa menghasilkan nomor yang
     * sama → insert gagal "Duplicate entry" dan user melihat error 500.
     *
     * Di MySQL/MariaDB error duplicate-key TIDAK membatalkan transaksi yang
     * sedang jalan, jadi insert aman diulang dengan nomor berikutnya. Nomor
     * dinaikkan dari nomor yang gagal (bukan generateRef() ulang), karena di
     * dalam satu transaksi query ulang akan mengembalikan nomor yang sama
     * (snapshot REPEATABLE READ tak melihat commit transaksi lain).
     */
    protected function performInsert(\Illuminate\Database\Eloquent\Builder $query)
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return parent::performInsert($query);
            } catch (\Illuminate\Database\QueryException $e) {
                if ($attempt >= 10 || !$this->isDuplicateRefError($e)) throw $e;
                $this->reference_number = static::bumpRef((string) $this->reference_number);
            }
        }
    }

    private function isDuplicateRefError(\Illuminate\Database\QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062
            && str_contains((string) $e->getMessage(), 'reference_number');
    }
}

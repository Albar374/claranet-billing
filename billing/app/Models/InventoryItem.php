<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    // Inventory shared antar perusahaan — pin ke DB A (canonical), data di-mirror ke DB B via observer
    protected $connection = 'mysql';
    protected $fillable = [
        'reseller_id', 'inventory_category_id', 'code', 'name', 'description',
        'unit', 'cost_price', 'sell_price', 'stock_current',
        'stock_minimum', 'location', 'is_active', 'sn',
    ];

    protected $casts = [
        'is_active'    => 'boolean',
        'cost_price'   => 'decimal:2',
        'sell_price'   => 'decimal:2',
        'stock_current'=> 'integer',
        'stock_minimum'=> 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'inventory_category_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    /**
     * Peta status terkini tiap SN barang ini (sumber kebenaran tunggal untuk
     * SEMUA halaman): replay transaksi urut created_at ASC + id ASC (deterministik),
     * abaikan transaksi pending/ditolak (countsForSnState). Nilai state:
     *   'gudang'      → ada di stok gudang (in/adjustment)
     *   'tech:{id}'   → dipegang teknisi {id} (out ke User)
     *   'out'         → keluar ke pelanggan/prospek/project
     *   'damaged'/'check' → rusak / perlu cek
     * Return: [ sn => state ]. Hanya baris yg di-approve & tak ditolak yg dihitung.
     */
    public function snStateMap(): array
    {
        $trxs = $this->transactions()
            ->whereNotNull('sn')->where('sn', '!=', '')
            ->orderBy('created_at', 'asc')->orderBy('id', 'asc')
            ->get();

        $state = [];
        foreach ($trxs as $trx) {
            if (!$trx->countsForSnState()) continue;
            foreach (explode(',', (string) $trx->sn) as $sn) {
                $sn = trim($sn);
                if ($sn === '') continue;
                if ($trx->type === 'in' || $trx->type === 'adjustment') {
                    $state[$sn] = 'gudang';
                } elseif ($trx->type === 'out') {
                    $state[$sn] = ($trx->related_type === User::class)
                        ? 'tech:' . $trx->related_id
                        : 'out';
                } elseif ($trx->type === 'damaged') {
                    $state[$sn] = 'damaged';
                } elseif ($trx->type === 'check') {
                    $state[$sn] = 'check';
                }
            }
        }
        return $state;
    }

    /** SN yang tersedia di gudang (siap diserahkan). */
    public function gudangAvailableSns(): array
    {
        return self::snKeys(array_filter($this->snStateMap(), fn ($s) => $s === 'gudang'));
    }

    /** SN yang sedang dipegang teknisi tertentu. */
    public function technicianHeldSns(int $technicianId): array
    {
        return self::snKeys(array_filter($this->snStateMap(), fn ($s) => $s === 'tech:' . $technicianId));
    }

    /** SN yang masih "aktif" (di gudang ATAU dipegang teknisi) — utk cek duplikat input. */
    public function activeSnSet(): array
    {
        return self::snKeys(array_filter(
            $this->snStateMap(),
            fn ($s) => $s === 'gudang' || str_starts_with($s, 'tech:')
        ));
    }

    /**
     * Kunci peta SN sebagai daftar STRING. PHP mengubah kunci array berupa angka
     * murni ("567878") menjadi integer, sehingga array_keys() mengembalikan int.
     * Akibatnya in_array($sn, ..., true) gagal mendeteksi SN numerik, dan JSON
     * mengirim angka (SN 16+ digit kehilangan presisi di JavaScript).
     */
    private static function snKeys(array $map): array
    {
        return array_map('strval', array_keys($map));
    }

    /**
     * Samakan huruf besar/kecil SN input dengan SN yang sudah tercatat pada barang
     * ini (bila ada). Validasi membandingkan tanpa membedakan huruf, tetapi
     * snStateMap() memakai kunci persis — tanpa normalisasi ini, `out` untuk
     * "abc123" saat gudang menyimpan "ABC123" lolos validasi namun "ABC123" tetap
     * dihitung tersedia. SN yang belum pernah tercatat dibiarkan apa adanya.
     */
    public function canonicalSns(array $snIn): array
    {
        $canon = [];
        foreach (array_keys($this->snStateMap()) as $k) {
            $canon[strtoupper((string) $k)] = (string) $k;
        }
        return array_values(array_map(fn ($s) => $canon[strtoupper(trim((string) $s))] ?? trim((string) $s), $snIn));
    }

    /** Barang kategori ONT = dilacak per unit lewat SN. */
    public function isOnt(): bool
    {
        return strtoupper($this->loadMissing('category')->category?->name ?? '') === 'ONT';
    }

    /**
     * Validasi SN untuk penyesuaian stok manual (barang masuk/keluar/penyesuaian).
     * Dipakai admin & portal gudang agar aturannya SATU. Return pesan error, atau
     * null bila sah.
     *
     *  - semua tipe   : tak ada SN duplikat dalam input
     *  - in/adjustment: SN belum aktif (tidak di gudang & tidak dipegang teknisi)
     *  - out          : SN wajib sedang berada di gudang
     *  - barang ONT   : jumlah SN harus konsisten dengan perubahan stok —
     *        in  : count(sn) == qty
     *        out : count(sn) == qty
     *        adjustment (set stok absolut): SN gudang saat ini + SN baru == qty
     *    Tanpa aturan ini stok ONT bisa berubah tanpa SN (atau sebaliknya), dan
     *    validasi penyerahan yang mengandalkan "jumlah SN = stok" jadi tak berarti.
     */
    public function stockAdjustmentSnError(string $type, int $qty, array $snIn): ?string
    {
        $snIn = array_values(array_unique(array_filter(array_map('trim', $snIn), fn ($s) => $s !== '')));
        if (count($snIn) !== count(array_unique(array_map('strtoupper', $snIn)))) {
            return 'Ada SN duplikat pada input.';
        }

        // Perbandingan TANPA membedakan huruf besar/kecil — konsisten dgn dedup di
        // atas & approveRequest. Tanpa ini "ABC123" dan "abc123" lolos sbg dua SN.
        if ($snIn) {
            $upper = fn (array $a) => array_map('strtoupper', $a);
            if ($type === 'out') {
                $avail   = $upper($this->gudangAvailableSns());
                $missing = array_values(array_filter($snIn, fn ($s) => !in_array(strtoupper($s), $avail, true)));
                if ($missing) return 'SN berikut tidak berada di stok gudang: ' . implode(', ', $missing);
            } else {
                $active = $upper($this->activeSnSet());
                $clash  = array_values(array_filter($snIn, fn ($s) => in_array(strtoupper($s), $active, true)));
                if ($clash) return 'SN sudah terdaftar/aktif: ' . implode(', ', $clash);
            }
        }

        if (!$this->isOnt()) return null;

        $n = count($snIn);
        if ($type === 'adjustment') {
            $existing = count($this->gudangAvailableSns());
            if ($existing + $n !== $qty) {
                return "Barang ONT: stok akan di-set {$qty}, tetapi SN di gudang akan berjumlah " . ($existing + $n)
                    . " ({$existing} sudah ada + {$n} baru). Sertakan SN sebanyak selisihnya, atau hapus SN lewat daftar SN bila stok dikurangi.";
            }
            return null;
        }
        if ($n !== $qty) {
            return "Barang ONT: jumlah SN ({$n}) harus sama dengan qty ({$qty}).";
        }
        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock_current', '<=', 'stock_minimum');
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->stock_current <= $this->stock_minimum;
    }

    public static function generateCode(): string
    {
        do {
            $code = 'B' . str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (static::where('code', $code)->exists());
        return $code;
    }
}

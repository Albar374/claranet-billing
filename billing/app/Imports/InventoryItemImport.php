<?php

namespace App\Imports;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Importer data barang gudang (admin global — reseller_id = null).
 * Menambah barang baru; baris dengan kode yang sudah ada dilewati (tidak overwrite).
 */
class InventoryItemImport implements ToCollection, WithHeadingRow
{
    public array $errors            = [];
    public int   $created           = 0;
    public int   $skipped           = 0;
    public int   $categoriesCreated = 0;
    public array $savedIds          = [];

    private ?Collection $categoriesByName = null;

    public function collection(Collection $rows): void
    {
        // Cache kategori global (case-insensitive): nama → id
        $this->categoriesByName = InventoryCategory::whereNull('reseller_id')
            ->pluck('id', 'name')
            ->mapWithKeys(fn($id, $name) => [strtolower(trim((string) $name)) => $id]);

        foreach ($rows as $i => $row) {
            $rowNum = $i + 2;
            $row    = array_combine(
                array_map(fn($k) => strtolower(trim((string) $k)), array_keys($row->toArray())),
                array_map(fn($v) => is_string($v) ? trim($v) : $v, array_values($row->toArray()))
            );

            $name = trim((string) ($row['nama'] ?? $row['name'] ?? ''));
            if ($name === '') { continue; } // baris kosong → skip diam-diam

            $code = trim((string) ($row['kode'] ?? $row['code'] ?? ''));
            $categoryName = trim((string) ($row['kategori'] ?? $row['category'] ?? ''));
            $unit         = trim((string) ($row['unit'] ?? $row['satuan'] ?? '')) ?: 'pcs';
            $costPrice    = $row['harga_modal'] ?? $row['cost_price'] ?? 0;
            $sellPrice    = $row['harga_jual']  ?? $row['sell_price'] ?? 0;
            $stock        = (int) ($row['stok'] ?? $row['stock'] ?? $row['stock_current'] ?? 0);
            $stockMin     = (int) ($row['stok_minimum'] ?? $row['stock_minimum'] ?? 0);
            $location     = trim((string) ($row['lokasi'] ?? $row['location'] ?? ''));
            $sn           = trim((string) ($row['sn'] ?? ''));
            $description  = trim((string) ($row['deskripsi'] ?? $row['description'] ?? ''));
            $isActive     = $row['aktif'] ?? $row['is_active'] ?? 1;

            // Validasi angka
            if (!is_numeric($costPrice) || (float) $costPrice < 0) {
                $this->errors[] = "Baris {$rowNum} ({$name}): harga modal '{$costPrice}' tidak valid — dilewati.";
                $this->skipped++;
                continue;
            }
            if (!is_numeric($sellPrice) || (float) $sellPrice < 0) {
                $this->errors[] = "Baris {$rowNum} ({$name}): harga jual '{$sellPrice}' tidak valid — dilewati.";
                $this->skipped++;
                continue;
            }

            // Duplikat berdasarkan kode (jika diisi)
            if ($code !== '' && InventoryItem::where('code', $code)->exists()) {
                $this->errors[] = "Baris {$rowNum} ({$name}): kode '{$code}' sudah ada — dilewati.";
                $this->skipped++;
                continue;
            }

            // Resolve kategori (opsional) — kalau belum ada, buat otomatis.
            $categoryId = null;
            if ($categoryName !== '') {
                $categoryId = $this->categoriesByName[strtolower($categoryName)] ?? null;
                if (!$categoryId) {
                    $cat = InventoryCategory::create([
                        'reseller_id' => null,
                        'name'        => $categoryName,
                        'is_active'   => true,
                    ]);
                    $categoryId = $cat->id;
                    $this->categoriesByName[strtolower($categoryName)] = $categoryId;
                    $this->categoriesCreated++;
                }
            }

            try {
                DB::transaction(function () use (
                    $code, $name, $categoryId, $unit, $costPrice, $sellPrice,
                    $stock, $stockMin, $location, $sn, $description, $isActive
                ) {
                    $item = InventoryItem::create([
                        'reseller_id'           => null,
                        'inventory_category_id' => $categoryId,
                        'code'                  => $code !== '' ? $code : InventoryItem::generateCode(),
                        'name'                  => $name,
                        'description'           => $description ?: null,
                        'unit'                  => $unit,
                        'cost_price'            => (float) $costPrice,
                        'sell_price'            => (float) $sellPrice,
                        'stock_current'         => max(0, $stock),
                        'stock_minimum'         => max(0, $stockMin),
                        'location'              => $location ?: null,
                        'is_active'             => $this->parseBool($isActive),
                        'sn'                    => $sn ?: null,
                    ]);

                    // Catat stok awal sebagai transaksi 'in' (samakan dgn itemStore)
                    if ($item->stock_current > 0) {
                        InventoryTransaction::create([
                            'reference_number'  => InventoryTransaction::generateRef(),
                            'inventory_item_id' => $item->id,
                            'type'              => 'in',
                            'quantity'          => $item->stock_current,
                            'stock_before'      => 0,
                            'stock_after'       => $item->stock_current,
                            'unit_price'        => $item->cost_price,
                            'reason'            => 'Stok awal (import)',
                            'sn'                => $sn ?: null,
                            'created_by'        => auth()->id(),
                        ]);
                    }

                    $this->created++;
                    $this->savedIds[] = $item->id;
                });
            } catch (\Throwable $e) {
                $this->errors[] = "Baris {$rowNum} ({$name}): gagal disimpan — " . $e->getMessage();
                $this->skipped++;
            }
        }
    }

    private function parseBool(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        $s = strtolower(trim((string) $v));
        if ($s === '') return true; // default aktif
        return in_array($s, ['1', 'true', 'yes', 'ya', 'aktif', 'on'], true);
    }
}

<?php
namespace App\Imports;

use App\Models\Addon;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;

class AddonImport implements ToCollection, WithHeadingRow
{
    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $name = trim((string) ($row['nama'] ?? $row['name'] ?? ''));

            if (!$name) {
                $this->errors[] = "Baris " . ($i + 2) . ": kolom 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }

            if (Addon::where('name', $name)->exists()) {
                $this->errors[] = "Baris " . ($i + 2) . ": Addon '{$name}' sudah ada, dilewati.";
                $this->skipped++;
                continue;
            }

            $price = preg_replace('/[^0-9.]/', '', (string) ($row['harga'] ?? $row['price'] ?? 0));

            Addon::create([
                'name'        => $name,
                'description' => trim((string) ($row['deskripsi'] ?? $row['description'] ?? '')),
                'price'       => (float) ($price ?: 0),
                'sort_order'  => (int) ($row['urutan'] ?? $row['sort_order'] ?? 0),
                'is_active'   => !in_array(strtolower((string) ($row['aktif'] ?? $row['is_active'] ?? 'ya')), ['tidak','no','false','0']),
            ]);
            $this->imported++;
        }
    }
}

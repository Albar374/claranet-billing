<?php
namespace App\Imports;

use App\Models\RepairType;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;

class RepairTypeImport implements ToCollection, WithHeadingRow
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

            if (RepairType::where('name', $name)->exists()) {
                $this->errors[] = "Baris " . ($i + 2) . ": Jenis Perbaikan '{$name}' sudah ada, dilewati.";
                $this->skipped++;
                continue;
            }

            RepairType::create([
                'name'            => $name,
                'description'     => trim((string) ($row['deskripsi'] ?? $row['description'] ?? '')),
                'points'          => (int) ($row['poin'] ?? $row['points'] ?? 0),
                'is_device_swap'  => in_array(strtolower((string) ($row['ganti_perangkat'] ?? $row['is_device_swap'] ?? 'tidak')), ['ya','yes','true','1']),
                'is_active'       => !in_array(strtolower((string) ($row['aktif'] ?? $row['is_active'] ?? 'ya')), ['tidak','no','false','0']),
            ]);
            $this->imported++;
        }
    }
}

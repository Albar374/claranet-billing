<?php
namespace App\Imports;

use App\Models\Vlan;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;

class VlanImport implements ToCollection, WithHeadingRow
{
    public array $errors  = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    private ?int $resellerId;

    public function __construct(?int $resellerId = null)
    {
        $this->resellerId = $resellerId;
    }

    public function collection(Collection $rows): void
    {
        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $name = trim((string) ($row['nama'] ?? $row['name'] ?? ''));
            $id   = isset($row['vlan_id']) ? (int) $row['vlan_id'] : null;

            if (!$name || !$id) {
                $this->errors[] = "Baris " . ($i + 2) . ": kolom 'vlan_id' dan 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }

            if (Vlan::where('vlan_id', $id)->where('reseller_id', $this->resellerId)->exists()) {
                $this->errors[] = "Baris " . ($i + 2) . ": VLAN ID {$id} sudah ada, dilewati.";
                $this->skipped++;
                continue;
            }

            Vlan::create([
                'reseller_id' => $this->resellerId,
                'vlan_id'     => $id,
                'name'        => $name,
                'description' => trim((string) ($row['deskripsi'] ?? $row['description'] ?? '')),
                'is_active'   => !in_array(strtolower((string) ($row['aktif'] ?? $row['is_active'] ?? 'ya')), ['tidak','no','false','0']),
            ]);
            $this->imported++;
        }
    }
}

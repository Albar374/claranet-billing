<?php
namespace App\Imports;

use App\Models\ComplaintType;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;

class ComplaintTypeImport implements ToCollection, WithHeadingRow
{
    public array $errors   = [];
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

            if (!$name) {
                $this->errors[] = "Baris " . ($i + 2) . ": kolom 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }

            // Duplikasi cek dalam scope reseller (atau global jika resellerId null)
            $exists = ComplaintType::where('name', $name)
                ->where('reseller_id', $this->resellerId)
                ->exists();
            if ($exists) {
                $this->errors[] = "Baris " . ($i + 2) . ": Jenis Gangguan '{$name}' sudah ada, dilewati.";
                $this->skipped++;
                continue;
            }

            $color = trim((string) ($row['warna'] ?? $row['color'] ?? '#6b7280'));
            if (!preg_match('/^#[0-9a-fA-F]{3,6}$/', $color)) $color = '#6b7280';

            ComplaintType::create([
                'reseller_id' => $this->resellerId,
                'name'        => $name,
                'description' => trim((string) ($row['deskripsi'] ?? $row['description'] ?? '')),
                'color'       => $color,
                'is_active'   => !in_array(strtolower((string) ($row['aktif'] ?? $row['is_active'] ?? 'ya')), ['tidak','no','false','0']),
                'show_in_app' => in_array(strtolower((string) ($row['tampil_di_app'] ?? $row['show_in_app'] ?? 'ya')), ['ya','yes','true','1']),
            ]);
            $this->imported++;
        }
    }
}

<?php
namespace App\Imports;

use App\Models\Regional;
use App\Models\Zone;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;

/**
 * Import Zona. Kolom: nama/name (wajib), regional (nama, opsional), deskripsi/description (opsional).
 * - Nama zona UNIK **case-insensitive** ("Jakarta" == "jakarta") → duplikat DILEWATI.
 * - Regional dicocokkan by nama (case-insensitive); bila diisi tapi belum ada → dibuat
 *   (hanya untuk zona ISP; regional selalu admin/reseller_id NULL).
 */
class ZoneImport implements ToCollection, WithHeadingRow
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
        // Nama zona yang sudah ada (lowercase) di scope reseller ini — cek duplikat case-insensitive.
        $existing = Zone::where('reseller_id', $this->resellerId)->pluck('name')
            ->mapWithKeys(fn ($n) => [mb_strtolower(trim($n)) => true]);
        // Regional (lowercase name => id) — hanya relevan untuk zona ISP.
        $regionals = Regional::pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower(trim($name)) => $id]);

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $name = trim((string) ($row['nama'] ?? $row['name'] ?? $row['zona'] ?? $row['zone'] ?? ''));

            if (!$name) {
                $this->errors[] = "Baris " . ($i + 2) . ": kolom 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }

            $key = mb_strtolower($name);
            if (isset($existing[$key])) {   // nama sama (abaikan besar/kecil) → lewati
                $this->errors[] = "Baris " . ($i + 2) . ": Zona '{$name}' sudah ada, dilewati.";
                $this->skipped++;
                continue;
            }

            // Regional (opsional, hanya untuk zona ISP) — cocokkan case-insensitive, buat kalau belum ada.
            $regionalId   = null;
            $regionalName = trim((string) ($row['regional'] ?? $row['regional_name'] ?? ''));
            if ($regionalName !== '' && $this->resellerId === null) {
                $rkey = mb_strtolower($regionalName);
                $regionalId = $regionals[$rkey] ?? null;
                if (!$regionalId) {
                    $regionalId = Regional::create(['name' => $regionalName, 'is_active' => true])->id;
                    $regionals[$rkey] = $regionalId;
                }
            }

            Zone::create([
                'reseller_id' => $this->resellerId,
                'regional_id' => $regionalId,
                'name'        => $name,
                'description' => trim((string) ($row['deskripsi'] ?? $row['description'] ?? '')) ?: null,
                'is_active'   => !in_array(strtolower((string) ($row['aktif'] ?? $row['is_active'] ?? 'ya')), ['tidak', 'no', 'false', '0']),
            ]);
            $existing[$key] = true; // cegah duplikat dalam file yang sama
            $this->imported++;
        }
    }
}

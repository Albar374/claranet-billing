<?php

namespace App\Imports;

use App\Models\IpPool;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class IpPoolImport implements ToCollection, WithHeadingRow
{
    public array $errors   = [];
    public int   $created  = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    /** ID pool yang berhasil disimpan (untuk sync ke Mikrotik setelah import). */
    public array $savedIds = [];

    public function collection(Collection $rows): void
    {
        foreach ($rows as $i => $row) {
            $row    = $row->toArray();
            $name   = trim((string) ($row['name']   ?? ''));
            $ranges = trim((string) ($row['ranges'] ?? ''));
            if (!$name) continue;

            // Lewati ISOLIR
            if (\App\Services\IsolirSyncService::isIsolirName($name)) {
                $this->skipped++;
                continue;
            }

            if (!$ranges) {
                $rowNum = $i + 2;
                $this->errors[] = "Baris {$rowNum} \"{$name}\": kolom ranges wajib diisi.";
                continue;
            }

            $comment = trim((string) ($row['comment'] ?? '')) ?: null;
            $exists  = IpPool::whereNull('reseller_id')->where('name', $name)->first();

            $pool = IpPool::updateOrCreate(
                ['name' => $name, 'reseller_id' => null],
                ['ranges' => $ranges, 'comment' => $comment]
            );
            $exists ? $this->updated++ : $this->created++;
            $this->savedIds[] = $pool->id;
        }
    }
}

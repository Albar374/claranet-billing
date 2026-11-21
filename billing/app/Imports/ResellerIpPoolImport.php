<?php

namespace App\Imports;

use App\Models\IpPool;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ResellerIpPoolImport implements ToCollection, WithHeadingRow
{
    public array $errors   = [];
    public int   $created  = 0;
    public int   $updated  = 0;
    public array $savedIds = [];

    public function __construct(private int $resellerId) {}

    public function collection(Collection $rows): void
    {
        foreach ($rows as $i => $row) {
            $row    = $row->toArray();
            $name   = trim((string) ($row['name']   ?? ''));
            $ranges = trim((string) ($row['ranges'] ?? ''));
            if (!$name) continue;

            if (!$ranges) {
                $this->errors[] = "Baris " . ($i + 2) . " \"{$name}\": kolom ranges wajib diisi.";
                continue;
            }

            $comment = trim((string) ($row['comment'] ?? '')) ?: null;
            $exists  = IpPool::where('reseller_id', $this->resellerId)->where('name', $name)->exists();

            $pool = IpPool::updateOrCreate(
                ['name' => $name, 'reseller_id' => $this->resellerId],
                ['ranges' => $ranges, 'comment' => $comment]
            );
            $exists ? $this->updated++ : $this->created++;
            $this->savedIds[] = $pool->id;
        }
    }
}

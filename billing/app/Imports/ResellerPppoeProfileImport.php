<?php

namespace App\Imports;

use App\Models\PppoeProfile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ResellerPppoeProfileImport implements ToCollection, WithHeadingRow
{
    public array $errors   = [];
    public int   $created  = 0;
    public int   $updated  = 0;
    public array $savedIds = [];

    public function __construct(private int $resellerId) {}

    public function collection(Collection $rows): void
    {
        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $name = trim((string) ($row['name'] ?? ''));
            if (!$name) continue;

            $up   = trim((string) ($row['rate_limit_up']   ?? ''));
            $down = trim((string) ($row['rate_limit_down'] ?? ''));

            if (!$up || !$down) {
                $this->errors[] = "Baris " . ($i + 2) . " \"{$name}\": rate_limit_up / rate_limit_down wajib diisi.";
                continue;
            }

            $priority = $row['priority'] ?? '';
            $fields   = [
                'rate_limit_up'        => $up,
                'rate_limit_down'      => $down,
                'burst_limit_up'       => $this->val($row, 'burst_limit_up'),
                'burst_limit_down'     => $this->val($row, 'burst_limit_down'),
                'burst_threshold_up'   => $this->val($row, 'burst_threshold_up'),
                'burst_threshold_down' => $this->val($row, 'burst_threshold_down'),
                'burst_time'           => $this->val($row, 'burst_time'),
                'priority'             => is_numeric($priority) ? (int) $priority : 8,
                'limit_at_up'          => $this->val($row, 'limit_at_up'),
                'limit_at_down'        => $this->val($row, 'limit_at_down'),
                'local_address'        => $this->val($row, 'local_address'),
                'remote_address'       => $this->val($row, 'remote_address'),
                'session_timeout'      => $this->val($row, 'session_timeout'),
                'idle_timeout'         => $this->val($row, 'idle_timeout'),
                'description'          => $this->val($row, 'description'),
                'is_active'            => true,
            ];

            $exists  = PppoeProfile::where('reseller_id', $this->resellerId)->where('name', $name)->exists();
            $profile = PppoeProfile::updateOrCreate(
                ['name' => $name, 'reseller_id' => $this->resellerId],
                $fields
            );
            $exists ? $this->updated++ : $this->created++;
            $this->savedIds[] = $profile->id;
        }
    }

    private function val(array $row, string $key): ?string
    {
        $v = trim((string) ($row[$key] ?? ''));
        return $v !== '' ? $v : null;
    }
}

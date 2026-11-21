<?php

namespace App\Imports;

use App\Models\Package;
use App\Models\Reseller;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Importer Paket Internet (universal — bisa untuk admin global, reseller, atau admin kemitraan).
 *
 * Mode resolve reseller_id per baris:
 *  - $forcedResellerId di-set      → semua baris di-assign ke reseller itu (reseller portal & admin kemitraan dgn reseller terpilih)
 *  - $allowResellerColumn = true   → resolve dari kolom "reseller" di baris (admin kemitraan global)
 *  - Selain itu                    → reseller_id = NULL (admin global)
 */
class PackageImport implements ToCollection, WithHeadingRow
{
    public array $errors   = [];
    public int   $created  = 0;
    public int   $skipped  = 0;
    public array $savedIds = [];

    private ?Collection $resellersByName = null;
    private ?Collection $regionalsByName = null;

    public function __construct(
        public ?int $forcedResellerId = null,
        public bool $allowResellerColumn = false,
    ) {}

    public function collection(Collection $rows): void
    {
        if ($this->allowResellerColumn) {
            // Cache lookup nama → id (case-insensitive)
            $this->resellersByName = Reseller::pluck('id', 'name')
                ->mapWithKeys(fn($id, $name) => [strtolower(trim((string) $name)) => $id]);
        }
        // Cache regional (case-insensitive) — regional hanya untuk paket ISP.
        $this->regionalsByName = \App\Models\Regional::pluck('id', 'name')
            ->mapWithKeys(fn($id, $name) => [strtolower(trim((string) $name)) => $id]);

        foreach ($rows as $i => $row) {
            $rowNum = $i + 2;
            $row    = $row->toArray();
            // Normalisasi key: lowercase + trim
            $row = array_combine(
                array_map(fn($k) => strtolower(trim((string) $k)), array_keys($row)),
                array_map(fn($v) => is_string($v) ? trim($v) : $v, array_values($row))
            );

            $name = trim((string) ($row['name'] ?? $row['nama'] ?? ''));
            if ($name === '') { continue; } // baris kosong → skip silent

            $type        = strtolower(trim((string) ($row['type'] ?? $row['tipe'] ?? 'pppoe')));
            $price       = $row['price'] ?? $row['harga'] ?? null;
            $billing     = (int) ($row['billing_cycle'] ?? $row['siklus'] ?? 1);
            $speedLimit  = trim((string) ($row['speed_limit']      ?? $row['kecepatan'] ?? ''));
            $profile     = trim((string) ($row['mikrotik_profile'] ?? $row['profile']   ?? ''));
            $description = trim((string) ($row['description']      ?? $row['deskripsi'] ?? ''));
            $isActive    = $row['is_active'] ?? $row['aktif'] ?? 1;
            $regionalName = trim((string) ($row['regional'] ?? ''));

            // Validasi
            if (!in_array($type, ['pppoe', 'static', 'hotspot'], true)) {
                $this->errors[] = "Baris {$rowNum} ({$name}): tipe '{$type}' tidak valid (harus pppoe/static/hotspot) — dilewati.";
                $this->skipped++;
                continue;
            }
            if (!is_numeric($price) || (float) $price < 0) {
                $this->errors[] = "Baris {$rowNum} ({$name}): harga '{$price}' tidak valid (harus angka >= 0) — dilewati.";
                $this->skipped++;
                continue;
            }

            // Resolve reseller_id
            $resellerId = $this->resolveResellerId($row, $name, $rowNum);
            if ($resellerId === false) {
                $this->skipped++;
                continue; // error sudah ditambahkan di resolver
            }

            // Resolve regional_id — HANYA untuk paket ISP (reseller_id null). Opsional:
            // kalau nama diisi tapi tak ada → peringatan non-blocking (regional kosong).
            $regionalId = null;
            if ($resellerId === null && $regionalName !== '') {
                $regionalId = $this->regionalsByName[strtolower($regionalName)] ?? null;
                if (!$regionalId) {
                    $this->errors[] = "Baris {$rowNum} ({$name}): peringatan — Regional '{$regionalName}' tidak ditemukan; diabaikan.";
                }
            }

            // Cek duplikat: nama unik dalam scope reseller_id + regional_id.
            // Nama paket yang sama TAPI beda regional tetap diizinkan (bukan duplikat).
            $exists = Package::where('name', $name)
                ->when($resellerId === null, fn($q) => $q->whereNull('reseller_id'))
                ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
                ->when($regionalId === null, fn($q) => $q->whereNull('regional_id'))
                ->when($regionalId !== null, fn($q) => $q->where('regional_id', $regionalId))
                ->exists();

            if ($exists) {
                $regLabel = $regionalName !== '' ? " (regional '{$regionalName}')" : ' (tanpa regional)';
                $this->errors[] = "Baris {$rowNum}: paket '{$name}'{$regLabel} sudah ada — dilewati (skip untuk hindari overwrite).";
                $this->skipped++;
                continue;
            }

            try {
                $pkg = Package::create([
                    'name'             => $name,
                    'type'             => $type,
                    'price'            => (float) $price,
                    'billing_cycle'    => $billing > 0 ? $billing : 1,
                    'speed_limit'      => $speedLimit ?: null,
                    'mikrotik_profile' => $profile ?: null,
                    'description'      => $description ?: null,
                    'is_active'        => $this->parseBool($isActive),
                    'reseller_id'      => $resellerId,
                    'regional_id'      => $regionalId,
                ]);
                $this->created++;
                $this->savedIds[] = $pkg->id;
            } catch (\Throwable $e) {
                $this->errors[] = "Baris {$rowNum} ({$name}): gagal disimpan — " . $e->getMessage();
                $this->skipped++;
            }
        }
    }

    /**
     * Resolve reseller_id sesuai mode.
     * Return: int | null (NULL = paket admin global) | false (error → skip baris).
     */
    private function resolveResellerId(array $row, string $name, int $rowNum): int|null|false
    {
        // Mode forced: semua baris ke reseller tertentu
        if ($this->forcedResellerId !== null) {
            return $this->forcedResellerId;
        }

        // Mode kemitraan global: baca dari kolom reseller
        if ($this->allowResellerColumn) {
            $resellerName = trim((string) ($row['reseller'] ?? ''));
            if ($resellerName === '') {
                $this->errors[] = "Baris {$rowNum} ({$name}): kolom reseller wajib diisi — dilewati.";
                return false;
            }
            $id = $this->resellersByName[strtolower($resellerName)] ?? null;
            if (!$id) {
                $this->errors[] = "Baris {$rowNum} ({$name}): reseller '{$resellerName}' tidak ditemukan — dilewati.";
                return false;
            }
            return (int) $id;
        }

        // Mode admin global → reseller_id NULL
        return null;
    }

    private function parseBool(mixed $v): bool
    {
        if (is_bool($v)) return $v;
        $s = strtolower(trim((string) $v));
        return in_array($s, ['1', 'true', 'yes', 'ya', 'aktif', 'on'], true);
    }
}

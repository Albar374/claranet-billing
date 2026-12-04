<?php

namespace App\Imports\Concerns;

use App\Models\Package;

/**
 * Helper bersama importer Layanan Pelanggan (FUP, Poin Loyalitas, Speed Boost).
 * Dipakai bersama ImportHelpers. Importer: public $errors / $imported (baru) / $updated / $skipped.
 */
trait LayananImportRow
{
    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }

    /** Baris kosong (semua sel kosong). */
    private function blank(array $row): bool
    {
        return !array_filter($row, fn ($v) => trim((string) $v) !== '');
    }

    /** Nilai mentah kolom pertama yang terisi (angka Excel tetap angka). */
    private function cell(array $row, string ...$keys): mixed
    {
        foreach ($keys as $k) {
            $v = $row[$k] ?? null;
            if ($v !== null && trim((string) $v) !== '') {
                return is_string($v) ? trim($v) : $v;
            }
        }
        return null;
    }

    /** Angka opsional: null bila kosong, false bila tidak valid. */
    private function numOrNull(array $row, string ...$keys): float|false|null
    {
        $raw = $this->cell($row, ...$keys);
        if ($raw === null) return null;
        $n = $this->num($raw);
        return $n === null ? false : $n;
    }

    /** Bilangan bulat opsional: null bila kosong, false bila tidak valid. */
    private function intOrNull(array $row, string ...$keys): int|false|null
    {
        $n = $this->numOrNull($row, ...$keys);
        if ($n === null || $n === false) return $n;
        return floor($n) == $n ? (int) $n : false;
    }

    /** Kolom boolean: nilai kosong → $default. */
    private function flag(array $row, bool $default, string ...$keys): bool
    {
        return $this->bool($this->cell($row, ...$keys), $default);
    }

    /** Peta nama paket (lowercase) → id; paket ISP (reseller_id NULL) diutamakan bila nama kembar. */
    private function packageMap(): array
    {
        $map = [];
        foreach (Package::query()->orderByRaw('reseller_id IS NULL DESC')->orderBy('id')->get(['id', 'name', 'reseller_id']) as $p) {
            $map[mb_strtolower(trim((string) $p->name))] ??= (int) $p->id;
        }
        return $map;
    }
}

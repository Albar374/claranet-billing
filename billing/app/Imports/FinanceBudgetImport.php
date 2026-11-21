<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\FinanceBudget;
use App\Models\FinanceCategory;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Anggaran Pengeluaran (finance_budgets) — satu baris = anggaran satu kategori pengeluaran per bulan.
 * Kolom: kategori* (nama kategori pengeluaran), periode* (YYYY-MM), nominal* (> 0), catatan.
 * - Kunci = kategori + periode (unik di tabel) → bila sudah ada, nominal (& catatan bila diisi) DIPERBARUI,
 *   sama seperti simpan anggaran di menu Anggaran. Nominal 0/kosong tidak menghapus anggaran.
 * - Kategori tak dikenal / bukan kategori pengeluaran → baris ditolak.
 */
class FinanceBudgetImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;
    public int   $updated  = 0;

    public function collection(Collection $rows): void
    {
        $expense = [];
        $income  = [];
        foreach (FinanceCategory::orderBy('id')->get(['id', 'name', 'type']) as $c) {
            $n = mb_strtolower(trim((string) $c->name));
            if ($c->type === 'expense') $expense[$n] ??= (int) $c->id;
            else $income[$n] = true;
        }

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = $i + 2;

            if ($this->blank($row)) continue;

            $catName = $this->str($row, 'kategori', 'category', 'nama_kategori');
            if ($catName === '') {
                $this->fail($line, "kolom 'kategori' wajib diisi.");
                continue;
            }
            $n = mb_strtolower($catName);
            $categoryId = $expense[$n] ?? null;
            if (!$categoryId) {
                $this->fail($line, isset($income[$n])
                    ? "kategori '{$catName}' adalah kategori pemasukan — anggaran hanya untuk kategori pengeluaran."
                    : "kategori pengeluaran '{$catName}' tidak ditemukan di Kategori Keuangan.");
                continue;
            }

            $periodRaw = $row['periode'] ?? $row['period'] ?? $row['bulan'] ?? null;
            $period    = $this->period($periodRaw);
            if (!$period) {
                $this->fail($line, trim((string) $periodRaw) === ''
                    ? "kolom 'periode' wajib diisi (format YYYY-MM, mis. 2026-11)."
                    : "periode '" . trim((string) $periodRaw) . "' tidak valid (format YYYY-MM, mis. 2026-11).");
                continue;
            }

            $amountRaw = $this->raw($row, 'nominal', 'anggaran', 'jumlah', 'amount');
            $amount    = $amountRaw === null ? null : $this->num($amountRaw);
            if ($amount === null || $amount <= 0 || $amount >= 1e13) {
                $this->fail($line, $amountRaw === null
                    ? "kolom 'nominal' wajib diisi."
                    : "nominal '{$amountRaw}' tidak valid (angka lebih dari 0; anggaran tidak dihapus lewat import).");
                continue;
            }

            $notes  = mb_substr($this->str($row, 'catatan', 'keterangan', 'notes'), 0, 255);
            $budget = FinanceBudget::firstOrNew(['category_id' => $categoryId, 'period' => $period]);
            $isNew  = !$budget->exists;
            if ($isNew) {
                $budget->created_by = auth()->id();
            }
            $budget->amount = round($amount, 2);
            if ($notes !== '' || $isNew) {
                $budget->notes = $notes !== '' ? $notes : null;
            }
            $budget->save();

            $isNew ? $this->imported++ : $this->updated++;
        }
    }

    /** Periode 'YYYY-MM' dari "2026-11", "2026/11", "11/2026", "11-2026", tanggal, atau serial tanggal Excel. */
    private function period(mixed $v): ?string
    {
        if ($v === null || (is_string($v) && trim($v) === '')) return null;
        if (is_string($v)) {
            $s = trim($v);
            if (preg_match('/^(\d{4})[-\/.](\d{1,2})$/', $s, $m)) {
                $y = (int) $m[1]; $mo = (int) $m[2];
            } elseif (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $s, $m)) {
                $y = (int) $m[2]; $mo = (int) $m[1];
            }
            if (isset($y, $mo)) {
                return ($mo >= 1 && $mo <= 12 && $y >= 1900 && $y <= 9999) ? sprintf('%04d-%02d', $y, $mo) : null;
            }
        }
        $date = $this->date($v);
        return $date ? substr($date, 0, 7) : null;
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }

    /** Nilai mentah kolom pertama yang terisi (angka Excel tetap numerik agar num() tidak salah baca titik desimal). */
    private function raw(array $row, string ...$keys): mixed
    {
        foreach ($keys as $k) {
            if (isset($row[$k]) && trim((string) $row[$k]) !== '') return is_string($row[$k]) ? trim($row[$k]) : $row[$k];
        }
        return null;
    }

    private function blank(array $row): bool
    {
        return collect($row)->every(fn ($v) => trim((string) $v) === '');
    }
}

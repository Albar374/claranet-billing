<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\FinanceCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Kategori Keuangan (finance_categories).
 * Kolom: nama*, jenis* (pemasukan/pengeluaran), warna, catatan, aktif, urutan, kecuali_laba_rugi.
 * - Kunci duplikat = nama + jenis (case-insensitive) → kategori yang sudah ada DILEWATI.
 * - Akun Bagan Akun untuk kategori dibuat otomatis saat kategori pertama kali dipakai transaksi.
 */
class FinanceCategoryImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public const TYPE_ALIASES = [
        'income' => 'income', 'pemasukan' => 'income', 'masuk' => 'income', 'pendapatan' => 'income',
        'expense' => 'expense', 'pengeluaran' => 'expense', 'keluar' => 'expense', 'beban' => 'expense', 'biaya' => 'expense',
    ];

    public const TYPE_TEXT = ['income' => 'pemasukan', 'expense' => 'pengeluaran'];

    public function collection(Collection $rows): void
    {
        $hasPl = Schema::hasColumn('finance_categories', 'exclude_from_pl');

        $existing = FinanceCategory::get(['name', 'type'])
            ->mapWithKeys(fn ($c) => [$c->type . '|' . mb_strtolower(trim((string) $c->name)) => true]);

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = $i + 2;
            $name = $this->str($row, 'nama', 'name', 'kategori');

            if ($name === '') {
                if ($this->blank($row)) continue;
                $this->fail($line, "kolom 'nama' wajib diisi.");
                continue;
            }
            if (mb_strlen($name) > 150) {
                $this->fail($line, 'nama kategori maksimal 150 karakter.');
                continue;
            }

            $typeRaw = mb_strtolower($this->str($row, 'jenis', 'tipe', 'type'));
            $type    = self::TYPE_ALIASES[$typeRaw] ?? null;
            if (!$type) {
                $this->fail($line, $typeRaw === ''
                    ? "kolom 'jenis' wajib diisi (pemasukan / pengeluaran)."
                    : "jenis '{$typeRaw}' tidak dikenal (pakai: pemasukan, pengeluaran).");
                continue;
            }

            $key = $type . '|' . mb_strtolower($name);
            if (isset($existing[$key])) {
                $this->fail($line, "Kategori " . self::TYPE_TEXT[$type] . " '{$name}' sudah ada, dilewati.");
                continue;
            }

            $sortRaw = $this->str($row, 'urutan', 'sort_order');
            $data = [
                'name'       => $name,
                'type'       => $type,
                'color'      => mb_substr($this->str($row, 'warna', 'color'), 0, 20) ?: null,
                'notes'      => mb_substr($this->str($row, 'catatan', 'keterangan', 'notes'), 0, 255) ?: null,
                'is_active'  => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
                'sort_order' => max(0, $sortRaw === '' ? 0 : (int) ($this->num($sortRaw) ?? 0)),
            ];
            if ($hasPl) {
                $data['exclude_from_pl'] = $this->bool($row['kecuali_laba_rugi'] ?? $row['exclude_from_pl'] ?? null, false);
            }

            FinanceCategory::create($data);
            $existing[$key] = true;
            $this->imported++;
        }
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }

    private function blank(array $row): bool
    {
        return collect($row)->every(fn ($v) => trim((string) $v) === '');
    }
}

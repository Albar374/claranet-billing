<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Item Biaya per POP/Area (Laba per POP/Area) — perusahaan aktif (koneksi default).
 * Kolom: dimensi*, pop_area*, kategori, nama*, sumber, nominal, referensi_sumber, alokasi_persen, periode_mulai,
 *        periode_akhir, aktif, catatan.
 * - dimensi: pop | odc | area | regional. pop_area: NAMA POP/ODC/Area/Regional (case-insensitive, harus sudah ada).
 * - Dicocokkan dengan (dimensi, POP/area, nama item) tanpa membedakan huruf besar/kecil:
 *   sudah ada → DIPERBARUI, belum ada → dibuat. Tidak pernah menghapus data.
 * - sumber fixed = nominal tetap / bulan; finance_recurring = referensi_sumber berisi deskripsi Biaya Rutin
 *   (pengeluaran); finance_category = nama kategori pengeluaran Transaksi Kas; finance_bill = nama supplier
 *   Hutang Vendor. Aturan validasi sama dengan form item biaya.
 */
class ProfitCostItemImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const SOURCE_ALIASES = [
        'fixed' => 'fixed', 'tetap' => 'fixed', 'nominal' => 'fixed', 'nominal tetap' => 'fixed',
        'finance_recurring' => 'finance_recurring', 'biaya rutin' => 'finance_recurring', 'biaya_rutin' => 'finance_recurring', 'rutin' => 'finance_recurring',
        'finance_category' => 'finance_category', 'kategori' => 'finance_category', 'kategori kas' => 'finance_category', 'kategori_kas' => 'finance_category',
        'finance_bill' => 'finance_bill', 'hutang vendor' => 'finance_bill', 'hutang_vendor' => 'finance_bill', 'supplier' => 'finance_bill',
    ];

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Profit::ready()) {
            $this->errors[] = 'Tabel Laba per POP/Area belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $entityIndex = [];   // dim => nama (lowercase) => [id => nama]
        foreach (array_keys(Profit::DIMENSIONS) as $d) {
            foreach (Profit::entities($d) as $id => $n) $entityIndex[$d][mb_strtolower(trim($n))][(int) $id] = $n;
        }
        $recurrings = $this->index(fn () => Schema::hasTable('finance_recurrings')
            ? DB::table('finance_recurrings')->where('type', 'expense')->pluck('description', 'id')->all() : []);
        $categories = $this->index(fn () => Schema::hasTable('finance_categories')
            ? DB::table('finance_categories')->where('type', 'expense')->pluck('name', 'id')->all() : []);
        $seen = [];
        $changed = false;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;

            $dim = $this->dimension($this->str($row, 'dimensi', 'dimension', 'jenis'));
            if (!$dim) { $this->fail("{$line}: kolom 'dimensi' wajib: pop, odc, area atau regional."); continue; }
            $dimLabel = Profit::DIMENSIONS[$dim];

            $entName = $this->str($row, 'pop_area', 'pop', 'area', 'lokasi');
            if ($entName === '') { $this->fail("{$line}: kolom 'pop_area' (nama {$dimLabel}) wajib diisi."); continue; }
            $ents = $entityIndex[$dim][mb_strtolower($entName)] ?? [];
            if (!$ents) { $this->fail("{$line}: {$dimLabel} '{$entName}' tidak ditemukan."); continue; }
            if (count($ents) > 1) { $this->fail("{$line}: ada lebih dari satu {$dimLabel} bernama '{$entName}'."); continue; }
            $scopeId = (int) array_key_first($ents);
            $scopeName = (string) $ents[$scopeId];

            $name = $this->str($row, 'nama', 'name', 'nama_biaya');
            if ($name === '' || mb_strlen($name) > 150) { $this->fail("{$line}: kolom 'nama' wajib diisi (maks 150 karakter)."); continue; }
            $key = $dim . '|' . $scopeId . '|' . mb_strtolower($name);
            if (isset($seen[$key])) { $this->fail("{$line}: item '{$name}' untuk {$dimLabel} {$scopeName} muncul lebih dari sekali di file, dilewati."); continue; }
            $seen[$key] = true;

            $matches = ProfitCostItem::query()->where('scope_type', $dim)->where('scope_id', $scopeId)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->get();
            if ($matches->count() > 1) { $this->fail("{$line}: ada lebih dari satu item '{$name}' di {$dimLabel} {$scopeName}."); continue; }
            $existing = $matches->first();

            $category = $this->category($this->str($row, 'kategori', 'category'), $existing?->category ?? 'lainnya');
            if (!$category) { $this->fail("{$line}: kolom 'kategori' harus: " . implode(', ', array_keys(ProfitCostItem::CATEGORIES)) . '.'); continue; }

            $srcRaw = mb_strtolower($this->str($row, 'sumber', 'source'));
            $source = $srcRaw === '' ? ($existing?->source ?? 'fixed') : (self::SOURCE_ALIASES[$srcRaw] ?? null);
            if (!$source) { $this->fail("{$line}: kolom 'sumber' harus: fixed, finance_recurring, finance_category atau finance_bill."); continue; }

            $amount = 0.0;
            $sourceId = null;
            $sourceText = null;
            $ref = $this->str($row, 'referensi_sumber', 'referensi', 'source_ref');
            if ($source === 'fixed') {
                $raw = $row['nominal'] ?? null;
                $amount = $this->num($raw) ?? (trim((string) $raw) === '' ? 0.0 : -1.0);
                if ($amount < 0 || $amount > 9999999999999) { $this->fail("{$line}: kolom 'nominal' harus angka ≥ 0."); continue; }
            } elseif ($source === 'finance_recurring') {
                $ids = $recurrings[mb_strtolower($ref)] ?? [];
                if (count($ids) !== 1) { $this->fail("{$line}: 'referensi_sumber' harus deskripsi Biaya Rutin (pengeluaran) yang ada & unik" . ($ref !== '' ? " — '{$ref}'" : '') . '.'); continue; }
                $sourceId = $ids[0];
            } elseif ($source === 'finance_category') {
                $ids = $categories[mb_strtolower($ref)] ?? [];
                if (count($ids) !== 1) { $this->fail("{$line}: 'referensi_sumber' harus nama kategori pengeluaran Transaksi Kas yang ada & unik" . ($ref !== '' ? " — '{$ref}'" : '') . '.'); continue; }
                $sourceId = $ids[0];
            } else {
                if ($ref === '' || mb_strlen($ref) > 191) { $this->fail("{$line}: 'referensi_sumber' wajib berisi nama supplier Hutang Vendor (maks 191 karakter)."); continue; }
                $sourceText = $ref;
            }

            $allocRaw = $row['alokasi_persen'] ?? null;
            $alloc = trim((string) $allocRaw) === '' ? (float) ($existing?->allocation_percent ?? 100) : $this->num($allocRaw);
            if ($alloc === null || $alloc < 0 || $alloc > 100) { $this->fail("{$line}: kolom 'alokasi_persen' harus angka 0 – 100."); continue; }

            $start = $this->period($row['periode_mulai'] ?? null);
            $end = $this->period($row['periode_akhir'] ?? null);
            if ($start === false || $end === false) { $this->fail("{$line}: periode harus format YYYY-MM (mis. 2026-12)."); continue; }
            if ($start && $end && strcmp($end, $start) < 0) { $this->fail("{$line}: periode akhir tidak boleh sebelum periode mulai."); continue; }

            $notes = $this->str($row, 'catatan', 'notes');
            if (mb_strlen($notes) > 2000) { $this->fail("{$line}: kolom 'catatan' maks 2000 karakter."); continue; }

            $data = [
                'scope_type'         => $dim,
                'scope_id'           => $scopeId,
                'scope_name'         => mb_substr($scopeName, 0, 150),
                'category'           => $category,
                'name'               => $name,
                'source'             => $source,
                'amount'             => round($amount, 2),
                'source_id'          => $sourceId,
                'source_text'        => $sourceText,
                'allocation_percent' => round($alloc, 2),
                'start_period'       => $start ?: null,
                'end_period'         => $end ?: null,
                'is_active'          => $this->bool($row['aktif'] ?? null, $existing ? (bool) $existing->is_active : true),
                'notes'              => $notes !== '' ? $notes : null,
            ];
            if ($existing) {
                $existing->update($data);
                $this->updated++;
            } else {
                ProfitCostItem::create($data + ['created_by' => auth()->id()]);
                $this->imported++;
            }
            $changed = true;
        }

        if ($changed) Profit::flush();
    }

    /** [id => teks] → [teks lowercase => [id, ...]] (query gagal → []). */
    private function index(callable $load): array
    {
        try {
            $out = [];
            foreach ((array) $load() as $id => $text) $out[mb_strtolower(trim((string) $text))][] = (int) $id;
            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    private function dimension(string $v): ?string
    {
        $v = mb_strtolower(trim($v));
        if (array_key_exists($v, Profit::DIMENSIONS)) return $v;
        if (in_array($v, ['area', 'zona'], true)) return 'zone';
        foreach (Profit::DIMENSIONS as $k => $label) {
            if (mb_strtolower($label) === $v) return $k;
        }
        return null;
    }

    private function category(string $v, string $default): ?string
    {
        $v = mb_strtolower(trim($v));
        if ($v === '') return $default;
        if (array_key_exists($v, ProfitCostItem::CATEGORIES)) return $v;
        foreach (ProfitCostItem::CATEGORIES as $k => $label) {
            if (mb_strtolower($label) === $v) return $k;
        }
        return null;
    }

    /** 'YYYY-MM' | null (kosong) | false (tidak valid). Terima "2026-12", "12/2026", tanggal, atau serial tanggal Excel. */
    private function period(mixed $v): string|null|false
    {
        if ($v === null || trim((string) $v) === '') return null;
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})$/', $s, $m)) {
            [$y, $mo] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $s, $m)) {
            [$y, $mo] = [(int) $m[2], (int) $m[1]];
        } else {
            $d = $this->date($v);
            if (!$d) return false;
            [$y, $mo] = [(int) substr($d, 0, 4), (int) substr($d, 5, 2)];
        }
        return ($mo >= 1 && $mo <= 12 && $y >= 2000 && $y <= 2100) ? sprintf('%04d-%02d', $y, $mo) : false;
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

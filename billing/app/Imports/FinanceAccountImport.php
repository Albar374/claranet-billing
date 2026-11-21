<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\FinanceAccount;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Akun Kas & Bank (finance_accounts).
 * Kolom: nama*, jenis (kas/bank/ewallet/lainnya), nama_bank, no_rekening, atas_nama, saldo_awal, catatan, aktif, urutan.
 * - Nama akun dicocokkan case-insensitive → akun yang sudah ada DILEWATI (saldo awal akun lama tidak diubah).
 * - Disimpan lewat Eloquent seperti menu Akun Kas & Bank → akun kas di Bagan Akun & jurnal saldo awal
 *   dibuat otomatis oleh AccountingObserver.
 */
class FinanceAccountImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    /** Alias jenis → kode tipe finance_accounts. */
    public const TYPE_ALIASES = [
        'cash' => 'cash', 'kas' => 'cash', 'tunai' => 'cash', 'kas tunai' => 'cash',
        'bank' => 'bank', 'rekening' => 'bank', 'rekening bank' => 'bank',
        'ewallet' => 'ewallet', 'e-wallet' => 'ewallet', 'e wallet' => 'ewallet', 'dompet digital' => 'ewallet',
        'other' => 'other', 'lainnya' => 'other', 'lain-lain' => 'other', 'lain' => 'other',
    ];

    /** Kode tipe → teks di template/export. */
    public const TYPE_TEXT = ['cash' => 'kas', 'bank' => 'bank', 'ewallet' => 'ewallet', 'other' => 'lainnya'];

    public function collection(Collection $rows): void
    {
        $existing = FinanceAccount::pluck('name')
            ->mapWithKeys(fn ($n) => [mb_strtolower(trim((string) $n)) => true]);

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = $i + 2;
            $name = $this->str($row, 'nama', 'name', 'nama_akun', 'akun');

            if ($name === '') {
                if ($this->blank($row)) continue;
                $this->fail($line, "kolom 'nama' wajib diisi.");
                continue;
            }
            if (mb_strlen($name) > 150) {
                $this->fail($line, "nama akun maksimal 150 karakter.");
                continue;
            }

            $key = mb_strtolower($name);
            if (isset($existing[$key])) {
                $this->fail($line, "Akun '{$name}' sudah ada, dilewati.");
                continue;
            }

            $typeRaw = mb_strtolower($this->str($row, 'jenis', 'tipe', 'type'));
            $type    = $typeRaw === '' ? 'cash' : (self::TYPE_ALIASES[$typeRaw] ?? null);
            if (!$type) {
                $this->fail($line, "jenis '{$typeRaw}' tidak dikenal (pakai: kas, bank, ewallet, lainnya).");
                continue;
            }

            $openingRaw = $this->raw($row, 'saldo_awal', 'opening_balance');
            $opening    = $openingRaw === null ? 0.0 : $this->num($openingRaw);
            if ($opening === null || $opening < 0) {
                $this->fail($line, "saldo_awal '{$openingRaw}' tidak valid (angka ≥ 0).");
                continue;
            }

            $sortRaw = $this->str($row, 'urutan', 'sort_order');
            $sort    = $sortRaw === '' ? 0 : (int) ($this->num($sortRaw) ?? 0);

            FinanceAccount::create([
                'name'            => $name,
                'type'            => $type,
                'bank_name'       => mb_substr($this->str($row, 'nama_bank', 'bank', 'bank_name'), 0, 150) ?: null,
                'account_number'  => mb_substr($this->str($row, 'no_rekening', 'nomor_rekening', 'account_number'), 0, 100) ?: null,
                'account_holder'  => mb_substr($this->str($row, 'atas_nama', 'pemilik', 'account_holder'), 0, 150) ?: null,
                'opening_balance' => round($opening, 2),
                'notes'           => mb_substr($this->str($row, 'catatan', 'keterangan', 'notes'), 0, 255) ?: null,
                'is_active'       => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
                'sort_order'      => max(0, $sort),
            ]);
            $existing[$key] = true; // cegah duplikat dalam file yang sama
            $this->imported++;
        }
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

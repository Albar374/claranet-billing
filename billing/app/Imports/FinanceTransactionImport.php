<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Transaksi Kas (finance_transactions).
 * Kolom: tanggal*, jenis* (pemasukan/pengeluaran/transfer), akun*, akun_tujuan (wajib utk transfer),
 *        kategori, nominal*, keterangan, referensi, no_transaksi.
 * - Akun & kategori dicocokkan by NAMA (case-insensitive); akun/kategori tak dikenal → baris DITOLAK.
 *   Kategori harus sejenis dengan transaksi (pemasukan ↔ kategori pemasukan); transfer tanpa kategori.
 * - Duplikat tidak bisa dideteksi pasti → semua baris valid DIIMPORT sebagai transaksi baru, KECUALI
 *   baris yang kolom no_transaksi-nya sudah ada di sistem (hasil Export) → dilewati.
 * - Disimpan lewat Eloquent persis seperti FinanceController::transactionsStore (nomor FIN-YYYYMM-####,
 *   created_by = user import) → saldo akun (dihitung dari transaksi) & jurnal akuntansi otomatis
 *   (AccountingObserver) tetap konsisten.
 */
class FinanceTransactionImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public const TYPE_ALIASES = [
        'income' => 'income', 'pemasukan' => 'income', 'masuk' => 'income', 'kas masuk' => 'income',
        'expense' => 'expense', 'pengeluaran' => 'expense', 'keluar' => 'expense', 'kas keluar' => 'expense',
        'transfer' => 'transfer', 'mutasi' => 'transfer', 'pindah dana' => 'transfer',
    ];

    public const TYPE_TEXT = ['income' => 'pemasukan', 'expense' => 'pengeluaran', 'transfer' => 'transfer'];

    public function collection(Collection $rows): void
    {
        // nama akun (lowercase) → id; nama ganda → akun dengan id terkecil.
        $accounts = [];
        foreach (FinanceAccount::orderBy('id')->get(['id', 'name']) as $a) {
            $accounts[mb_strtolower(trim((string) $a->name))] ??= (int) $a->id;
        }
        // "tipe|nama" (lowercase) → id kategori.
        $categories = [];
        $categoryTypes = []; // nama → [tipe...] untuk pesan galat yang jelas
        foreach (FinanceCategory::orderBy('id')->get(['id', 'name', 'type']) as $c) {
            $n = mb_strtolower(trim((string) $c->name));
            $categories[$c->type . '|' . $n] ??= (int) $c->id;
            $categoryTypes[$n][] = $c->type;
        }
        $existingNumbers = FinanceTransaction::pluck('trx_number')
            ->mapWithKeys(fn ($n) => [mb_strtoupper(trim((string) $n)) => true]);

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = $i + 2;

            if ($this->blank($row)) continue;

            $number = $this->str($row, 'no_transaksi', 'nomor_transaksi', 'trx_number');
            if ($number !== '' && isset($existingNumbers[mb_strtoupper($number)])) {
                $this->fail($line, "transaksi {$number} sudah ada, dilewati.");
                continue;
            }

            $dateRaw = $row['tanggal'] ?? $row['tgl'] ?? $row['trx_date'] ?? null;
            $date    = $this->date($dateRaw);
            if (!$date) {
                $this->fail($line, trim((string) $dateRaw) === ''
                    ? "kolom 'tanggal' wajib diisi."
                    : "tanggal '" . trim((string) $dateRaw) . "' tidak valid (pakai format YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }

            $typeRaw = mb_strtolower($this->str($row, 'jenis', 'tipe', 'type'));
            $type    = self::TYPE_ALIASES[$typeRaw] ?? null;
            if (!$type) {
                $this->fail($line, $typeRaw === ''
                    ? "kolom 'jenis' wajib diisi (pemasukan / pengeluaran / transfer)."
                    : "jenis '{$typeRaw}' tidak dikenal (pakai: pemasukan, pengeluaran, transfer).");
                continue;
            }

            $accName = $this->str($row, 'akun', 'akun_kas', 'akun_asal', 'account');
            if ($accName === '') {
                $this->fail($line, "kolom 'akun' wajib diisi.");
                continue;
            }
            $accountId = $accounts[mb_strtolower($accName)] ?? null;
            if (!$accountId) {
                $this->fail($line, "akun '{$accName}' tidak ditemukan di Akun Kas & Bank.");
                continue;
            }

            $amountRaw = $this->raw($row, 'nominal', 'jumlah', 'amount');
            $amount    = $amountRaw === null ? null : $this->num($amountRaw);
            if ($amount === null || $amount < 0.01 || $amount >= 1e13) {
                $this->fail($line, $amountRaw === null
                    ? "kolom 'nominal' wajib diisi."
                    : "nominal '{$amountRaw}' tidak valid (angka lebih dari 0).");
                continue;
            }

            $toAccountId = null;
            $categoryId  = null;
            $catName     = $this->str($row, 'kategori', 'category');

            if ($type === 'transfer') {
                $toName = $this->str($row, 'akun_tujuan', 'ke_akun', 'to_account');
                if ($toName === '') {
                    $this->fail($line, "kolom 'akun_tujuan' wajib diisi untuk transfer.");
                    continue;
                }
                $toAccountId = $accounts[mb_strtolower($toName)] ?? null;
                if (!$toAccountId) {
                    $this->fail($line, "akun tujuan '{$toName}' tidak ditemukan di Akun Kas & Bank.");
                    continue;
                }
                if ($toAccountId === $accountId) {
                    $this->fail($line, 'akun tujuan transfer harus berbeda dengan akun asal.');
                    continue;
                }
                if ($catName !== '') {
                    $this->fail($line, 'transfer tidak memakai kategori — kosongkan kolom kategori.');
                    continue;
                }
            } elseif ($catName !== '') {
                $n = mb_strtolower($catName);
                $categoryId = $categories[$type . '|' . $n] ?? null;
                if (!$categoryId) {
                    $msg = isset($categoryTypes[$n])
                        ? "kategori '{$catName}' adalah kategori " . FinanceCategoryImport::TYPE_TEXT[$categoryTypes[$n][0]]
                            . ', bukan ' . self::TYPE_TEXT[$type] . '.'
                        : "kategori '{$catName}' tidak ditemukan di Kategori Keuangan.";
                    $this->fail($line, $msg);
                    continue;
                }
            }

            $trx = FinanceTransaction::create([
                'trx_number'    => FinanceTransaction::generateNumber(),
                'type'          => $type,
                'account_id'    => $accountId,
                'to_account_id' => $toAccountId,
                'category_id'   => $categoryId,
                'amount'        => round($amount, 2),
                'trx_date'      => $date,
                'description'   => mb_substr($this->str($row, 'keterangan', 'deskripsi', 'description'), 0, 255) ?: null,
                'reference'     => mb_substr($this->str($row, 'referensi', 'reference', 'ref'), 0, 150) ?: null,
                'created_by'    => auth()->id(),
            ]);
            $existingNumbers[mb_strtoupper($trx->trx_number)] = true;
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

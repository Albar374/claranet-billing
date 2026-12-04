<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Customer;
use App\Models\WalletTransaction;
use App\Support\Features\Approval\ActionRegistry;
use App\Support\Features\Wallet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import saldo awal / penyesuaian saldo massal (Pengaturan → Import Data, key `saldo-pelanggan`).
 * Kolom: id_pelanggan*, nama_pelanggan (info), saldo_target, penyesuaian, catatan*, referensi.
 *
 * - saldo_target : saldo akhir yang diinginkan → selisih dengan saldo sekarang dicatat sebagai Penyesuaian
 *                  (+/-). Saldo sudah sama → dilewati, jadi import ulang file yang sama tidak mengubah apa pun.
 * - penyesuaian  : tambah (positif) / kurangi (negatif) saldo. Dicatat dengan referensi
 *                  IMPORT-<referensi> (kosong = sidik pelanggan+nominal+catatan); referensi yang sudah pernah
 *                  dipakai pelanggan itu dilewati → import ulang tidak menggandakan.
 * - Isi salah satu (saldo_target ATAU penyesuaian). catatan wajib bila ada perubahan saldo.
 * - Semua tulis lewat Wallet::credit / Wallet::debit (transaksi + lock, saldo tidak boleh minus).
 * - Pengurangan yang butuh Persetujuan Berjenjang (ActionRegistry::needs('wallet_debit')) DITOLAK — lakukan
 *   per pelanggan dari halaman Saldo agar masuk antrean persetujuan.
 * - Hanya pelanggan perusahaan aktif (koneksi default). Tanpa notifikasi WA ke pelanggan.
 */
class WalletBalanceImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const MAX_AMOUNT = 1000000000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Wallet::ready()) {
            $this->errors[] = 'Tabel saldo pelanggan belum ada. Jalankan php artisan migrate.';
            return;
        }

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $row = $row instanceof Collection ? $row->toArray() : (array) $row;

            $code    = $this->str($row, 'id_pelanggan', 'kode_pelanggan', 'customer_id');
            $rawT    = $this->str($row, 'saldo_target', 'saldo');
            $rawA    = $this->str($row, 'penyesuaian', 'nominal');
            $note    = $this->str($row, 'catatan', 'keterangan');
            $refUser = $this->str($row, 'referensi', 'ref');

            if ($code === '' && $rawT === '' && $rawA === '' && $note === '') continue; // baris kosong

            if ($code === '') {
                $this->fail($line, "kolom 'id_pelanggan' wajib diisi.");
                continue;
            }
            $customer = Customer::query()->where('customer_id', $code)->first();
            if (!$customer) {
                $this->fail($line, "pelanggan dengan ID '{$code}' tidak ditemukan.");
                continue;
            }
            if ($rawT !== '' && $rawA !== '') {
                $this->fail($line, "isi salah satu saja: 'saldo_target' atau 'penyesuaian'.");
                continue;
            }
            if ($rawT === '' && $rawA === '') {
                $this->fail($line, "isi 'saldo_target' atau 'penyesuaian'.");
                continue;
            }

            if ($rawT !== '') {
                $target = $this->num($rawT);
                if ($target === null || $target < 0 || $target > self::MAX_AMOUNT) {
                    $this->fail($line, "saldo_target '{$rawT}' tidak valid (0 – 1.000.000.000).");
                    continue;
                }
                $delta = round($target - Wallet::balance($customer), 2);
                if (abs($delta) < 0.01) {
                    $this->skipped++;   // saldo sudah sesuai
                    continue;
                }
                $reference = 'IMPORT-SALDO' . ($refUser !== '' ? '-' . $refUser : '');
            } else {
                $delta = $this->num($rawA);
                if ($delta === null || abs($delta) < 0.01 || abs($delta) > self::MAX_AMOUNT) {
                    $this->fail($line, "penyesuaian '{$rawA}' tidak valid (bukan 0, maks 1.000.000.000; negatif = kurangi saldo).");
                    continue;
                }
                $delta = round($delta, 2);
                $reference = 'IMPORT-' . ($refUser !== ''
                    ? $refUser
                    : substr(sha1($customer->id . '|' . number_format($delta, 2, '.', '') . '|' . mb_strtolower($note)), 0, 16));
                $reference = mb_substr($reference, 0, 118);
                if (WalletTransaction::query()->where('customer_id', $customer->id)->where('reference', $reference)->exists()) {
                    $this->fail($line, "penyesuaian ini sudah pernah diimport (referensi {$reference}). Isi kolom 'referensi' berbeda bila memang penyesuaian baru.");
                    continue;
                }
            }

            if ($note === '') {
                $this->fail($line, "kolom 'catatan' wajib diisi untuk perubahan saldo.");
                continue;
            }

            $amount = abs($delta);
            $label = 'Impor massal — ' . $note;
            try {
                if ($delta > 0) {
                    Wallet::credit($customer, $amount, 'adjustment', $label, $reference);
                } else {
                    if (ActionRegistry::needs('wallet_debit', $amount)) {
                        $this->fail($line, 'pengurangan saldo ' . Wallet::rp($amount) . ' butuh Persetujuan Berjenjang — lakukan dari halaman Saldo pelanggan agar masuk antrean persetujuan.');
                        continue;
                    }
                    Wallet::debit($customer, $amount, 'adjustment', $label, $reference);
                }
            } catch (\Throwable $e) {
                $this->fail($line, $e->getMessage());
                continue;
            }
            $this->imported++;
        }

        if ($this->imported > 0) {
            Log::info('[Wallet] user=' . auth()->id() . " import saldo massal: {$this->imported} diproses, {$this->skipped} dilewati");
        }
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }
}

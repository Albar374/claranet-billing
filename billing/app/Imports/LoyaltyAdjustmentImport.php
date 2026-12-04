<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Concerns\LayananImportRow;
use App\Models\Customer;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Penyesuaian (koreksi) Poin Loyalitas massal — lewat layanan Loyalty seperti form "Koreksi Poin Manual":
 * poin positif = Loyalty::award (sumber 'adjustment', ikut masa berlaku poin & notifikasi), negatif = Loyalty::spend
 * (FIFO, ditolak bila saldo poin kurang). Tercatat di ledger dengan admin pengimpor.
 * Kolom: id_pelanggan*, nama_pelanggan (info, diabaikan), poin* (+/-), catatan*, kode_ref.
 * - Idempoten per pelanggan lewat ref ledger (customer_points.ref unik per pelanggan): kode_ref diisi → ref "import:<kode_ref>";
 *   kosong → ref dari hash (id_pelanggan, poin, catatan). Baris yang ref-nya sudah tercatat dilewati, jadi file yang sama
 *   aman diimport ulang. kode_ref hasil Export (mis. "adjust:…") dikenali sebagai sudah tercatat.
 */
class LoyaltyAdjustmentImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, LayananImportRow;

    public const NOTE_PREFIX = 'Koreksi admin: ';

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public static function ref(string $customerCode, int $points, string $note, string $kodeRef): string
    {
        if ($kodeRef !== '') return Str::limit('import:' . $kodeRef, 100, '');
        return 'import:' . substr(sha1(mb_strtolower($customerCode) . '|' . $points . '|' . trim($note)), 0, 32);
    }

    public function collection(Collection $rows): void
    {
        if (!Loyalty::ready()) {
            $this->errors[] = 'Tabel Poin Loyalitas belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $seen = [];
        foreach ($rows as $i => $row) {
            $row  = $row instanceof Collection ? $row->toArray() : (array) $row;
            $line = 'Baris ' . ($i + 2);
            if ($this->blank($row)) continue;

            $code = $this->str($row, 'id_pelanggan', 'customer_id', 'kode_pelanggan');
            if ($code === '') { $this->fail("{$line}: kolom 'id_pelanggan' wajib diisi."); continue; }
            $points = $this->intOrNull($row, 'poin', 'points');
            if ($points === null || $points === false || $points === 0 || abs($points) > 1000000) {
                $this->fail("{$line}: poin wajib bilangan bulat bukan 0, -1.000.000 s/d 1.000.000."); continue;
            }
            $note = $this->str($row, 'catatan', 'note', 'keterangan');
            if ($note === '' || mb_strlen($note) > 200) { $this->fail("{$line}: catatan wajib diisi (maks 200 karakter)."); continue; }
            $kodeRef = $this->str($row, 'kode_ref', 'ref');
            if (mb_strlen($kodeRef) > 90) { $this->fail("{$line}: kode_ref maks 90 karakter."); continue; }

            $customer = Customer::where('customer_id', $code)->first();
            if (!$customer) { $this->fail("{$line}: pelanggan '{$code}' tidak ditemukan."); continue; }

            $ref = self::ref($code, $points, $note, $kodeRef);
            $dupKey = $customer->id . '|' . $ref;
            if (isset($seen[$dupKey])) { $this->fail("{$line}: baris sama (pelanggan, poin, catatan / kode_ref) muncul lebih dari sekali di file, dilewati."); continue; }
            $seen[$dupKey] = true;

            $refs = array_values(array_unique(array_filter([$ref, $kodeRef])));
            if (DB::table('customer_points')->where('customer_id', $customer->id)->whereIn('ref', $refs)->exists()) {
                $this->fail("{$line}: penyesuaian untuk {$code} sudah pernah tercatat (ref {$ref}), dilewati.");
                continue;
            }

            $fullNote = self::NOTE_PREFIX . $note;
            try {
                if ($points > 0) {
                    $id = Loyalty::award($customer, $points, 'adjustment', $fullNote, $ref, null, auth()->id(), false); // impor massal: tanpa notifikasi per baris (hindari blast WA)
                    if (!$id) { $this->fail("{$line}: penyesuaian untuk {$code} sudah pernah tercatat, dilewati."); continue; }
                } else {
                    Loyalty::spend($customer, -$points, 'adjustment', $fullNote, $ref, auth()->id());
                }
            } catch (LoyaltyException $e) {
                $this->fail("{$line}: {$code} — " . $e->getMessage() . ' (saldo poin ' . Loyalty::fmt(Loyalty::balance($customer)) . ').');
                continue;
            } catch (QueryException $e) {
                if ((string) $e->getCode() === '23000') { $this->fail("{$line}: penyesuaian untuk {$code} sudah pernah tercatat, dilewati."); continue; }
                throw $e;
            }
            $this->imported++;
        }

        if ($this->imported > 0) {
            Log::info('[Loyalty] user=' . auth()->id() . " import koreksi poin: {$this->imported} baris");
        }
    }
}

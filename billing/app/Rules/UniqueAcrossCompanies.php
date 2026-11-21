<?php

namespace App\Rules;

use App\Services\CompanyContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Validasi unik di KEDUA database perusahaan (mysql + mysql_b).
 *
 * Pemakaian:
 *   'customer_id' => ['nullable', new UniqueAcrossCompanies('customers', 'customer_id')],
 *   'name'        => ['required', new UniqueAcrossCompanies('customers', 'name', exceptId: $customer->id)],
 *
 * Cocok untuk field yang harus unik lintas perusahaan: customer_id, customer.name,
 * invoice_number, ticket_number, pppoe_username, dll.
 */
class UniqueAcrossCompanies implements ValidationRule
{
    /**
     * @param array $scope Pasangan kolom → nilai untuk membatasi cek unique pada subset.
     *                    Contoh: ['reseller_id' => 5] → unik HANYA di scope reseller_id=5.
     *                    Berguna agar pppoe_username boleh sama antar reseller berbeda
     *                    (tapi tetap unik di scope reseller yang sama).
     * @param array $alsoMatch Pasangan kolom → nilai yang HARUS ikut sama agar dianggap
     *                    bentrok. Contoh: ['whatsapp' => '62812...'] → nama boleh SAMA
     *                    selama nomor HP berbeda; hanya blokir bila nama DAN whatsapp
     *                    (dalam scope yang sama) cocok. Nilai kosong/null → syarat ini
     *                    diabaikan (fallback ke unik berdasarkan kolom utama saja).
     */
    public function __construct(
        private string $table,
        private string $column = 'id',
        private ?int $exceptId = null,
        private bool $caseInsensitive = false,
        private array $scope = [],
        private array $alsoMatch = [],
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') return;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                $q = DB::connection($conn)->table($this->table);

                if ($this->caseInsensitive) {
                    $q->whereRaw('LOWER(' . $this->column . ') = ?', [strtolower((string) $value)]);
                } else {
                    $q->where($this->column, $value);
                }

                // Scope: cek unique HANYA di subset (mis. reseller_id = X).
                // NULL match NULL juga supaya admin global tidak bentrok dengan reseller.
                foreach ($this->scope as $col => $val) {
                    if ($val === null) {
                        $q->whereNull($col);
                    } else {
                        $q->where($col, $val);
                    }
                }

                // alsoMatch: baru dianggap bentrok bila kolom-kolom ini JUGA cocok
                // (mis. nama boleh sama selama whatsapp berbeda). Nilai kosong → abaikan.
                foreach ($this->alsoMatch as $col => $val) {
                    if ($val === null || $val === '') continue;
                    $q->where($col, $val);
                }

                if ($this->exceptId !== null) {
                    $q->where('id', '!=', $this->exceptId);
                }

                if ($q->exists()) {
                    $companyLabel = $conn === CompanyContext::CONNECTION_B ? 'Perusahaan B' : 'Perusahaan A';
                    if ($this->alsoMatch) {
                        $fail("Nama & nomor HP ini sudah dipakai pelanggan lain di {$companyLabel} (dalam reseller yang sama). Ubah nama atau nomor HP.");
                    } else {
                        $scopeNote = $this->scope ? ' di scope yang sama (mis. reseller yang sama)' : ' antar perusahaan';
                        $fail("{$attribute} sudah dipakai di {$companyLabel}. Wajib unik{$scopeNote}.");
                    }
                    return;
                }
            } catch (\Throwable) {
                // koneksi tidak tersedia → anggap aman, skip
            }
        }
    }
}

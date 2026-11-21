<?php

namespace App\AppModules\Portal;

use App\Http\Controllers\Concerns\DetectsCustomerDuplicates;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Basis modul portal sales (route `salesportal.*`, middleware portal:sales). Data milik sales sendiri
 * (created_by / sales_id = user). Cek duplikat NIK/HP (DetectsCustomerDuplicates) dijalankan sebelum
 * diteruskan ke web, karena web melapor duplikat lewat flash `dup_errors` yang tidak dikenali WebProxy
 * (akan terbaca "berhasil"). TODO engine: WebProxy perlakukan flash `dup_errors` sebagai 422.
 */
abstract class SalesBase extends PortalModule
{
    protected function portal(): string { return 'sales'; }

    /** Tolak 422 bila WA/NIK sudah terdaftar (lead / request / pelanggan) — sama dengan web. */
    protected static function assertNoDuplicate(?string $wa, ?string $nik, ?int $exceptLeadId = null, ?string $waKey = 'whatsapp'): void
    {
        if (!$wa) return;
        $checker = new class {
            use DetectsCustomerDuplicates;
            public function issues(string $wa, ?string $nik, ?int $except): array { return $this->duplicateIssues($wa, $nik, $except); }
            public function wa(string $wa): string { return $this->normalizeWa($wa); }
        };
        $issues = $checker->issues($wa, $nik ?: null, $exceptLeadId);
        if ($issues) {
            throw new HttpResponseException(response()->json(['message' => $issues[0], 'errors' => [$waKey => $issues]], 422));
        }
    }
}

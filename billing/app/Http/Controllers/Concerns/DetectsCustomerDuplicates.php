<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Customer;
use App\Models\InstallationRequest;
use App\Models\SalesLead;
use App\Services\CompanyContext;
use App\Services\CompanyMerge;

/**
 * Deteksi duplikat pelanggan berdasarkan Nomor HP / NIK di data lead, request
 * pemasangan (pin DB A = lintas Perusahaan A & B) dan pelanggan (kedua DB).
 * Dipakai bersama portal Sales & Lead Management admin.
 */
trait DetectsCustomerDuplicates
{
    protected function normalizeWa(string $wa): string
    {
        return preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $wa));
    }

    /**
     * Return array pesan rinci per-field (bisa berisi 2 bila NIK & HP dua-duanya
     * bentrok). Kosong = aman.
     */
    protected function duplicateIssues(string $whatsapp, ?string $nik, ?int $exceptLeadId = null, ?int $exceptRequestId = null): array
    {
        $issues = [];
        $wa  = $this->normalizeWa($whatsapp);
        $nik = $nik ? trim($nik) : null;

        if ($nik && $hit = $this->dupHit('nik', 'id_card', $nik, $exceptLeadId, $exceptRequestId)) {
            $issues[] = $this->dupMsg('NIK', $nik, $hit);
        }
        if ($hit = $this->dupHit('whatsapp', 'whatsapp', $wa, $exceptLeadId, $exceptRequestId)) {
            $issues[] = $this->dupMsg('Nomor HP', $wa, $hit);
        }
        return $issues;
    }

    /** Cari 1 kecocokan satu field di lead → request → pelanggan. Return [source, sales, name] atau null. */
    protected function dupHit(string $col, string $custCol, string $value, ?int $exceptLeadId, ?int $exceptRequestId): ?array
    {
        $lead = SalesLead::when($exceptLeadId, fn($q) => $q->where('id', '!=', $exceptLeadId))
            ->where($col, $value)->with('creator')->first();
        if ($lead) return ['source' => 'lead', 'sales' => $lead->creator?->name, 'name' => $lead->name];

        $req = InstallationRequest::when($exceptRequestId, fn($q) => $q->where('id', '!=', $exceptRequestId))
            ->where($col, $value)->with('creator')->first();
        if ($req) return ['source' => 'request', 'sales' => $req->creator?->name, 'name' => $req->name];

        $ctx  = app(CompanyContext::class);
        $name = $ctx->isSharedStaff()
            ? CompanyMerge::collect(fn($conn) => Customer::on($conn)->where($custCol, $value)->limit(1)->pluck('name'))->first()
            : Customer::where($custCol, $value)->value('name');
        if ($name) return ['source' => 'customer', 'sales' => null, 'name' => $name];

        return null;
    }

    protected function dupMsg(string $field, string $value, array $hit): string
    {
        $name  = $hit['name'] ?? '-';
        $sales = $hit['sales'] ?? 'lain';
        return match ($hit['source']) {
            'lead'     => "{$field} {$value} sudah terdaftar sebagai lead oleh sales {$sales} atas nama \"{$name}\".",
            'request'  => "{$field} {$value} sudah masuk request pemasangan oleh sales {$sales} atas nama \"{$name}\".",
            'customer' => "{$field} {$value} sudah terdaftar sebagai pelanggan atas nama \"{$name}\".",
            default    => "{$field} {$value} sudah terdaftar.",
        };
    }
}

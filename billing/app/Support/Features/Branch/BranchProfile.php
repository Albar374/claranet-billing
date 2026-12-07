<?php

namespace App\Support\Features\Branch;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;

/**
 * MULTI CABANG — identitas cabang di tagihan & portal.
 *
 * Bila setting `branch_invoice_profile` = 1 (default 0) DAN fitur cabang aktif
 * (BranchAccess::enabled()), tagihan pelanggan yang punya cabang aktif dengan data profil
 * (alamat/telepon/WA/email/rekening/catatan/logo) menampilkan identitas cabang tsb sebagai
 * TAMBAHAN dari identitas perusahaan: cetak/PDF/invoice publik, daftar tagihan portal, dan
 * placeholder WA {cabang}, {cabang_alamat}, {cabang_wa}, {cabang_rekening}.
 *
 * Saklar mati / pelanggan tanpa cabang → forCustomer() null, partial view tidak
 * menghasilkan output apa pun (byte-identik), waVars() mengisi string kosong.
 * Tidak pernah melempar exception (tagihan & WA tidak boleh gagal karena fitur ini).
 */
class BranchProfile
{
    public const SETTING = 'branch_invoice_profile';

    public static function enabled(): bool
    {
        try {
            if ((string) setting(self::SETTING, '0') !== '1') return false;
            return BranchAccess::enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Profil cabang pelanggan, atau null (fitur mati, tanpa cabang, cabang nonaktif,
     * atau cabang tanpa data profil).
     *
     * @return array{id:int, code:string, name:string, address:string, phone:string, whatsapp:string,
     *               email:string, bank_accounts:array<int, array{bank:string, number:string, holder:string}>,
     *               invoice_note:string, logo_path:?string}|null
     */
    public static function forCustomer(?Customer $c): ?array
    {
        if (!$c || !self::enabled()) return null;

        try {
            $branchId = (int) ($c->branch_id ?? 0);
            if ($branchId <= 0) return null;

            // Cabang per perusahaan → baca di koneksi yang sama dengan pelanggan.
            $b = Branch::on($c->getConnectionName())->find($branchId);
            if (!$b || !$b->is_active) return null;

            $profile = [
                'id'            => (int) $b->id,
                'code'          => (string) ($b->code ?? ''),
                'name'          => trim((string) ($b->name ?? '')),
                'address'       => trim((string) ($b->address ?? '')),
                'phone'         => trim((string) ($b->phone ?? '')),
                'whatsapp'      => trim((string) ($b->whatsapp ?? '')),
                'email'         => trim((string) ($b->email ?? '')),
                'bank_accounts' => self::bankAccounts($b->bank_accounts),
                'invoice_note'  => trim((string) ($b->invoice_note ?? '')),
                'logo_path'     => ($b->logo_path ?? '') !== '' ? (string) $b->logo_path : null,
            ];

            $hasData = $profile['address'] !== '' || $profile['phone'] !== '' || $profile['whatsapp'] !== ''
                || $profile['email'] !== '' || $profile['bank_accounts'] !== [] || $profile['invoice_note'] !== ''
                || $profile['logo_path'] !== null;

            return ($hasData && $profile['name'] !== '') ? $profile : null;
        } catch (\Throwable $e) {
            \Log::warning('[BranchProfile] gagal membaca profil cabang', ['customer_id' => $c->id ?? null, 'error' => $e->getMessage()]);
            return null;
        }
    }

    public static function forInvoice(?Invoice $invoice): ?array
    {
        if (!$invoice || !self::enabled()) return null;
        try {
            return self::forCustomer($invoice->customer);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Placeholder WA tambahan. Kunci SELALU ada (string kosong bila fitur mati / tanpa cabang)
     * supaya template yang memakai {cabang...} tidak menampilkan placeholder mentah.
     */
    public static function waVars(?Customer $c): array
    {
        $p = self::forCustomer($c);

        return [
            'cabang'          => $p['name'] ?? '',
            'cabang_alamat'   => $p['address'] ?? '',
            'cabang_wa'       => $p ? self::waNumber($p['whatsapp'] !== '' ? $p['whatsapp'] : $p['phone']) : '',
            'cabang_rekening' => $p ? self::bankText($p['bank_accounts']) : '',
        ];
    }

    /** Rekening dalam bentuk teks, satu per baris: "BCA 1234567 a.n. Nama". */
    public static function bankText(array $accounts, string $sep = "\n"): string
    {
        return implode($sep, array_map(function (array $a) {
            $line = trim($a['bank'] . ' ' . $a['number']);
            return $a['holder'] !== '' ? $line . ' a.n. ' . $a['holder'] : $line;
        }, $accounts));
    }

    /** Nomor WA → format 62xxx (sama dengan wa_cs di WhatsappService). */
    public static function waNumber(?string $raw): string
    {
        $n = preg_replace('/\D/', '', (string) $raw);
        if ($n !== '' && str_starts_with($n, '0')) $n = '62' . substr($n, 1);
        return $n;
    }

    /**
     * URL/path logo cabang. $forPdf → path file lokal (dompdf), selain itu URL publik.
     */
    public static function logoSrc(array $profile, bool $forPdf = false): ?string
    {
        $path = $profile['logo_path'] ?? null;
        if (!$path) return null;
        try {
            if ($forPdf) {
                $f = public_path('storage/' . ltrim($path, '/'));
                return file_exists($f) ? $f : null;
            }
            return storage_url($path);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Normalisasi kolom JSON bank_accounts → [{bank, number, holder}] tanpa baris kosong. */
    private static function bankAccounts($raw): array
    {
        if (is_string($raw)) $raw = json_decode($raw, true);
        if (!is_array($raw)) return [];

        $out = [];
        foreach ($raw as $row) {
            if (!is_array($row)) continue;
            $acc = [
                'bank'   => trim((string) ($row['bank'] ?? '')),
                'number' => trim((string) ($row['number'] ?? '')),
                'holder' => trim((string) ($row['holder'] ?? '')),
            ];
            if ($acc['bank'] === '' && $acc['number'] === '') continue;
            $out[] = $acc;
        }
        return $out;
    }
}

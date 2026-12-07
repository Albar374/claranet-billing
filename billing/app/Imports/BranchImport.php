<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Branch;
use App\Models\User;
use App\Support\Features\Branch\BranchAdmin;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import master Cabang (perusahaan aktif) — dicocokkan dengan KODE: sudah ada → DIPERBARUI
 * (kolom kosong tidak menimpa), belum ada → dibuat. Tidak pernah menghapus cabang. Logo diunggah dari halaman Cabang.
 * Kolom: kode*, nama* (wajib untuk cabang baru), aktif, alamat, telepon, whatsapp, email, kepala_cabang (nama/email user),
 *        rekening ("Bank|Nomor|Atas Nama; ..."), catatan_tagihan.
 * Butuh izin kelola Cabang (branches.index.edit & tidak dibatasi cabang) — halaman Import Data hanya dijaga settings.import.
 */
class BranchImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const HEADINGS = ['kode', 'nama', 'aktif', 'alamat', 'telepon', 'whatsapp', 'email', 'kepala_cabang', 'rekening', 'catatan_tagihan'];

    public const MAX_ROWS = 1000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!BranchAdmin::ready()) {
            $this->errors[] = 'Tabel Cabang belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->denied($rows->count())) return;

        $users = [];
        foreach (User::query()->get(['id', 'name', 'email']) as $u) {
            $users[mb_strtolower(trim((string) $u->name))][] = (int) $u->id;
            if ($u->email) $users[mb_strtolower(trim((string) $u->email))][] = (int) $u->id;
        }
        $seen = [];
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $code = mb_strtoupper($this->str($row, 'kode', 'kode_cabang', 'code'));
            if ($code === '' || !preg_match('/^[A-Z0-9._-]{1,30}$/', $code)) {
                $this->fail("{$line}: kode wajib diisi (maks 30 karakter: huruf, angka, titik, strip, garis bawah).");
                continue;
            }
            if (isset($seen[$code])) {
                $this->fail("{$line}: kode {$code} muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $seen[$code] = true;

            $branch = Branch::query()->where('code', $code)->first();
            $name = $this->str($row, 'nama', 'nama_cabang', 'name');
            if (!$branch && $name === '') {
                $this->fail("{$line}: nama wajib diisi untuk cabang baru {$code}.");
                continue;
            }

            $email = $this->str($row, 'email');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->fail("{$line}: email \"{$email}\" tidak valid.");
                continue;
            }

            $headId = null;
            $head = $this->str($row, 'kepala_cabang', 'kepala');
            if ($head !== '') {
                $ids = array_values(array_unique($users[mb_strtolower($head)] ?? []));
                if (count($ids) !== 1) {
                    $this->fail("{$line}: kepala cabang \"{$head}\" " . ($ids ? 'tidak unik' : 'tidak ditemukan') . ' (isi nama atau email user).');
                    continue;
                }
                $headId = $ids[0];
            }

            $current = $branch ? [
                'code' => $branch->code, 'name' => $branch->name, 'is_active' => $branch->is_active,
                'address' => $branch->address, 'phone' => $branch->phone, 'whatsapp' => $branch->whatsapp,
                'email' => $branch->email, 'head_user_id' => $branch->head_user_id,
                'bank_accounts' => $branch->bank_accounts ?: [], 'invoice_note' => $branch->invoice_note,
            ] : ['code' => $code, 'is_active' => true];

            $data = $current;
            $data['code'] = $code;
            if ($name !== '') $data['name'] = mb_substr($name, 0, 120);
            $aktif = $this->str($row, 'aktif', 'status');
            if ($aktif !== '') $data['is_active'] = $this->bool($aktif, true);
            foreach (['address' => ['alamat', 255], 'phone' => ['telepon', 30], 'whatsapp' => ['whatsapp', 30], 'invoice_note' => ['catatan_tagihan', 1000]] as $field => [$col, $max]) {
                $v = $this->str($row, $col);
                if ($v !== '') $data[$field] = mb_substr($v, 0, $max);
            }
            if ($email !== '') $data['email'] = mb_substr($email, 0, 120);
            if ($headId) $data['head_user_id'] = $headId;
            $rek = $this->str($row, 'rekening', 'rekening_bank');
            if ($rek !== '') $data['bank_accounts'] = self::parseBankAccounts($rek);

            try {
                BranchAdmin::save($data, $branch);
                $branch ? $this->updated++ : $this->imported++;
            } catch (\Throwable $e) {
                $this->fail("{$line}: gagal menyimpan cabang {$code} — " . $e->getMessage());
            }
        }
    }

    /** "BCA|123|PT A; Mandiri|456|PT A" → [{bank, number, holder}, ...] */
    public static function parseBankAccounts(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[;\n]+/', $raw) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $f = array_map('trim', explode('|', $part));
            $out[] = ['bank' => $f[0] ?? '', 'number' => $f[1] ?? '', 'holder' => $f[2] ?? ''];
        }
        return BranchAdmin::cleanBankAccounts($out);
    }

    public static function formatBankAccounts(?array $rows): string
    {
        return implode('; ', array_map(
            fn ($r) => implode('|', [$r['bank'] ?? '', $r['number'] ?? '', $r['holder'] ?? '']),
            array_filter((array) $rows, 'is_array')
        ));
    }

    /** Izin kelola Cabang (CLI/tes tanpa user → diizinkan). */
    private function denied(int $rows): bool
    {
        if (!auth()->user() || BranchAdmin::canManage()) return false;
        $this->errors[] = 'Anda tidak memiliki akses ubah (' . BranchAdmin::PERMISSION_EDIT . ') untuk data cabang — import dibatalkan.';
        $this->skipped += $rows;
        return true;
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}

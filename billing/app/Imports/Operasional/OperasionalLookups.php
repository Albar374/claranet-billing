<?php

namespace App\Imports\Operasional;

use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Pencarian referensi untuk importer Operasional Lapangan (dipakai bersama ImportHelpers):
 * teknisi (nama / email), nama role tim, opsi [id => nama] (zona, ODP, dsb.) → id, daftar kode tiang.
 * Semua pencocokan tidak membedakan huruf besar/kecil.
 */
trait OperasionalLookups
{
    private ?array $userLookup = null;
    private ?array $roleLookup = null;

    /**
     * true bila user login TIDAK boleh menulis modul (permission "{menu}.edit" modul tsb) — halaman Import Data hanya
     * dijaga izin settings.import, jadi importer menegakkan izin edit modulnya sendiri (sama dengan canManage halaman).
     * Tanpa user login (CLI / tes) → diizinkan.
     */
    protected function deniedFor(string $editPermission, int $rows): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        try {
            $ctx = app(\App\Services\DeveloperRoleContextService::class);
            if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator') || $ctx->canAccessPermission($u, $editPermission)) {
                return false;
            }
        } catch (\Throwable) {
            // gagal cek izin → tolak (aman)
        }
        $this->errors[] = "Anda tidak memiliki akses ubah ({$editPermission}) untuk data ini — import dibatalkan.";
        $this->skipped += $rows;
        return true;
    }

    /** id user dari nama / email teknisi (role teknisi aktif) atau email user mana pun. null = tidak ditemukan. */
    protected function findUserId(string $value): ?int
    {
        $key = mb_strtolower(trim($value));
        if ($key === '') return null;
        if ($this->userLookup === null) {
            $this->userLookup = [];
            try {
                foreach (User::withRoleScoped(User::TEKNISI_ROLE, ['id', 'name', 'email']) as $u) {
                    $this->userLookup[mb_strtolower(trim((string) $u->name))] ??= (int) $u->id;
                    if ($u->email) $this->userLookup[mb_strtolower(trim((string) $u->email))] ??= (int) $u->id;
                }
            } catch (\Throwable) {
                // tabel role tak tersedia → hanya cocok lewat email di bawah
            }
        }
        if (isset($this->userLookup[$key])) return $this->userLookup[$key];
        if (str_contains($key, '@')) {
            try {
                $id = User::query()->whereRaw('LOWER(email) = ?', [$key])->value('id');
                if ($id) return $this->userLookup[$key] = (int) $id;
            } catch (\Throwable) {
            }
        }
        return null;
    }

    /** Nama role (ejaan asli) dari teks; null = tidak ditemukan. Bila daftar role tak bisa dibaca → teks apa adanya. */
    protected function findRoleName(string $value): ?string
    {
        $v = trim($value);
        if ($v === '') return null;
        if ($this->roleLookup === null) {
            try {
                $this->roleLookup = [];
                foreach (Role::on('mysql')->where('guard_name', 'web')->pluck('name') as $name) {
                    $this->roleLookup[mb_strtolower((string) $name)] = (string) $name;
                }
            } catch (\Throwable) {
                $this->roleLookup = [];
            }
        }
        if (!$this->roleLookup) return mb_substr($v, 0, 100);
        return $this->roleLookup[mb_strtolower($v)] ?? null;
    }

    /** Cari id di opsi [id => nama] berdasarkan nama (atau angka id yang ada di opsi). */
    protected function idFromOptions(array $options, string $value): ?int
    {
        $v = trim($value);
        if ($v === '') return null;
        if (ctype_digit($v) && isset($options[(int) $v])) return (int) $v;
        $needle = mb_strtolower($v);
        foreach ($options as $id => $name) {
            if (mb_strtolower(trim((string) $name)) === $needle) return (int) $id;
        }
        return null;
    }

    /** Kunci dari teks: cocokkan dengan key atau label (case-insensitive) di peta [key => label] + alias tambahan. */
    protected function keyFromMap(array $map, string $value, array $aliases = []): ?string
    {
        $v = mb_strtolower(trim($value));
        if ($v === '') return null;
        if (isset($aliases[$v])) return $aliases[$v];
        foreach ($map as $k => $label) {
            if ($v === mb_strtolower((string) $k) || $v === mb_strtolower((string) $label)) return (string) $k;
        }
        return null;
    }

    /** Daftar teks dipisah koma / titik koma / baris baru / | → array unik tanpa kosong. */
    protected function splitList(string $value): array
    {
        $out = [];
        foreach (preg_split('/[,;|\r\n]+/', $value) ?: [] as $part) {
            $part = trim($part);
            if ($part !== '') $out[mb_strtoupper($part)] = $part;
        }
        return array_values($out);
    }
}

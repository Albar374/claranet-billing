<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HotspotVoucherProfile;
use App\Models\MikrotikDevice;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Profil Voucher Hotspot (Fitur Voucher).
 * Kolom: nama* , router, hotspot_profile, hotspot_server, durasi, masa_berlaku_jam, kuota_mb, harga,
 *        harga_mitra, panjang_kode, format_kode, prefix, mode_user, login_url, warna, jual_mitra, aktif, catatan.
 * - Dicocokkan dengan NAMA profil (case-insensitive): sudah ada → DIPERBARUI, belum ada → dibuat.
 * - Router dicocokkan dengan nama router MikroTik ISP (case-insensitive); kosong = tanpa router.
 * - HANYA menyimpan ke database — tidak menghubungi router. Sinkron user-profile ke MikroTik
 *   dilakukan dari halaman Voucher Hotspot.
 * - Tidak pernah menghapus data.
 */
class HotspotVoucherProfileImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $existing = HotspotVoucherProfile::all()
            ->keyBy(fn ($p) => mb_strtolower(trim((string) $p->name)));
        $devices = MikrotikDevice::whereNull('reseller_id')->get(['id', 'name'])
            ->mapWithKeys(fn ($d) => [mb_strtolower(trim((string) $d->name)) => $d->id]);
        $formats = array_keys(HotspotVoucherProfile::CODE_FORMATS);
        $modes   = array_keys(HotspotVoucherProfile::USER_MODES);
        $seen    = [];

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);

            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue; // baris kosong
            }

            $name = $this->str($row, 'nama', 'name', 'nama_profil');
            if ($name === '') {
                $this->fail("{$line}: kolom 'nama' wajib diisi.");
                continue;
            }
            if (mb_strlen($name) > 100) {
                $this->fail("{$line}: nama maksimal 100 karakter.");
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                $this->fail("{$line}: profil '{$name}' muncul lebih dari sekali di file, dilewati.");
                continue;
            }

            // Router (opsional)
            $deviceId   = null;
            $deviceName = $this->str($row, 'router', 'mikrotik', 'router_mikrotik');
            if ($deviceName !== '') {
                $deviceId = $devices[mb_strtolower($deviceName)] ?? null;
                if (!$deviceId) {
                    $this->fail("{$line}: router '{$deviceName}' tidak ditemukan (lihat sheet Router).");
                    continue;
                }
            }

            $hotspotProfile = $this->str($row, 'hotspot_profile', 'user_profile', 'profil_hotspot') ?: 'default';
            $hotspotServer  = $this->str($row, 'hotspot_server', 'server_hotspot');
            if (mb_strlen($hotspotProfile) > 100 || mb_strlen($hotspotServer) > 100) {
                $this->fail("{$line}: hotspot_profile / hotspot_server maksimal 100 karakter.");
                continue;
            }

            $uptime = strtolower(str_replace(' ', '', $this->str($row, 'durasi', 'limit_uptime')));
            if ($uptime !== '' && !preg_match('/^(\d+[wdhms])+$|^\d{1,2}:\d{2}:\d{2}$/i', $uptime)) {
                $this->fail("{$line}: format durasi RouterOS tidak valid ('{$uptime}'), contoh: 3h, 1d, 1w2d, 30m.");
                continue;
            }

            $validity = $this->intOrNull($row, 'masa_berlaku_jam', 'validity_hours');
            if ($validity === false || ($validity !== null && ($validity < 1 || $validity > 87600))) {
                $this->fail("{$line}: masa_berlaku_jam harus angka 1–87600.");
                continue;
            }
            $quota = $this->intOrNull($row, 'kuota_mb', 'quota_mb');
            if ($quota === false || ($quota !== null && ($quota < 1 || $quota > 10485760))) {
                $this->fail("{$line}: kuota_mb harus angka 1–10485760.");
                continue;
            }

            $priceRaw = $this->str($row, 'harga', 'price');
            $price    = $priceRaw === '' ? 0.0 : $this->num($this->cell($row, 'harga', 'price'));
            if ($price === null || $price < 0) {
                $this->fail("{$line}: harga tidak valid.");
                continue;
            }
            $mitraRaw   = $this->str($row, 'harga_mitra', 'mitra_price');
            $mitraPrice = $mitraRaw === '' ? $price : $this->num($this->cell($row, 'harga_mitra', 'mitra_price'));
            if ($mitraPrice === null || $mitraPrice < 0) {
                $this->fail("{$line}: harga_mitra tidak valid.");
                continue;
            }

            $codeLength = $this->intOrNull($row, 'panjang_kode', 'code_length');
            $codeLength = $codeLength === null ? 6 : $codeLength;
            if ($codeLength === false || $codeLength < 4 || $codeLength > 16) {
                $this->fail("{$line}: panjang_kode harus angka 4–16.");
                continue;
            }

            $codeFormat = strtolower($this->str($row, 'format_kode', 'code_format')) ?: 'num';
            if (!in_array($codeFormat, $formats, true)) {
                $this->fail("{$line}: format_kode '{$codeFormat}' tidak dikenal (pilihan: " . implode(', ', $formats) . ').');
                continue;
            }

            $prefix = $this->str($row, 'prefix', 'awalan');
            if ($prefix !== '' && (mb_strlen($prefix) > 10 || !preg_match('/^[A-Za-z0-9_-]*$/', $prefix))) {
                $this->fail("{$line}: prefix maksimal 10 karakter (huruf/angka/_/-).");
                continue;
            }

            $userMode = strtolower($this->str($row, 'mode_user', 'user_mode')) ?: 'voucher';
            if (!in_array($userMode, $modes, true)) {
                $this->fail("{$line}: mode_user '{$userMode}' tidak dikenal (pilihan: " . implode(', ', $modes) . ').');
                continue;
            }

            $loginUrl = $this->str($row, 'login_url', 'url_login');
            if (mb_strlen($loginUrl) > 191) {
                $this->fail("{$line}: login_url maksimal 191 karakter.");
                continue;
            }

            $color = $this->str($row, 'warna', 'color');
            if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
                $this->fail("{$line}: warna harus kode hex, contoh #2563eb.");
                continue;
            }

            $notes = $this->str($row, 'catatan', 'notes', 'keterangan');

            $data = [
                'name'               => $name,
                'mikrotik_device_id' => $deviceId,
                'hotspot_profile'    => $hotspotProfile,
                'hotspot_server'     => $hotspotServer ?: null,
                'limit_uptime'       => $uptime ?: null,
                'validity_hours'     => $validity,
                'quota_mb'           => $quota,
                'price'              => $price,
                'mitra_price'        => $mitraPrice,
                'code_length'        => $codeLength,
                'code_format'        => $codeFormat,
                'prefix'             => $prefix ?: null,
                'user_mode'          => $userMode,
                'login_url'          => $loginUrl ?: null,
                'color'              => $color ?: null,
                'mitra_enabled'      => $this->bool($row['jual_mitra'] ?? $row['mitra_enabled'] ?? null, true),
                'is_active'          => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
                'notes'              => $notes !== '' ? mb_substr($notes, 0, 1000) : null,
            ];

            if ($profile = $existing[$key] ?? null) {
                $profile->update($data);
            } else {
                $existing[$key] = HotspotVoucherProfile::create($data + ['created_by' => auth()->id()]);
            }
            $seen[$key] = true;
            $this->imported++;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }

    /** Nilai mentah kolom pertama yang terisi (angka Excel tetap angka, agar 1.5 tidak terbaca ribuan). */
    private function cell(array $row, string ...$keys): mixed
    {
        foreach ($keys as $k) {
            $v = $row[$k] ?? null;
            if ($v !== null && trim((string) $v) !== '') {
                return is_string($v) ? trim($v) : $v;
            }
        }
        return null;
    }

    /** Bilangan bulat opsional: null bila kosong, false bila tidak valid. */
    private function intOrNull(array $row, string ...$keys): int|false|null
    {
        $raw = $this->cell($row, ...$keys);
        if ($raw === null) {
            return null;
        }
        $n = $this->num($raw);
        if ($n === null || floor($n) != $n) {
            return false;
        }
        return (int) $n;
    }
}

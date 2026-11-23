<?php

namespace App\Imports;

use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Models\OltDevice;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;

class CustomerImport implements ToCollection, WithHeadingRow, WithBatchInserts, WithChunkReading
{
    public array  $errors           = [];
    public array  $updatedList       = [];   // baris pelanggan yang di-UPDATE (ID sudah ada)
    public int    $imported          = 0;
    public int    $updated           = 0;
    public int    $skipped           = 0;
    public ?int   $forcedResellerId  = null;

    // Cache lookup agar tidak N+1 query
    private ?Collection $zones          = null;
    private ?Collection $packages       = null;
    private ?Collection $regionals      = null;
    private ?Collection $resellers      = null;
    private ?Collection $mikrotikDevices = null;
    private ?Collection $oltDevices     = null;
    private ?Collection $salesUsers     = null;

    public function collection(Collection $rows): void
    {
        // Lazy-load lookup tables sekali saja.
        // Zona & Regional di-key LOWERCASE agar pencocokan case-insensitive
        // ("Jakarta" == "jakarta") — cegah zona/regional duplikat beda kapitalisasi.
        $this->zones           ??= Zone::get(['id', 'name'])
            ->mapWithKeys(fn ($z) => [mb_strtolower(trim($z->name)) => $z->id]);
        // Paket di-cache LENGKAP (id, name, regional_id, reseller_id) & dikelompokkan per
        // nama (lowercase). Nama paket bisa SAMA di regional berbeda → resolusi harus
        // mempertimbangkan regional (lihat resolvePackageId) agar tak salah ambil regional lain.
        $this->packages        ??= Package::get(['id', 'name', 'regional_id', 'reseller_id', 'is_official'])
            ->groupBy(fn ($p) => strtolower(trim($p->name)));
        $this->regionals       ??= \App\Models\Regional::get(['id', 'name'])
            ->mapWithKeys(fn ($r) => [mb_strtolower(trim($r->name)) => $r->id]);
        $this->resellers       ??= Reseller::pluck('id', 'name');
        $this->mikrotikDevices ??= MikrotikDevice::pluck('id', 'name');
        $this->oltDevices      ??= OltDevice::pluck('id', 'name');
        // Sales: user dengan role mengandung 'sales' / 'marketing' — case-insensitive.
        // Cache pakai LOWER(name) supaya lookup di importer juga case-insensitive.
        $this->salesUsers      ??= User::whereHas('roles', function ($q) {
                $q->where('name', 'like', '%sales%')->orWhere('name', 'like', '%marketing%');
            })
            ->pluck('id', 'name')
            ->mapWithKeys(fn($id, $name) => [strtolower(trim((string) $name)) => $id]);

        foreach ($rows as $index => $row) {
            $rowNum = $index + 2; // baris 1 = header
            $row    = $row->toArray();

            // Normalisasi key: lowercase + trim
            $row = array_combine(
                array_map(fn($k) => strtolower(trim((string) $k)), array_keys($row)),
                array_map(fn($v) => is_string($v) ? trim($v) : $v, array_values($row))
            );

            // Skip baris kosong
            if (empty($row['nama']) && empty($row['name'])) {
                continue;
            }

            $name       = $row['nama']         ?? $row['name']     ?? '';
            $customerId = trim((string)($row['id_pelanggan'] ?? $row['customer_id'] ?? ''));
            $email      = $row['email']        ?? '';
            // Normalisasi nomor: '08123' / '8123' / '+62812' / dst → '62812xxx' (format WA siap kirim)
            $whatsapp   = Customer::normalizePhoneNumber($row['whatsapp']     ?? $row['no_wa']    ?? '');
            $phone      = Customer::normalizePhoneNumber($row['telepon']      ?? $row['phone']    ?? '');
            $address    = $row['alamat']       ?? $row['address']  ?? '';
            $idCard     = trim((string)($row['nik'] ?? $row['id_card'] ?? $row['ktp'] ?? ''));
            $zoneName = $row['zona']     ?? $row['zone']     ?? '';
            $pkgName  = $row['paket']    ?? $row['package']  ?? $row['paket_internet'] ?? '';
            $regionalName   = trim((string) ($row['regional'] ?? ''));
            $resellerName   = $row['reseller'] ?? '';
            $salesName      = $row['sales'] ?? '';
            $mikrotikName   = $row['mikrotik'] ?? $row['perangkat_mikrotik'] ?? '';
            $oltDeviceName  = $row['olt_device'] ?? $row['perangkat_olt'] ?? '';
            $status   = $row['status']   ?? 'active';
            // tipe_koneksi: terima 'pppoe' / 'static' (lowercase). Default 'pppoe' (back-compat).
            $connectionType = strtolower(trim((string)(
                $row['tipe_koneksi'] ?? $row['connection_type'] ?? $row['koneksi'] ?? 'pppoe'
            )));
            if (!in_array($connectionType, ['pppoe', 'static'], true)) $connectionType = 'pppoe';

            $pppoeUser  = $row['pppoe_username'] ?? $row['username_pppoe'] ?? '';
            $pppoePwd   = $row['pppoe_password'] ?? $row['password_pppoe'] ?? '';
            $ipAddress  = $row['ip_address'] ?? $row['ip'] ?? '';
            $macAddress = $row['mac_address'] ?? $row['mac'] ?? '';
            $billingDate = $row['tanggal_tagihan']   ?? $row['billing_date'] ?? null;
            $joinDate    = $row['tanggal_bergabung'] ?? $row['join_date']    ?? null;
            $notes       = $row['catatan'] ?? $row['notes'] ?? '';
            // OLT / GPON
            $oltPort  = $row['olt_port']   ?? '';
            $oltOntId = $row['olt_ont_id'] ?? '';
            $oltSn    = $row['olt_sn']     ?? '';
            // Modem & VLAN & Lokasi GPS
            $modemSn   = $row['modem_sn']  ?? '';
            $vlanRaw   = $row['vlan']      ?? '';
            $vlan      = ($vlanRaw !== '' && is_numeric($vlanRaw) && (int) $vlanRaw >= 1 && (int) $vlanRaw <= 4094)
                ? (int) $vlanRaw : null;
            $latitude  = $row['latitude']  ?? '';
            $longitude = $row['longitude'] ?? '';

            // Validasi baris
            $validator = Validator::make(compact('name', 'address'), [
                'name'    => 'required|string|max:255',
                'address' => 'required|string',
            ], [
                'name.required'    => 'Nama wajib diisi',
                'address.required' => 'Alamat wajib diisi',
            ]);

            if ($validator->fails()) {
                $this->errors[] = "Baris {$rowNum} ({$name}): " . implode(', ', $validator->errors()->all());
                $this->skipped++;
                continue;
            }

            // Resolve reseller dulu (dipakai untuk scope regional/zona/paket).
            $resellerId    = $this->forcedResellerId
                ?? ($resellerName ? ($this->resellers[$resellerName] ?? null) : null);

            // Regional: kalau nama diisi tapi belum ada di DB → OTOMATIS DIBUAT.
            // Hanya untuk pelanggan ISP (pelanggan reseller tidak memakai regional).
            // Regional selalu admin (reseller_id NULL) & otomatis tersinkron ke DB B.
            $regionalId = null;
            if ($regionalName !== '' && !$resellerId) {
                $rkey = mb_strtolower(trim($regionalName));
                $regionalId = $this->regionals[$rkey] ?? null;
                if (!$regionalId) {
                    $regionalId = \App\Models\Regional::create([
                        'name' => $regionalName, 'is_active' => true,
                    ])->id;
                    $this->regionals[$rkey] = $regionalId; // segarkan cache
                }
            }

            // Zona: kalau nama diisi tapi belum ada di DB → OTOMATIS DIBUAT. Ikut
            // scope reseller bila import reseller (forcedResellerId); kalau admin →
            // zona admin (reseller_id NULL) yang otomatis tersinkron ke DB B.
            $zoneId = null;
            if ($zoneName !== '') {
                $zkey   = mb_strtolower(trim($zoneName));
                $zoneId = $this->zones[$zkey] ?? null;
                if (!$zoneId) {
                    $zoneId = \App\Models\Zone::create([
                        'name'        => $zoneName,
                        'reseller_id' => $this->forcedResellerId,
                        'regional_id' => $regionalId,
                        'is_active'   => true,
                    ])->id;
                    $this->zones[$zkey] = $zoneId; // segarkan cache
                }
            }

            // Paket: cocokkan by NAMA + REGIONAL (+ reseller) agar tak salah ambil paket
            // bernama sama dari regional lain. Return -1 = nama cocok tapi ambigu antar-regional.
            $packageId = $pkgName ? $this->resolvePackageId($pkgName, $regionalId, $resellerId) : null;
            if ($pkgName && $packageId === -1) {
                $this->errors[] = "Baris {$rowNum} ({$name}): Paket '{$pkgName}' ada di beberapa regional — isi kolom Regional yang sesuai agar tidak salah paket.";
                $this->skipped++;
                continue;
            }
            $mikrotikId    = $mikrotikName   ? ($this->mikrotikDevices[$mikrotikName]    ?? null) : null;
            $oltDeviceId   = $oltDeviceName  ? ($this->oltDevices[$oltDeviceName]        ?? null) : null;
            $salesId       = $salesName !== ''
                ? ($this->salesUsers[strtolower(trim($salesName))] ?? null)
                : null;

            if ($pkgName && !$packageId) {
                $this->errors[] = "Baris {$rowNum} ({$name}): Paket '{$pkgName}' tidak ditemukan.";
                $this->skipped++;
                continue;
            }
            if (!$this->forcedResellerId && $resellerName && !$resellerId) {
                $this->errors[] = "Baris {$rowNum} ({$name}): Reseller '{$resellerName}' tidak ditemukan.";
                $this->skipped++;
                continue;
            }
            if ($mikrotikName && !$mikrotikId) {
                $this->errors[] = "Baris {$rowNum} ({$name}): MikroTik '{$mikrotikName}' tidak ditemukan.";
                $this->skipped++;
                continue;
            }
            if ($oltDeviceName && !$oltDeviceId) {
                $this->errors[] = "Baris {$rowNum} ({$name}): OLT Device '{$oltDeviceName}' tidak ditemukan.";
                $this->skipped++;
                continue;
            }
            // Sales bersifat OPSIONAL — kalau nama sales tidak ada di user,
            // pelanggan tetap di-import. Nama sales tetap disimpan di kolom
            // sales_name (teks mentah) supaya bisa dilihat di detail customer
            // meskipun belum terhubung ke akun user manapun.
            if ($salesName !== '' && !$salesId) {
                $this->errors[] = "Baris {$rowNum} ({$name}): peringatan — user sales '{$salesName}' tidak ditemukan; nama tetap disimpan sebagai teks (belum terhubung ke akun user).";
                // Tidak `continue` → row tetap di-process.
            }

            // Status valid (sesuai enum customers.status saat ini)
            // Catatan: 'isolir' dikelola lewat kolom service_status, bukan status.
            $validStatuses = ['active', 'inactive', 'off_sementara'];
            if (!in_array($status, $validStatuses)) {
                $status = 'active';
            }

            // Validasi customer_id jika diisi: format & keunikan.
            // Bila ID sudah ada → MODE UPDATE (timpa data dgn nilai baru dari file).
            $existing = null;
            if ($customerId !== '') {
                if (strlen($customerId) > 50) {
                    $this->errors[] = "Baris {$rowNum} ({$name}): ID Pelanggan terlalu panjang (maks 50 karakter).";
                    $this->skipped++;
                    continue;
                }
                $existing = Customer::where('customer_id', $customerId)->first();
            }

            // Cek duplikat nama+alamat HANYA saat membuat baru (bukan update by ID).
            if (!$existing && Customer::where('name', $name)->where('address', $address)->exists()) {
                $this->errors[] = "Baris {$rowNum}: Pelanggan '{$name}' dengan alamat yang sama sudah ada, dilewati.";
                $this->skipped++;
                continue;
            }

            // Resolve customer_id: pakai yang disediakan atau generate otomatis
            $finalCustomerId = $customerId !== '' ? $customerId : Customer::generateId();

            // Tipe koneksi menentukan field mana yang relevan.
            if ($connectionType === 'static') {
                // Static: WAJIB ip_address. Kosongkan pppoe.
                if (!$ipAddress) {
                    $this->errors[] = "Baris {$rowNum} ({$name}): tipe_koneksi=static tapi ip_address kosong — dilewati.";
                    $this->skipped++;
                    continue;
                }
                $pppoeUser = '';
                $pppoePwd  = '';
            } else {
                // PPPoE: kalau username kosong, ambil dari ID pelanggan (username = id@domain
                // via generatePppoe) dan password default 'pandawa51617'. Berlaku utk ISP & reseller.
                // Scope ke reseller_id supaya username boleh sama antar reseller berbeda.
                // Saat UPDATE (id sudah ada) & PPPoE dikosongkan → JANGAN generate; biarkan
                // PPPoE lama pelanggan tetap (sel kosong tak menimpa data lama).
                if (!$pppoeUser && !$existing) {
                    $generated  = Customer::generatePppoe($finalCustomerId, $resellerId);
                    $pppoeUser  = $generated['username'];
                    if (!$pppoePwd) $pppoePwd = $generated['password'];
                }
                $ipAddress = ''; // Pelanggan PPPoE tidak punya IP statis
            }

            // Cek duplikat username PPPoE sebelum insert, supaya pesan jelas
            // (constraint DB `customers_reseller_pppoe_unique` = reseller_id + pppoe_username).
            // PPPoE unik per reseller; reseller_id null diabaikan (NULL tidak bentrok di unique index).
            if ($pppoeUser) {
                $dupPppoeQuery = Customer::where('pppoe_username', $pppoeUser);
                $resellerId === null
                    ? $dupPppoeQuery->whereNull('reseller_id')
                    : $dupPppoeQuery->where('reseller_id', $resellerId);
                if ($existing) $dupPppoeQuery->where('id', '!=', $existing->id); // update: abaikan diri sendiri
                if ($dupPppoeQuery->exists()) {
                    $this->errors[] = "Baris {$rowNum} ({$name}): Username PPPoE '{$pppoeUser}' sudah dipakai pelanggan lain"
                        . ($resellerId ? " pada reseller ini" : "") . " — dilewati.";
                    $this->skipped++;
                    continue;
                }
            }

            try {
                $payload = [
                    'customer_id'          => $finalCustomerId,
                    'name'                 => $name,
                    'id_card'              => $idCard !== '' ? mb_substr($idCard, 0, 30) : null,
                    'email'                => $email    ?: null,
                    'whatsapp'             => $whatsapp ?: null,
                    'phone'                => $phone    ?: null,
                    'address'              => $address,
                    'zone_id'              => $zoneId,
                    'regional_id'          => $regionalId,
                    'package_id'           => $packageId,
                    'reseller_id'          => $resellerId,
                    'sales_id'             => $salesId,
                    // Selalu simpan nama sales dari Excel apa adanya, walau user belum ada.
                    'sales_name'           => $salesName !== '' ? mb_substr($salesName, 0, 150) : null,
                    'mikrotik_device_id'   => $mikrotikId,
                    'olt_device_id'        => $oltDeviceId,
                    'status'               => $status,
                    'connection_type'      => $connectionType,
                    'pppoe_username'       => $pppoeUser  ?: null,
                    'pppoe_password'       => $pppoePwd   ?: null,
                    'ip_address'           => $ipAddress  ?: null,
                    'mac_address'          => $macAddress ?: null,
                    // billing_date NOT NULL di schema — default ke 1 kalau kosong.
                    'billing_date'         => $billingDate ?: 1,
                    'join_date'            => $this->parseDate($joinDate) ?? now()->toDateString(),
                    'notes'      => $notes ?: null,
                    // OLT / GPON
                    'olt_port'   => $oltPort  ?: null,
                    'olt_ont_id' => $oltOntId ?: null,
                    'olt_sn'     => $oltSn    ?: null,
                    // Modem & VLAN & Lokasi GPS
                    'modem_sn'   => $modemSn ?: null,
                    'vlan'       => $vlan,
                    'latitude'   => $this->normalizeCoordinate($latitude, 90),
                    'longitude'  => $this->normalizeCoordinate($longitude, 180),
                    'created_by'           => auth()->id(),
                ];

                if ($existing) {
                    // MODE UPDATE: timpa dengan nilai baru dari file, TAPI hanya untuk sel
                    // yang berisi (non-null/non-empty) supaya sel kosong tidak menghapus
                    // data lama (mis. no HP/KTP baru menimpa, field kosong tetap). billing_date
                    // & join_date selalu terisi (punya default) → ikut diperbarui.
                    unset($payload['created_by']); // jangan ubah pembuat asli
                    $update = array_filter($payload, fn ($v) => $v !== null && $v !== '');
                    $existing->update($update);
                    $this->updated++;
                    $this->updatedList[] = "Baris {$rowNum}: {$name} (ID {$finalCustomerId}) — data diperbarui.";
                } else {
                    // Impor massal: jangan buat & kirim Kontrak Digital otomatis per baris.
                    \App\Support\Features\Contract::withoutAutoSend(fn () => Customer::create($payload));
                    $this->imported++;
                }
            } catch (\Throwable $e) {
                // Terjemahkan error duplikat DB jadi pesan yang jelas (data mana yang dobel)
                $raw = $e->getMessage();
                if (str_contains($raw, 'customers_reseller_pppoe_unique')) {
                    $friendly = "Username PPPoE '{$pppoeUser}' sudah dipakai pelanggan lain" . ($resellerId ? " pada reseller ini" : "") . ".";
                } elseif (str_contains($raw, 'customers_customer_id_unique')) {
                    $friendly = "ID Pelanggan '{$finalCustomerId}' sudah digunakan.";
                } elseif (str_contains($raw, '1062') || str_contains($raw, 'Duplicate entry')) {
                    $friendly = "Data duplikat (melanggar aturan unik).";
                } else {
                    $friendly = $raw;
                }
                $this->errors[] = "Baris {$rowNum} ({$name}): Gagal disimpan — {$friendly}";
                $this->skipped++;
            }
        }
    }

    /**
     * Normalisasi koordinat GPS. Data import sering kehilangan titik desimal
     * (mis. "-6472365" yang seharusnya "-6.472365"). Kalau nilai di luar range
     * valid, bagi 10 berulang sampai masuk range. Return null kalau tetap invalid.
     *
     * @param mixed $val   nilai mentah
     * @param float $max   batas absolut (90 untuk latitude, 180 untuk longitude)
     */
    private function normalizeCoordinate($val, float $max): ?float
    {
        if ($val === null || $val === '') return null;

        $raw = trim((string) $val);
        // Deteksi apakah ada titik desimal di input asli (sebelum normalisasi koma).
        // Kalau ada koma sebagai pemisah desimal (format ID), juga dianggap punya desimal.
        $hasDecimal = str_contains($raw, '.') || str_contains($raw, ',');

        // Bersihkan: ganti koma→titik, buang char non-angka kecuali . dan -
        $s = str_replace(',', '.', $raw);
        $s = preg_replace('/[^0-9.\-]/', '', $s);
        // Jaga hanya satu titik desimal (kalau ada beberapa, ambil yang pertama)
        if (substr_count($s, '.') > 1) {
            $first = strpos($s, '.');
            $s = substr($s, 0, $first + 1) . str_replace('.', '', substr($s, $first + 1));
        }
        if ($s === '' || $s === '-' || $s === '.') return null;
        if (!is_numeric($s)) return null;

        $num = (float) $s;
        if ($num == 0.0) return null; // 0/0 dianggap belum diisi

        // Sudah punya desimal & dalam range → pakai apa adanya
        if ($hasDecimal && abs($num) <= $max) return round($num, 8);

        // Integer tanpa desimal tapi sudah dalam range (mis. "-6") → pakai apa adanya
        if (!$hasDecimal && abs($num) <= $max) return round($num, 8);

        // Di luar range: titik desimal hilang. GPS umumnya 6 desimal → coba /1e6 dulu.
        foreach ([1e6, 1e7, 1e5] as $divisor) {
            $cand = $num / $divisor;
            if (abs($cand) <= $max) return round($cand, 8);
        }

        // Fallback: bagi 10 berulang sampai masuk range
        $guard = 0;
        while (abs($num) > $max && $guard < 12) { $num /= 10; $guard++; }
        if (abs($num) > $max) return null; // tetap invalid → skip

        return round($num, 8);
    }

    /**
     * Parse tanggal dari berbagai format (YYYY-MM-DD, DD/MM/YYYY, atau serial Excel).
     * Return Y-m-d string, atau null kalau tidak valid / tahun tidak masuk akal.
     */
    private function parseDate($val): ?string
    {
        if ($val === null || $val === '') return null;

        // Serial Excel (angka murni, mis. 45000) → konversi via PhpSpreadsheet
        if (is_numeric($val)) {
            try {
                $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $val);
                $y  = (int) $dt->format('Y');
                if ($y >= 2000 && $y <= 2100) return $dt->format('Y-m-d');
            } catch (\Throwable) {}
            return null;
        }

        $ts = strtotime((string) $val);
        if ($ts === false) return null;
        $y = (int) date('Y', $ts);
        if ($y < 2000 || $y > 2100) return null; // tahun ngawur (mis. 2847) → abaikan
        return date('Y-m-d', $ts);
    }

    public function batchSize(): int  { return 500; }
    public function chunkSize(): int  { return 500; }

    /**
     * Cocokkan paket by NAMA + REGIONAL (+ reseller). Nama paket bisa sama di regional
     * berbeda → tanpa cek regional, import bisa salah ambil paket regional lain (bug).
     * Return: id paket, null (tidak ditemukan), atau -1 (ambigu antar-regional — butuh Regional).
     */
    private function resolvePackageId(string $pkgName, ?int $regionalId, ?int $resellerId): ?int
    {
        $key        = strtolower(trim($pkgName));
        $candidates = $this->packages[$key] ?? collect();
        if ($candidates->isEmpty()) return null;

        // Pelanggan RESELLER: paket milik reseller itu → official (reseller null) → paket admin.
        if ($resellerId) {
            $own = $candidates->firstWhere('reseller_id', $resellerId);
            if ($own) return (int) $own->id;
            $official = $candidates->first(fn ($p) => $p->reseller_id === null && $p->is_official);
            if ($official) return (int) $official->id;
            $adminAny = $candidates->first(fn ($p) => $p->reseller_id === null);
            return $adminAny ? (int) $adminAny->id : null;
        }

        // Pelanggan ISP: hanya paket admin (reseller_id null).
        $isp = $candidates->filter(fn ($p) => $p->reseller_id === null)->values();
        if ($isp->isEmpty()) return null;
        if ($isp->count() === 1) return (int) $isp->first()->id;

        // >1 paket bernama sama → disambiguasi dengan regional pelanggan.
        if ($regionalId) {
            $match = $isp->firstWhere('regional_id', $regionalId);
            if ($match) return (int) $match->id;
        }
        // Fallback: paket tanpa regional (berlaku semua regional).
        $nullReg = $isp->firstWhere('regional_id', null);
        if ($nullReg) return (int) $nullReg->id;

        // Ambigu: banyak paket senama di regional berbeda, regional tak cocok/kosong.
        return -1;
    }
}

<?php

namespace App\Jobs;

use App\Models\OltDevice;
use App\Models\OnuData;
use App\Services\OltService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FetchOnuDataJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;
    public int $tries   = 1;

    /** Cache key status sinkronisasi ONU (dipantau halaman Monitoring ONU). */
    public const STATUS_KEY = 'onu_sync_status';

    /**
     * @param int|null $oltDeviceId  OLT tertentu (null = semua aktif)
     * @param bool     $rxOnly       true = sync ringan, hanya update RX power
     *                               (untuk loop interval); SN/nama/deskripsi tak disentuh.
     */
    public function __construct(
        public readonly ?int $oltDeviceId = null,
        public readonly bool $rxOnly = false,
        public readonly ?string $port = null, // sync 1 port saja (full enrich) bila diisi
        public readonly bool $withMac = false, // ambil MAC + auto-link (hanya sync harian)
    ) {}

    private function putStatus(array $data): void
    {
        Cache::put(self::STATUS_KEY, array_merge([
            'at' => now()->toDateTimeString(),
        ], $data), 900);
    }

    public function handle(OltService $oltService): void
    {
        // Sync bisa dijalankan via dispatchAfterResponse (proses web, tanpa worker)
        // atau dispatchSync. Telnet HSGQ bisa makan puluhan detik/OLT → lepas
        // batas waktu & abaikan abort klien supaya tak terpotong di tengah.
        @set_time_limit(0);
        @ignore_user_abort(true);

        $query = OltDevice::where('is_active', true);
        if ($this->oltDeviceId) {
            $query->where('id', $this->oltDeviceId);
        }
        $olts = $query->get();

        if ($this->rxOnly) {
            $this->handleRxOnly($oltService, $olts);
            return;
        }

        $totalSynced = 0;
        $totalOlt    = $olts->count();
        $doneOlt     = 0;
        // started_at = identitas run yang stabil (dipakai frontend utk dismiss permanen).
        // Pakai ulang nilai dari status "queued" (bila ada) agar id konsisten
        // sepanjang queued → running → completed.
        $startedAt   = Cache::get(self::STATUS_KEY)['started_at'] ?? now()->toDateTimeString();
        $this->putStatus([
            'status' => 'running', 'total_olt' => $totalOlt, 'done_olt' => 0,
            'current' => '', 'synced' => 0, 'started_at' => $startedAt,
        ]);

        foreach ($olts as $olt) {
            $this->putStatus([
                'status' => 'running', 'total_olt' => $totalOlt, 'done_olt' => $doneOlt,
                'current' => $olt->name, 'synced' => $totalSynced, 'started_at' => $startedAt,
            ]);
            try {
                Log::info("[FetchOnuDataJob] Mulai fetch OLT: {$olt->name} ({$olt->host})");

                if (!$oltService->connect($olt)) {
                    Log::warning("[FetchOnuDataJob] Gagal konek OLT {$olt->name}: " . $oltService->getLastError());
                    $doneOlt++;
                    continue;
                }

                // Bila $port diisi → sync 1 port saja (cepat); else seluruh OLT.
                $onts = ($this->port !== null && $this->port !== '')
                    ? $oltService->getOntListForPort($this->port)
                    : $oltService->getOntList();

                // MAC: HANYA pada sync harian ($withMac) → 1 perintah bulk `show mac dynamic`.
                $macMap = ($this->withMac && !$this->port) ? $oltService->getMacMap() : [];

                // TX PON (TxPower OLT per PON port) — nilai per-port, sama untuk semua
                // ONU di port itu. Diambil SEKALI per port pada SETIAP full sync
                // (harian maupun manual "Sinkronisasi Data ONU dari OLT" sesuai filter
                // OLT/port; rxOnly sudah return di atas) & khusus OLT ZTE GPON
                // (HSGQ belum didukung). Bila sync 1 port → $onts hanya port itu →
                // TX PON diambil utk port terpilih saja. Dilakukan selagi sesi telnet
                // masih terbuka, sebelum disconnect.
                $isHsgqOlt = strcasecmp($olt->brand ?? '', 'hsgq') === 0;
                $txPonMap  = [];
                if (!$isHsgqOlt) {
                    $ports = [];
                    foreach ($onts as $o) {
                        $p = $o['port'] ?? '';
                        if ($p !== '' && $p !== '?' && preg_match('/\d/', $p)) $ports[$p] = true;
                    }
                    foreach (array_keys($ports) as $p) {
                        try {
                            $tx = $oltService->getOltPonTxPower($p);
                            if ($tx !== null) $txPonMap[$p] = round($tx, 3);
                        } catch (\Throwable $e) {
                            Log::warning("[FetchOnuDataJob] TX PON gagal OLT {$olt->name} port {$p}: " . $e->getMessage());
                        }
                    }
                }

                $oltService->disconnect();

                if (empty($onts)) {
                    // Bedakan "OLT memang 0 ONU" dari "gagal baca" (telnet HSGQ
                    // transien dll). Kalau ada lastError → ini KEGAGALAN, bukan
                    // kosong beneran; catat sebagai warning supaya bisa ditelusuri
                    // (jangan tampak "sukses" padahal sync tak jalan).
                    $err = $oltService->getLastError();
                    if (!empty($err)) {
                        Log::warning("[FetchOnuDataJob] OLT {$olt->name}: GAGAL ambil ONU — {$err}");
                    } else {
                        Log::info("[FetchOnuDataJob] OLT {$olt->name}: tidak ada ONU ditemukan.");
                    }
                    $doneOlt++;
                    continue;
                }

                $now = now();

                // Pra-muat data lama OLT ini SEKALI (1 query) → map "port:onuId"
                // untuk pertahankan nama/deskripsi/type/SN/RX tanpa SELECT per-ONU,
                // dan supaya kegagalan baca sesaat tak menimpa data bagus dgn null.
                $existingMap = OnuData::where('olt_device_id', $olt->id)
                    ->get(['port', 'port_name', 'onu_id', 'onu_name', 'mac_address', 'description', 'onu_type', 'serial_number', 'rx_power', 'tx_power', 'tx_pon'])
                    ->keyBy(fn($r) => $r->port . ':' . $r->onu_id);

                $isHsgq = strcasecmp($olt->brand ?? '', 'hsgq') === 0;

                $rows = [];
                foreach ($onts as $ont) {
                    $port  = $ont['port']  ?? '';
                    $onuId = $ont['id']    ?? '';

                    if ($port === '' || $onuId === '') continue;
                    // Lewati port tak valid ("?" atau tanpa angka) supaya tidak
                    // membuat baris sampah yang tak pernah ter-update.
                    if ($port === '?' || !preg_match('/\d/', $port)) continue;

                    $rxRaw = $ont['rx_power'] ?? null;
                    $txRaw = $ont['tx_power'] ?? null;
                    $oltRx = $ont['olt_rx']   ?? null;
                    $old   = $existingMap[$port . ':' . $onuId] ?? null;

                    // Nama: "gpon-onu_X:id" / "epon-onu_X:id" hanya INDEX interface,
                    // bukan nama asli ONU → jangan disimpan sebagai nama (tampil "—").
                    $incomingName = trim((string) ($ont['name'] ?? ''));
                    $isJunkName   = $incomingName === '' || preg_match('/^[a-z]+-onu_\d+[\/:]/i', $incomingName);
                    $nameToStore  = $isJunkName ? ($old->onu_name ?? null) : mb_substr($incomingName, 0, 490);
                    if ($nameToStore !== null && preg_match('/^[a-z]+-onu_\d+[\/:]/i', $nameToStore)) {
                        $nameToStore = null;
                    }
                    $descIncoming = $ont['description'] ?? null;
                    $descToStore  = ($descIncoming !== null && $descIncoming !== '') ? $descIncoming : ($old->description ?? null);
                    $typeIncoming = $ont['type'] ?? null;
                    $typeToStore  = ($typeIncoming !== null && $typeIncoming !== '') ? $typeIncoming : ($old->onu_type ?? null);
                    $pnIncoming   = $ont['port_name'] ?? null;
                    $portNameStore = ($pnIncoming !== null && $pnIncoming !== '') ? mb_substr($pnIncoming, 0, 190) : ($old->port_name ?? null);

                    // SN identitas ONU — tak pernah hilang utk ONU terdaftar; kalau
                    // baca kosong (timeout sesaat), PERTAHANKAN SN lama.
                    $snIncoming = $ont['sn'] ?? null;
                    $snToStore  = ($snIncoming !== null && $snIncoming !== '') ? $snIncoming : ($old->serial_number ?? null);

                    $status = $ont['status'] ?? (($ont['phase'] ?? '') === 'working' ? 'online' : 'offline');
                    // RX/TX: kalau baca kosong TAPI ONU online → kemungkinan baca gagal
                    // sesaat → pertahankan nilai lama. Kalau offline → null (wajar).
                    $rxVal = is_numeric($rxRaw) ? round((float) $rxRaw, 2) : null;
                    $txVal = is_numeric($txRaw) ? round((float) $txRaw, 2) : null;
                    if ($rxVal === null && $status === 'online') $rxVal = $old->rx_power ?? null;
                    if ($txVal === null && $status === 'online') $txVal = $old->tx_power ?? null;

                    // TX PON per-port: pakai hasil baca run ini bila ada; else
                    // pertahankan nilai lama (run interval/HSGQ tak membaca TX PON).
                    $txPonVal = $txPonMap[$port] ?? ($old->tx_pon ?? null);

                    // MAC: HSGQ EPON → serial = MAC. GPON → dari macMap (show mac dynamic).
                    // Hanya diperbarui saat sync MAC ($withMac); else pertahankan lama.
                    $macStore = $old->mac_address ?? null;
                    if ($this->withMac) {
                        if ($isHsgq) {
                            $macStore = $snToStore ?: $macStore;
                        } elseif (!empty($macMap[$port . ':' . $onuId])) {
                            $macStore = $macMap[$port . ':' . $onuId][0]; // MAC pertama (router pelanggan)
                        }
                    }

                    $rows[] = [
                        'olt_device_id' => $olt->id,
                        'port'          => $port,
                        'port_name'     => $portNameStore,
                        'onu_id'        => $onuId,
                        'onu_name'      => $nameToStore,
                        'mac_address'   => $macStore,
                        'serial_number' => $snToStore,
                        'onu_type'      => $typeToStore,
                        'description'   => $descToStore,
                        'phase'         => $ont['phase']       ?? null,
                        'status'        => $status,
                        'rx_power'      => $rxVal,
                        'tx_power'      => $txVal,
                        'tx_pon'        => $txPonVal,
                        'olt_rx'        => is_numeric($oltRx)  ? round((float) $oltRx, 2) : null,
                        'auth_mode'     => (int) ($ont['auth_mode'] ?? 0),
                        'last_synced_at'=> $now,
                        'updated_at'    => $now,
                        'created_at'    => $now,
                    ];
                    $totalSynced++;
                }

                // Bulk upsert (beberapa query, bukan ribuan) — jauh lebih hemat
                // resource DB server. Konflik di unique (olt_device_id,port,onu_id).
                foreach (array_chunk($rows, 200) as $chunk) {
                    OnuData::upsert(
                        $chunk,
                        ['olt_device_id', 'port', 'onu_id'],
                        ['port_name', 'onu_name', 'mac_address', 'serial_number', 'onu_type', 'description', 'phase',
                         'status', 'rx_power', 'tx_power', 'tx_pon', 'olt_rx', 'auth_mode', 'last_synced_at', 'updated_at']
                    );
                }

                // Bersihkan baris usang port="?" milik OLT ini (sisa sync lama yg
                // gagal menentukan port) — sudah digantikan baris port valid.
                $purged = OnuData::where('olt_device_id', $olt->id)->where('port', '?')->delete();
                if ($purged > 0) {
                    Log::info("[FetchOnuDataJob] OLT {$olt->name}: {$purged} baris port='?' usang dihapus.");
                }

                // Hapus baris ONU USANG: ONU yang sudah tidak ada di OLT berhenti
                // ter-update sehingga last_synced_at-nya makin tua. Hapus bila sudah
                // > 1 minggu tak tersinkron. Buffer 1 minggu ini pengaman terhadap
                // pembacaan OLT yang parsial sesaat (ONU valid yang sekali-dua kali
                // gagal terbaca TIDAK langsung terhapus, karena masih di-refresh sync
                // berikutnya sebelum lewat 1 minggu).
                //
                // Hanya di FULL sync OLT ini (bukan rxOnly — sudah return di atas —
                // dan bukan sync 1 port, supaya tidak menghapus data port lain yang
                // memang tak dibaca run ini).
                if ($this->port === null || $this->port === '') {
                    $staleBefore  = $now->copy()->subWeek();
                    $deletedStale = OnuData::where('olt_device_id', $olt->id)
                        ->where('last_synced_at', '<', $staleBefore)
                        ->delete();
                    if ($deletedStale > 0) {
                        Log::info("[FetchOnuDataJob] OLT {$olt->name}: {$deletedStale} baris ONU usang (>1 minggu) dihapus.");
                    }
                }

                // Auto-link ONU ↔ pelanggan via MAC (MAC ONU = MAC PPPoE pelanggan).
                // Hanya saat sync MAC harian. Tak perlu tombol — otomatis.
                if ($this->withMac) {
                    $linkMap = $macMap; // ZTE: dari show mac dynamic
                    if ($isHsgq) {       // HSGQ EPON: MAC = serial number ONU
                        $linkMap = [];
                        foreach ($onts as $o) {
                            $key = ($o['port'] ?? '') . ':' . ($o['id'] ?? '');
                            $mac = $this->normMac((string) ($o['sn'] ?? ''));
                            if ($mac !== '') $linkMap[$key] = [$mac];
                        }
                    }
                    if (!empty($linkMap)) $this->autoLinkByMac($olt, $linkMap);
                }

                Log::info("[FetchOnuDataJob] OLT {$olt->name}: {$totalSynced} ONU di-sync.");
                $doneOlt++;

            } catch (\Throwable $e) {
                Log::error("[FetchOnuDataJob] Error OLT {$olt->name}: " . $e->getMessage());
                try { $oltService->disconnect(); } catch (\Throwable) {}
                $doneOlt++;
            }

            $this->putStatus([
                'status' => 'running', 'total_olt' => $totalOlt, 'done_olt' => $doneOlt,
                'current' => $olt->name, 'synced' => $totalSynced, 'started_at' => $startedAt,
            ]);

            // Jeda singkat antar-OLT supaya perangkat tidak terus-menerus dibebani
            // sesi telnet beruntun (mengurangi bentrok dgn query live admin).
            if ($olts->count() > 1) {
                usleep(1500000); // 1.5 detik
            }
        }

        $this->putStatus([
            'status' => 'completed', 'total_olt' => $totalOlt, 'done_olt' => $doneOlt,
            'current' => '', 'synced' => $totalSynced,
            'started_at' => $startedAt, 'finished_at' => now()->toDateTimeString(),
        ]);
        Log::info("[FetchOnuDataJob] Selesai. Total ONU tersync: {$totalSynced}");
    }

    /** Normalisasi MAC ke "AA:BB:CC:DD:EE:FF" (atau '' bila bukan 12 hex). */
    private function normMac(string $raw): string
    {
        $hex = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', $raw));
        return strlen($hex) === 12 ? implode(':', str_split($hex, 2)) : '';
    }

    /**
     * Auto-link ONU ke pelanggan via MAC: kalau MAC perangkat di belakang ONU
     * cocok dengan MAC PPPoE pelanggan (customers.mac_address), set OLT/port/onu-id
     * pelanggan ke ONU itu. Otomatis, tanpa tombol. Cek kedua DB perusahaan.
     * $macMap = ["{port}:{id}" => [MAC, ...]].
     */
    private function autoLinkByMac(OltDevice $olt, array $macMap): void
    {
        // Index MAC → "port:id" (1 MAC bisa muncul di banyak ONU? ambil pertama).
        $macToOnu = [];
        foreach ($macMap as $key => $macs) {
            foreach ($macs as $m) {
                $m = $this->normMac($m);
                if ($m !== '' && !isset($macToOnu[$m])) $macToOnu[$m] = $key;
            }
        }
        if (empty($macToOnu)) return;

        // Sumber MAC KEDUA: dari RADIUS (radacct.callingstationid) → username PPPoE.
        // MAC ONU yang cocok di sini dipakai mencari pelanggan via pppoe_username
        // (berguna bila customers.mac_address belum terisi dari MikroTik).
        $radiusMacToUser = [];
        try { $radiusMacToUser = app(\App\Services\RadiusService::class)->macToUsernameMap(); } catch (\Throwable) {}

        $linked = 0; $linkedRadius = 0;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                // (1) Cocokkan via customers.mac_address (sumber lama: MikroTik active).
                $custs = \App\Models\Customer::on($conn)
                    ->whereNotNull('mac_address')->where('mac_address', '!=', '')
                    ->get(['id', 'mac_address', 'olt_device_id', 'olt_port', 'olt_ont_id']);
                foreach ($custs as $c) {
                    $cmac = $this->normMac((string) $c->mac_address);
                    if ($cmac === '' || !isset($macToOnu[$cmac])) continue;
                    if ($this->applyOnuLink($conn, $c, $olt, $macToOnu[$cmac])) $linked++;
                }

                // (2) Cocokkan via RADIUS: MAC ONU → username PPPoE → pelanggan.
                if (!empty($radiusMacToUser)) {
                    // Username yang MAC-nya muncul di ONU OLT ini.
                    $userToOnuKey = [];
                    foreach ($macToOnu as $mac => $key) {
                        if (isset($radiusMacToUser[$mac])) $userToOnuKey[strtolower($radiusMacToUser[$mac])] = $key;
                    }
                    if (!empty($userToOnuKey)) {
                        $byUser = \App\Models\Customer::on($conn)
                            ->whereNotNull('pppoe_username')->where('pppoe_username', '!=', '')
                            ->get(['id', 'pppoe_username', 'olt_device_id', 'olt_port', 'olt_ont_id']);
                        foreach ($byUser as $c) {
                            $u = strtolower(trim((string) $c->pppoe_username));
                            if ($u === '' || !isset($userToOnuKey[$u])) continue;
                            if ($this->applyOnuLink($conn, $c, $olt, $userToOnuKey[$u])) $linkedRadius++;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[FetchOnuDataJob] autoLink {$conn}: " . $e->getMessage());
            }
        }
        if ($linked + $linkedRadius > 0)
            Log::info("[FetchOnuDataJob] OLT {$olt->name}: auto-link {$linked} via MAC-MikroTik, {$linkedRadius} via MAC-RADIUS.");
    }

    /** Terapkan link ONU ke pelanggan (skip bila sudah sama). Return true bila berubah. */
    private function applyOnuLink(string $conn, $c, OltDevice $olt, string $onuKey): bool
    {
        [$port, $onuId] = array_pad(explode(':', $onuKey, 2), 2, '');
        if ((int) $c->olt_device_id === (int) $olt->id
            && (string) $c->olt_port === (string) $port
            && (string) $c->olt_ont_id === (string) $onuId) return false;
        \App\Models\Customer::on($conn)->where('id', $c->id)->update([
            'olt_device_id' => $olt->id,
            'olt_port'      => $port,
            'olt_ont_id'    => $onuId,
        ]);
        return true;
    }

    /**
     * Sync ringan: hanya update RX power ONU yang sudah ada di DB.
     * Tidak menyentuh SN/nama/deskripsi/type (itu hanya pada full sync).
     */
    private function handleRxOnly(OltService $oltService, $olts): void
    {
        $totalOlt = $olts->count();
        $startedAt = Cache::get(self::STATUS_KEY)['started_at'] ?? now()->toDateTimeString();
        $doneOlt = 0; $updated = 0;
        $this->putStatus([
            'status' => 'running', 'total_olt' => $totalOlt, 'done_olt' => 0,
            'current' => 'RX power', 'synced' => 0, 'started_at' => $startedAt,
        ]);

        foreach ($olts as $olt) {
            $this->putStatus([
                'status' => 'running', 'total_olt' => $totalOlt, 'done_olt' => $doneOlt,
                'current' => $olt->name . ' (RX)', 'synced' => $updated, 'started_at' => $startedAt,
            ]);
            try {
                if (!$oltService->connect($olt)) { $doneOlt++; continue; }
                $rxMap = $oltService->getOnuRxMap();
                $oltService->disconnect();

                $now = now();
                foreach ($rxMap as $key => $rx) {
                    [$port, $onuId] = array_pad(explode(':', $key, 2), 2, '');
                    if ($port === '' || $onuId === '') continue;
                    $n = OnuData::where([
                        'olt_device_id' => $olt->id, 'port' => $port, 'onu_id' => $onuId,
                    ])->update(['rx_power' => $rx, 'last_synced_at' => $now]);
                    $updated += $n;
                }
                Log::info("[FetchOnuDataJob][RX] OLT {$olt->name}: {$updated} ONU RX di-update.");
            } catch (\Throwable $e) {
                Log::error("[FetchOnuDataJob][RX] Error OLT {$olt->name}: " . $e->getMessage());
                try { $oltService->disconnect(); } catch (\Throwable) {}
            }
            $doneOlt++;
            if ($olts->count() > 1) usleep(800000);
        }

        $this->putStatus([
            'status' => 'completed', 'total_olt' => $totalOlt, 'done_olt' => $doneOlt,
            'current' => 'RX power', 'synced' => $updated,
            'started_at' => $startedAt, 'finished_at' => now()->toDateTimeString(),
        ]);
        Log::info("[FetchOnuDataJob][RX] Selesai. RX di-update: {$updated}");
    }

    public function failed(\Throwable $e): void
    {
        Log::error('[FetchOnuDataJob] Job gagal: ' . $e->getMessage());
    }
}

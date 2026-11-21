<?php

namespace App\Http\Controllers;

use App\Jobs\FetchOnuDataJob;
use App\Models\Customer;
use App\Models\OltDevice;
use App\Models\OnuData;
use App\Services\OltService;
use Illuminate\Http\Request;

class OnuMonitorController extends Controller
{
    /** Ambang RX power (dBm) DEFAULT untuk "Sinyal Lemah" (kartu stat & filter).
     *  rx_power < -26 dBm → lemah (mis. -27, -28, …). Bisa diatur admin lewat
     *  input "Min RX" pada filter (query rx_min) — lihat weakSignalThreshold(). */
    private const WEAK_SIGNAL_DBM = -26;

    /**
     * Ambang RX "sinyal lemah" efektif (dBm). Diatur dari filter (query `rx_min`,
     * mis. -25) — bila kosong/invalid pakai default -26. Dipakai konsisten oleh
     * daftar terfilter & kartu statistik agar jumlah kartu == baris terfilter.
     */
    private function weakSignalThreshold(Request $request): float
    {
        $v = $request->input('rx_min');
        // Terima nilai numerik apa pun (mis. -25, -26, -28). Normalisasi ke negatif
        // supaya input "26" tetap berarti -26 dBm (mempermudah pengguna).
        if (is_numeric($v)) {
            $f = (float) $v;
            return $f > 0 ? -$f : $f;
        }
        return (float) self::WEAK_SIGNAL_DBM;
    }

    /**
     * AJAX: ambil data live ONU dari OLT via Telnet. READ-ONLY.
     * Untuk MEMPERCEPAT, dipisah 2 bagian (query ?parts=):
     *   - 'info'   (default): hanya `show gpon onu detail-info` (1 perintah) →
     *               SN, nama, deskripsi, distance, online, pelanggan. CEPAT.
     *   - 'signal': `show pon power attenuation` + `show mac gpon onu` (2 perintah)
     *               → RX/TX/OLT-RX + MAC. Dimuat on-demand (tab terpisah di modal).
     * Dipakai tombol "Detail" di tabel Monitoring ONU.
     */
    public function optical(Request $request, OnuData $onu)
    {
        $parts = $request->input('parts', 'info'); // info | signal

        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT untuk ONU ini tidak ditemukan.']);
        }

        // ── EPON HSGQ: alur login & perintah berbeda dari ZTE GPON ──────────
        if (strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return $this->opticalHsgq($request, $olt, $onu, $parts);
        }

        $customer = Customer::where('olt_device_id', $onu->olt_device_id)
            ->where('olt_port', $onu->port)
            ->where('olt_ont_id', $onu->onu_id)
            ->first(['id', 'name', 'customer_id']);

        // ── Bagian INFO: INSTAN dari DB (tanpa telnet) supaya popup langsung
        // tampil. SN/nama/deskripsi/pelanggan sudah ada hasil sync. distance &
        // online_duration bersifat live → diisi nanti saat klik "Muat Sinyal".
        if ($parts !== 'signal') {
            return response()->json([
                'success'         => true,
                'olt'             => $olt->name,
                'port'            => $onu->port,
                'onu_id'          => $onu->onu_id,
                'customer'        => $customer ? ['name' => $customer->name, 'customer_id' => $customer->customer_id] : null,
                'serial'          => $onu->serial_number,
                'description'     => $onu->clean_description,
                'name'            => $onu->onu_name,
                'distance'        => null,
                'online_duration' => null,
            ]);
        }

        // ── Bagian SIGNAL: di sinilah satu-satunya telnet (RX/TX/MAC + distance/online live).
        if (empty($olt->host) || empty($olt->username) || empty($olt->password)) {
            return response()->json(['success' => false, 'message' => 'Kredensial Telnet OLT belum lengkap (host/username/password). Lengkapi di pengaturan OLT.']);
        }
        $dev = clone $olt;
        $dev->connection_type = 'telnet';
        $svc = new OltService();
        $svc->setPersistent(true); // reuse sesi telnet antar klik Detail
        if (!$svc->connect($dev)) {
            return response()->json(['success' => false, 'message' => 'Gagal telnet ke OLT: ' . $svc->getLastError()]);
        }
        try {
            $res  = $svc->getOnuPowerAttenuation((string) $onu->port, (string) $onu->onu_id);
            $macs = $svc->getOnuMacAddresses((string) $onu->port, (string) $onu->onu_id);
            $info = $svc->getOnuDetailInfo((string) $onu->port, (string) $onu->onu_id);
        } finally {
            $svc->disconnect();
        }

        // Simpan hasil live ke DB ONU yang dituju (biar daftar & cache ikut ter-update).
        if (!empty($res['success'])) {
            $update = [
                'rx_power'       => $res['down']['onu_rx'] ?? $onu->rx_power,
                'tx_power'       => $res['up']['onu_tx']   ?? $onu->tx_power,
                'olt_rx'         => $res['up']['olt_rx']   ?? $onu->olt_rx,
                'last_synced_at' => now(),
            ];
            // Perbarui data hasil detail-info live bila tersedia.
            if (!empty($info['name']))        $update['onu_name']      = $info['name'];
            if (!empty($info['serial']))      $update['serial_number'] = $info['serial'];
            if (!empty($info['description'])) $update['description']   = $info['description'];
            if (!empty($info['phase']))       $update['phase']         = $info['phase'];
            if (!empty($macs[0]['mac']))      $update['mac_address']   = $macs[0]['mac'];
            $onu->update($update);
        }

        return response()->json([
            'success'         => (bool) ($res['success'] ?? false),
            'onu_rx'          => $res['down']['onu_rx'] ?? null,
            'onu_tx'          => $res['up']['onu_tx']   ?? null,
            'olt_rx'          => $res['up']['olt_rx']   ?? null,
            'macs'            => $macs ?? [],
            'distance'        => $info['distance']        ?? null,
            'online_duration' => $info['online_duration'] ?? null,
            'message'         => $res['message'] ?? null,
        ]);
    }

    /** Detail ONU untuk OLT EPON HSGQ (perintah & login khas HSGQ). READ-ONLY. */
    private function opticalHsgq(Request $request, OltDevice $olt, OnuData $onu, string $parts)
    {
        $customer = Customer::where('olt_device_id', $onu->olt_device_id)
            ->where('olt_port', $onu->port)
            ->where('olt_ont_id', $onu->onu_id)
            ->first(['id', 'name', 'customer_id']);

        // Bagian info: tampilkan dari data DB (sudah hasil sync). Cepat, tanpa telnet.
        if ($parts !== 'signal') {
            return response()->json([
                'success'         => true,
                'olt'             => $olt->name,
                'port'            => $onu->port,
                'onu_id'          => $onu->onu_id,
                'customer'        => $customer ? ['name' => $customer->name, 'customer_id' => $customer->customer_id] : null,
                'serial'          => $onu->serial_number,   // EPON: MAC
                'description'     => $onu->description,
                'name'            => $onu->onu_name,
                'distance'        => null,                  // HSGQ tak sediakan distance per ONU
                'online_duration' => null,
            ]);
        }

        // Bagian sinyal: ambil RX/TX live via optical-diag (1 port).
        $svc = new OltService();
        $res = $svc->getHsgqOnuDetail($olt, (string) $onu->port, (string) $onu->onu_id);
        if (empty($res['ok'])) {
            return response()->json([
                'success' => false,
                'onu_rx'  => null, 'onu_tx' => null, 'olt_rx' => null, 'macs' => [],
                'message' => $res['message'] ?? 'Gagal mengambil data dari OLT HSGQ.',
            ]);
        }

        // MAC di belakang ONU tak tersedia ringkas di HSGQ; tampilkan MAC ONU itu sendiri.
        $macs = !empty($res['mac']) ? [['mac' => $res['mac'], 'vlan' => null, 'type' => 'ONU']] : [];

        // Simpan hasil live ke DB ONU yang dituju.
        $onu->update([
            'rx_power'       => $res['rx'] ?? $onu->rx_power,
            'tx_power'       => $res['tx'] ?? $onu->tx_power,
            'mac_address'    => $res['mac'] ?? $onu->mac_address,
            'last_synced_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'onu_rx'  => $res['rx'] ?? null,
            'onu_tx'  => $res['tx'] ?? null,
            'olt_rx'  => null,        // HSGQ optical-diag tak melaporkan OLT-side Rx
            'macs'    => $macs,
            'message' => null,
        ]);
    }

    public function index(Request $request)
    {
        // LEFT JOIN: kalau ada orphan ONU (olt_device_id menunjuk OLT yang sudah
        // dihapus), data tetap tampil dengan label "OLT tidak ditemukan".
        // INNER JOIN sebelumnya menyembunyikan orphan tanpa indikasi.
        $q = $this->baseOnuQuery();
        $this->applyOnuFilters($q, $request);

        $perPage = in_array((int) $request->per_page, [20, 50, 100, 200]) ? (int) $request->per_page : 20;
        $onus    = $this->applyOnuOrder($q)->paginate($perPage)->withQueryString();

        $this->loadCustomers($onus->getCollection());

        // onu_data di-pin ke `mysql` (shared A&B) & tabel di-join ke `mysql`.olt_devices,
        // jadi dropdown filter OLT juga diambil dari `mysql` supaya daftar & data
        // IDENTIK di Perusahaan A maupun B (tidak ikut koneksi default per-perusahaan).
        $olts   = OltDevice::on('mysql')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'brand']);

        // Daftar port (shelf/card/pon) OLT terpilih dikirim ke view supaya dropdown
        // filter Card/PON ter-render sejak awal (server-side) & TIDAK tereset setelah
        // tombol Filter/Sinkron (dulu opsi diisi async → nilai card/pon hilang).
        $filterPorts = [];
        if ($fOltId = $request->input('olt_id')) {
            $filterPorts = OnuData::where('olt_device_id', (int) $fOltId)
                ->whereNotNull('port')->where('port', '!=', '')->where('port', '!=', '?')
                ->distinct()->pluck('port')
                ->sort(fn($a, $b) => strnatcmp($a, $b))->values()->all();
        }
        $weakSignalDbm = $this->weakSignalThreshold($request);
        $stats  = $this->getStats($request->input('olt_id'), $weakSignalDbm);
        $lastSync = OnuData::max('last_synced_at');

        // Diagnostic info: bantu admin paham kenapa list kosong (kalau memang kosong)
        $totalInDb = OnuData::count();

        // VLAN terdaftar (admin/ISP) untuk combobox VLAN di form Register ONU.
        $vlans = \App\Models\Vlan::orderBy('vlan_id')->get(['vlan_id', 'name']);

        // Target "Tautkan ke Pelanggan" (opsional) di form Register ONU:
        // 1) calon pelanggan yang masih ada di tiket pemasangan (tiket type=pemasangan
        //    yang belum ditutup) → dikirim sbg JSON kecil utk combobox searchable;
        // 2) pelanggan → dicari via AJAX (onu.customer-search) supaya halaman tidak
        //    memuat ribuan <option> pelanggan.
        $prospectTickets = \App\Models\Ticket::where('type', 'pemasangan')
            ->whereNull('closed_at')->whereNotNull('prospect_id')
            ->orderByDesc('id')
            ->get(['prospect_id', 'ticket_number'])
            ->unique('prospect_id')
            ->pluck('ticket_number', 'prospect_id');
        $linkProspects = \App\Models\ProspectCustomer::whereIn('id', $prospectTickets->keys())
            ->orderBy('name')
            ->get(['id', 'name', 'pppoe_username', 'pppoe_password', 'vlan', 'user_vlan'])
            ->map(fn($p) => [
                'value'          => 'prospect:' . $p->id,
                'kind'           => 'prospect',
                'name'           => $p->name,
                'ticket_number'  => $prospectTickets[$p->id] ?? null,
                'pppoe_username' => $p->pppoe_username,
                'pppoe_password' => $p->pppoe_password,
                'vlan'           => $p->vlan,
                'user_vlan'      => $p->user_vlan,
            ])->values();

        // Interval sync RX (menit) + jam full sync harian — bisa diatur admin.
        $syncIntervalMin = (int) \App\Models\Setting::get('onu_sync_interval_minutes', 10);
        $fullSyncTime    = \App\Models\Setting::get('onu_full_sync_time', '03:00');

        return view('monitoring.onu.index', compact('onus', 'olts', 'stats', 'lastSync', 'totalInDb', 'vlans', 'syncIntervalMin', 'fullSyncTime', 'filterPorts', 'linkProspects', 'weakSignalDbm'));
    }

    /**
     * AJAX: daftar ONU unconfig (belum terdaftar) dari SEMUA OLT GPON aktif.
     * GPON = OLT non-HSGQ (HSGQ = EPON, perintah uncfg-nya beda). READ-ONLY.
     */
    public function unconfigAll(Request $request)
    {
        // OLT GPON aktif (kecuali HSGQ/EPON). Pakai koneksi 'mysql' agar konsisten
        // dengan data ONU yang shared (OnuData di-pin ke mysql).
        // Bisa difilter 1 OLT (?olt_id=) supaya scan cepat (tidak ke semua OLT).
        $olts = OltDevice::on('mysql')->where('is_active', true)
            ->where(fn($q) => $q->whereNull('brand')->orWhereRaw('LOWER(brand) != ?', ['hsgq']))
            ->when($request->filled('olt_id'), fn($q) => $q->where('id', (int) $request->input('olt_id')))
            ->orderBy('name')->get();

        $all    = [];
        $errors = [];
        foreach ($olts as $olt) {
            if (empty($olt->host) || empty($olt->username)) {
                $errors[] = "{$olt->name}: kredensial Telnet belum lengkap.";
                continue;
            }
            $dev = clone $olt;
            $dev->connection_type = 'telnet';
            $svc = new OltService();
            if (!$svc->connect($dev)) {
                $errors[] = "{$olt->name}: " . ($svc->getLastError() ?: 'gagal telnet');
                continue;
            }
            try {
                $res = $svc->getUnconfigOntList();
            } finally {
                $svc->disconnect();
            }
            foreach (($res['onts'] ?? []) as $ont) {
                $all[] = [
                    'olt_id'   => $olt->id,
                    'olt_name' => $olt->name,
                    'port'     => $ont['port'],
                    'sn'       => $ont['sn'],
                    'state'    => $ont['state'] ?? 'unknown',
                ];
            }
        }

        return response()->json([
            'success' => true,
            'count'   => count($all),
            'onts'    => $all,
            'errors'  => $errors,
            'register_base' => url('olt'), // → {base}/{oltId}/register-ont
        ]);
    }

    /** Koneksi telnet ke OLT pemilik ONU (force telnet), return [OltService|null, errorJson|null]. */
    private function connectOltForOnu(OnuData $onu): array
    {
        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if (!$olt) {
            return [null, response()->json(['success' => false, 'message' => 'OLT untuk ONU ini tidak ditemukan.'])];
        }
        if (empty($olt->host) || empty($olt->username) || empty($olt->password)) {
            return [null, response()->json(['success' => false, 'message' => 'Kredensial Telnet OLT belum lengkap.'])];
        }
        $dev = clone $olt;
        $dev->connection_type = 'telnet';
        $svc = new OltService();
        $svc->setPersistent(true); // reuse sesi telnet antar aksi
        if (!$svc->connect($dev)) {
            return [null, response()->json(['success' => false, 'message' => 'Gagal telnet ke OLT: ' . $svc->getLastError()])];
        }
        return [$svc, null];
    }

    /** AJAX: hapus/unregister ONU dari OLT (config-changing). */
    public function unregister(OnuData $onu)
    {
        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) return $err;
        try {
            $res = $svc->unregisterOnt((string) $onu->port, (string) $onu->onu_id);
        } finally {
            $svc->disconnect();
        }
        // Kalau sukses, hapus baris dari cache DB monitoring agar tidak nyangkut.
        if (!empty($res['success'])) {
            $onu->delete();
        }
        return response()->json($res);
    }

    /** AJAX: ganti Serial Number ONU (config-changing, service config dipertahankan). */
    public function replaceSn(Request $request, OnuData $onu)
    {
        $data = $request->validate([
            'new_sn' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9]{8,}$/'],
        ], [
            'new_sn.regex' => 'SN harus 8+ karakter alfanumerik (tanpa spasi/simbol).',
        ]);

        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) return $err;
        try {
            $type = $onu->onu_type ?: 'ALL';
            $res  = $svc->replaceOnuSn((string) $onu->port, (string) $onu->onu_id, $data['new_sn'], $type);
        } finally {
            $svc->disconnect();
        }
        // Perbarui SN di cache DB monitoring bila sukses.
        if (!empty($res['success'])) {
            $onu->update(['serial_number' => strtoupper($data['new_sn'])]);
        }
        return response()->json($res);
    }

    /**
     * AJAX: deteksi ONU-ID kosong pada 1 OLT+port (READ-ONLY) untuk form Register.
     * Return used[] + free[] (beberapa kandidat) + suggested (terkecil).
     */
    public function freeOnuId(Request $request)
    {
        $request->validate(['olt_id' => 'required|integer', 'port' => 'required|string|max:30']);

        $olt = OltDevice::on('mysql')->find((int) $request->input('olt_id'));
        if (!$olt || empty($olt->host) || empty($olt->username)) {
            return response()->json(['success' => false, 'message' => 'OLT/kredensial telnet tidak lengkap.']);
        }
        $dev = clone $olt;
        $dev->connection_type = 'telnet';
        $svc = new OltService();
        $svc->setPersistent(true); // reuse sesi telnet antar deteksi free-id
        if (!$svc->connect($dev)) {
            return response()->json(['success' => false, 'message' => 'Gagal telnet: ' . $svc->getLastError()]);
        }
        try {
            $used = $svc->getUsedOnuIds((string) $request->input('port'));
        } finally {
            $svc->disconnect();
        }

        // ID kosong pertama dalam 1..128 (batas umum GPON per port).
        $free = [];
        for ($i = 1; $i <= 128 && count($free) < 8; $i++) {
            if (!in_array($i, $used, true)) $free[] = $i;
        }

        return response()->json([
            'success'   => true,
            'used'      => $used,
            'free'      => $free,
            'suggested' => $free[0] ?? null,
        ]);
    }

    /** AJAX: konfigurasi ONU (OMCI) — kirim perintah pon-onu-mng ke OLT (GPON only). */
    public function konfig(Request $request, OnuData $onu)
    {
        $data = $request->validate([
            'pppoe'            => 'nullable|array',
            'pppoe.username'   => 'nullable|string|max:100',
            'pppoe.password'   => 'nullable|string|max:100',
            'pppoe.vlan'       => 'nullable|integer|min:1|max:4094',
            'wan'              => 'nullable|array',
            'wan.mode'         => 'nullable|in:dhcp,static',
            'wan.vlan'         => 'nullable|integer|min:1|max:4094',
            'wan.ip'           => 'nullable|string|max:45',
            'wan.mask'         => 'nullable|string|max:45',
            'wan.gateway'      => 'nullable|string|max:45',
            'wlan'             => 'nullable|array',
            'wlan.ssid'        => 'nullable|string|max:64',
            'wlan.password'    => 'nullable|string|max:64',
            'tr069'                 => 'nullable|array',
            'tr069.url'             => 'nullable|string|max:200',
            'tr069.username'        => 'nullable|string|max:100',
            'tr069.periodic_inform' => 'nullable|integer|min:1|max:86400',
            'tr069.password'   => 'nullable|string|max:100',
            'remote'           => 'nullable|boolean',
        ]);

        // Hanya GPON (OLT non-HSGQ) yang mendukung perintah pon-onu-mng ini.
        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if ($olt && strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Konfig OMCI hanya untuk ONU GPON (ZTE).']);
        }

        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) return $err;
        try {
            $res = $svc->configureOnuOmci((string) $onu->port, (string) $onu->onu_id, $data);
        } finally {
            $svc->disconnect();
        }
        return response()->json($res);
    }

    /** AJAX: tampilkan konfigurasi ONU (READ-ONLY) — `show this` + `show onu running config`. */
    public function showConfig(OnuData $onu)
    {
        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if ($olt && strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Show config hanya tersedia untuk OLT ZTE GPON.']);
        }

        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) return $err;
        try {
            $res = $svc->getOnuRunningConfig((string) $onu->port, (string) $onu->onu_id);
        } finally {
            $svc->disconnect();
        }
        return response()->json($res);
    }

    /** AJAX: simpan konfigurasi ONU yang diedit → kirim ke OLT (CONFIG-CHANGING). */
    public function saveConfig(Request $request, OnuData $onu)
    {
        \Log::info("saveConfig: MASUK onu={$onu->id} port={$onu->port} onu_id={$onu->onu_id} olt={$onu->olt_device_id}");
        $data = $request->validate([
            'iface_config' => 'nullable|string|max:8000',
            'omci_config'  => 'nullable|string|max:8000',
        ]);

        $ifaceLines = $data['iface_config'] !== null && trim($data['iface_config']) !== ''
            ? preg_split('/\r?\n/', $data['iface_config']) : [];
        $omciLines  = $data['omci_config'] !== null && trim($data['omci_config']) !== ''
            ? preg_split('/\r?\n/', $data['omci_config']) : [];

        if (empty($ifaceLines) && empty($omciLines)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada konfigurasi untuk dikirim.']);
        }

        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if ($olt && strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Edit konfigurasi hanya tersedia untuk OLT ZTE GPON.']);
        }

        // Telnet ke OLT bisa lambat membalas per-baris; jangan biarkan PHP mati di
        // tengah (max_execution_time) → itu bikin respons jadi HTML 500 & frontend
        // "spin selamanya". Beri waktu longgar khusus request ini.
        @set_time_limit(300);

        \Log::info("saveConfig: konek OLT…");
        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) { \Log::warning("saveConfig: connect GAGAL (kredensial/telnet)"); return $err; }
        \Log::info("saveConfig: konek OK, kirim ".count($ifaceLines)." iface + ".count($omciLines)." omci baris");
        try {
            $res = $svc->applyOnuConfigLines((string) $onu->port, (string) $onu->onu_id, $ifaceLines, $omciLines);
            \Log::info("saveConfig: applyOnuConfigLines SELESAI success=".($res['success'] ? '1' : '0'));
        } catch (\Throwable $e) {
            \Log::error("saveConfig: EXCEPTION ".$e->getMessage());
            // Selalu balas JSON supaya frontend menampilkan pesan, bukan menggantung.
            return response()->json([
                'success' => false,
                'message' => 'Gagal kirim ke OLT: ' . $e->getMessage(),
                'output'  => '',
            ]);
        } finally {
            $svc->disconnect();
        }

        // Audit: perubahan konfigurasi ONU via OLT.
        \App\Services\ActivityLogger::log(
            'olt', 'onu_config_edit',
            "Edit konfigurasi ONU {$onu->port}:{$onu->onu_id} (OLT #{$onu->olt_device_id}) — " . ($res['success'] ? 'berhasil' : 'gagal/sebagian')
        );

        return response()->json($res);
    }

    /**
     * AJAX: Report PON per OLT — jumlah ONT terdaftar & slot kosong per PON.
     * Kapasitas maks per PON = 128; kosong = 128 − terdaftar. Data dari DB (cepat).
     */
    public function ponReport(Request $request)
    {
        $request->validate(['olt_id' => 'required|integer']);
        $oltId = (int) $request->input('olt_id');
        $max   = 128;

        $rows = OnuData::where('olt_device_id', $oltId)
            ->selectRaw('port, COUNT(*) as registered, MAX(tx_pon) as tx_pon')
            ->groupBy('port')
            ->get();

        $ports = $rows->map(fn ($r) => [
            'port'       => $r->port,
            'registered' => (int) $r->registered,
            'empty'      => max(0, $max - (int) $r->registered),
            'max'        => $max,
            'tx_pon'     => $r->tx_pon !== null ? round((float) $r->tx_pon, 3) : null,
        ])->sortBy('port', SORT_NATURAL)->values();

        $olt = OltDevice::on('mysql')->find($oltId) ?? OltDevice::find($oltId);

        return response()->json([
            'success'          => true,
            'olt'              => $olt->name ?? ('OLT #' . $oltId),
            'max_per_pon'      => $max,
            'ports'            => $ports,
            'pon_count'        => $ports->count(),
            'total_registered' => $ports->sum('registered'),
            'total_empty'      => $ports->sum('empty'),
        ]);
    }

    /**
     * AJAX: cek TX PON (TxPower OLT) live untuk 1 PON port via Telnet (READ-ONLY
     * dari sisi OLT) → simpan hasil ke onu_data semua ONU di port itu. GPON ZTE saja.
     * Dipakai tombol "Cek PON" di modal Report PON.
     */
    public function checkPon(Request $request)
    {
        $request->validate([
            'olt_id' => 'required|integer',
            'port'   => 'required|string|max:30',
        ]);
        $oltId = (int) $request->input('olt_id');
        $port  = trim((string) $request->input('port'));

        $olt = OltDevice::on('mysql')->find($oltId);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT tidak ditemukan.']);
        }
        if (strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Cek PON hanya tersedia untuk OLT ZTE GPON.']);
        }
        if (empty($olt->host) || empty($olt->username) || empty($olt->password)) {
            return response()->json(['success' => false, 'message' => 'Kredensial Telnet OLT belum lengkap.']);
        }

        $dev = clone $olt;
        $dev->connection_type = 'telnet';
        $svc = new OltService();
        if (!$svc->connect($dev)) {
            return response()->json(['success' => false, 'message' => 'Gagal telnet ke OLT: ' . $svc->getLastError()]);
        }
        try {
            $tx = $svc->getOltPonTxPower($port);
        } finally {
            $svc->disconnect();
        }

        if ($tx === null) {
            return response()->json(['success' => false, 'message' => 'OLT tidak mengembalikan TxPower untuk PON ini (mungkin N/A atau port tidak aktif).']);
        }

        $tx = round((float) $tx, 3);
        // Simpan ke semua ONU pada port ini agar tabel & kolom TX PON ikut ter-update.
        OnuData::where('olt_device_id', $oltId)->where('port', $port)
            ->update(['tx_pon' => $tx, 'last_synced_at' => now()]);

        return response()->json(['success' => true, 'port' => $port, 'tx_pon' => $tx]);
    }

    /**
     * AJAX: ambil default parameter provisioning ONU (dari PON lama) untuk PRE-FILL
     * form "Pindah PON": profile/tcont/gemport/service-port/vport/vlan/user-vlan/
     * service + PPPoE user/pass + type/name/SN. READ-ONLY (telnet). GPON ZTE saja.
     */
    public function movePonInfo(OnuData $onu)
    {
        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT untuk ONU ini tidak ditemukan.']);
        }
        if (strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Pindah PON hanya tersedia untuk OLT ZTE GPON.']);
        }

        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) return $err;
        try {
            $info = $svc->getOnuProvisionInfo((string) $onu->port, (string) $onu->onu_id);
        } finally {
            $svc->disconnect();
        }

        // Daftar port PON (distinct dari DB) pada OLT ini → dropdown "Port PON baru".
        $ports = OnuData::where('olt_device_id', $onu->olt_device_id)
            ->whereNotNull('port')->where('port', '!=', '')->where('port', '!=', '?')
            ->distinct()->pluck('port')
            ->sort(fn($a, $b) => strnatcmp($a, $b))->values()->all();

        // Data pelanggan tertaut (untuk auto-fill OMCI PPPoE). Cari di KEDUA DB
        // (tautan bisa dibuat di A maupun B — OLT id identik lintas-DB).
        $customer = null;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $c = Customer::on($conn)
                    ->where('olt_device_id', $onu->olt_device_id)
                    ->where('olt_port', $onu->port)->where('olt_ont_id', $onu->onu_id)
                    ->first(['name', 'pppoe_username', 'pppoe_password', 'vlan']);
                if ($c) { $customer = $c; break; }
            } catch (\Throwable $e) { /* DB lawan opsional */ }
        }

        return response()->json([
            'success'  => true,
            'olt_id'   => $onu->olt_device_id,
            'olt'      => $olt->name,
            'old_port' => $onu->port,
            'old_id'   => $onu->onu_id,
            'sn'       => $onu->serial_number,
            'type'     => $onu->onu_type ?: 'ALL',
            'name'     => $onu->onu_name ?: ($onu->clean_description ?: ''),
            'defaults' => $info,
            'ports'    => $ports,
            // Auto-fill OMCI: PPPoE dari pelanggan; VLAN fallback ke VLAN config PON.
            'customer' => $customer ? [
                'pppoe_username' => $customer->pppoe_username,
                'pppoe_password' => $customer->pppoe_password,
                'vlan'           => $customer->vlan ?: ($info['vlan'] ?? null),
            ] : ['pppoe_username' => null, 'pppoe_password' => null, 'vlan' => $info['vlan'] ?? null],
        ]);
    }

    /**
     * AJAX: DETAIL KONFIGURASI ONU (CONFIG-CHANGING). Dua mode:
     *  - 'keep' (edit): terapkan ulang konfigurasi pada PON & ONU-ID yang SAMA
     *    (boleh ganti SN — kasus ganti perangkat ONU).
     *  - 'move' (pindah): hapus dari PON lama, daftar ulang di PON baru (ONU-ID kosong).
     * Semua parameter WAJIB. GPON ZTE saja. Same-OLT.
     */
    public function movePon(Request $request, OnuData $onu)
    {
        $data = $request->validate([
            'mode'            => ['nullable', 'in:keep,move'],
            'new_port'        => ['required', 'string', 'max:30'],
            'new_id'          => ['required', 'integer', 'min:1', 'max:128'],
            'sn'              => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9]{8,}$/'],
            'type'            => ['required', 'string', 'max:64'],
            'name'            => ['required', 'string', 'max:64'],
            'profile'         => ['required', 'string', 'max:64'],
            'tcont'           => ['required', 'integer', 'min:0'],
            'gemport'         => ['required', 'integer', 'min:0'],
            'service_port'    => ['required', 'integer', 'min:0'],
            'vport'           => ['required', 'integer', 'min:0'],
            'service'         => ['required', 'integer', 'min:0'],
            'vlan'            => ['required', 'integer', 'min:1', 'max:4094'],
            'user_vlan'       => ['required', 'integer', 'min:1', 'max:4094'],
            // OMCI opsional (pon-onu-mng) — diterapkan setelah register bila diisi.
            'omci'                  => ['nullable', 'array'],
            'omci.pppoe'            => ['nullable', 'array'],
            'omci.pppoe.username'   => ['nullable', 'string', 'max:100'],
            'omci.pppoe.password'   => ['nullable', 'string', 'max:100'],
            'omci.pppoe.vlan'       => ['nullable', 'integer', 'min:1', 'max:4094'],
            'omci.wan'              => ['nullable', 'array'],
            'omci.wan.mode'         => ['nullable', 'in:dhcp,static'],
            'omci.wan.vlan'         => ['nullable', 'integer', 'min:1', 'max:4094'],
            'omci.wan.ip'           => ['nullable', 'string', 'max:45'],
            'omci.wan.mask'         => ['nullable', 'string', 'max:45'],
            'omci.wan.gateway'      => ['nullable', 'string', 'max:45'],
            'omci.wlan'             => ['nullable', 'array'],
            'omci.wlan.ssid'        => ['nullable', 'string', 'max:64'],
            'omci.wlan.password'    => ['nullable', 'string', 'max:64'],
            'omci.tr069'                 => ['nullable', 'array'],
            'omci.tr069.url'             => ['nullable', 'string', 'max:200'],
            'omci.tr069.username'        => ['nullable', 'string', 'max:100'],
            'omci.tr069.password'        => ['nullable', 'string', 'max:100'],
            'omci.tr069.periodic_inform' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'omci.remote'           => ['nullable', 'boolean'],
        ], [
            'sn.regex' => 'SN harus 8+ karakter alfanumerik (tanpa spasi/simbol).',
        ]);

        $olt = OltDevice::on($onu->getConnectionName())->find($onu->olt_device_id);
        if ($olt && strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Fitur ini hanya tersedia untuk OLT ZTE GPON.']);
        }

        $mode    = $data['mode'] ?? 'keep';
        $newPort = trim($data['new_port']);
        $newId   = (string) $data['new_id'];
        $oldPort = (string) $onu->port;
        $oldId   = (string) $onu->onu_id;
        $sn      = strtoupper(trim($data['sn']));
        $type    = trim($data['type']) ?: 'ALL';
        $isMove  = ($mode === 'move');

        if ($isMove && $newPort === $oldPort && $newId === $oldId) {
            return response()->json(['success' => false, 'message' => 'PON & ONU-ID tujuan sama dengan yang lama. Gunakan mode "Tetap di PON ini" untuk sekadar edit konfigurasi.']);
        }
        // Mode edit: paksa target = slot lama (abaikan perubahan port/id dari klien).
        if (!$isMove) { $newPort = $oldPort; $newId = $oldId; }

        // Telnet bisa lambat (register + unregister + wr) → longgarkan batas waktu.
        @set_time_limit(300);

        [$svc, $err] = $this->connectOltForOnu($onu);
        if ($err) return $err;

        // Helper daftar ONU dgn parameter form. $regSn dibedakan supaya rollback bisa
        // pakai SN LAMA (kalau di mode edit user ganti SN, rollback ke SN semula).
        $doRegister = fn(string $port, string $id, string $regSn) => $svc->registerOnt(
            $port, $id, $regSn, $type, (string) $data['name'],
            (int) $data['gemport'], (int) $data['service_port'], (int) $data['vport'],
            (int) $data['vlan'], (int) $data['user_vlan'], (int) $data['tcont'],
            (string) $data['profile'], (int) $data['service'], '', ''
        );
        $oldSn = (string) ($onu->serial_number ?: $sn);
        $omciRes = null;

        try {
            // 1) HAPUS DULU konfigurasi slot lama (lepas binding SN). WAJIB sebelum
            //    daftar ulang: ZTE menolak SN sama di dua tempat & memastikan konfig
            //    lama benar-benar terhapus. Di mode edit slot lama == slot target.
            $unreg = $svc->unregisterOnt($oldPort, $oldId);
            if (empty($unreg['success'])) {
                return response()->json([
                    'success' => false,
                    'message' => ($isMove ? 'Gagal menghapus konfigurasi PON lama — dibatalkan.' : 'Gagal menghapus konfigurasi lama untuk diterapkan ulang — dibatalkan.')
                        . ' ' . ($unreg['message'] ?? ''),
                    'output'  => $unreg['output'] ?? '',
                ]);
            }
            $svc->sendCommand('end', 5); // kembali ke enable mode sebelum register

            // 2) Daftarkan ONU di slot target dgn parameter + SN terpilih.
            $reg = $doRegister($newPort, $newId, $sn);
            if (empty($reg['success'])) {
                // Rollback best-effort ke slot lama + SN lama.
                $svc->sendCommand('end', 5);
                $rollback = $doRegister($oldPort, $oldId, $oldSn);
                return response()->json([
                    'success' => false,
                    'message' => ($isMove ? 'Gagal mendaftar di PON baru.' : 'Gagal menerapkan konfigurasi.')
                        . ' Konfigurasi dikembalikan ke kondisi lama '
                        . (!empty($rollback['success']) ? '(berhasil).' : '(GAGAL — cek manual di OLT!).')
                        . ' ' . ($reg['message'] ?? ''),
                    'output'  => trim("=== Hapus slot lama ===\n" . ($unreg['output'] ?? '')
                        . "\n\n=== Register slot target (GAGAL) ===\n" . ($reg['output'] ?? '')
                        . "\n\n=== Rollback ===\n" . ($rollback['output'] ?? '')),
                ]);
            }

            // 2b) OMCI (opsional): terapkan pon-onu-mng setelah register sukses.
            //     Kegagalan OMCI TIDAK membatalkan register (ONU sudah aktif).
            $omci = $data['omci'] ?? null;
            if (is_array($omci) && !empty($omci)) {
                $svc->sendCommand('end', 5);
                $omciRes = $svc->configureOnuOmci($newPort, $newId, $omci);
            }
        } finally {
            $svc->disconnect();
        }

        // 3) Sinkronkan cache DB monitoring: baris ONU lama → baris target.
        OnuData::where('olt_device_id', $onu->olt_device_id)
            ->where('port', $oldPort)->where('onu_id', $oldId)->delete();
        OnuData::updateOrCreate(
            ['olt_device_id' => $onu->olt_device_id, 'port' => $newPort, 'onu_id' => $newId],
            [
                'serial_number'  => $sn,
                'onu_name'       => $data['name'] ?: $onu->onu_name,
                'onu_type'       => $type,
                'status'         => 'online',
                'last_synced_at' => now(),
            ]
        );

        // 4) Ikutkan tautan pelanggan/calon pelanggan ke slot target + SN baru (kedua DB).
        if ($isMove || $sn !== $oldSn) {
            foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
                try {
                    Customer::on($conn)
                        ->where('olt_device_id', $onu->olt_device_id)
                        ->where('olt_port', $oldPort)->where('olt_ont_id', $oldId)
                        ->update(['olt_port' => $newPort, 'olt_ont_id' => $newId, 'olt_sn' => $sn]);
                } catch (\Throwable $e) {
                    \Log::warning("[movePon] relink customer {$conn}: " . $e->getMessage());
                }
            }
        }

        $snNote = $sn !== $oldSn ? " · SN {$oldSn} → {$sn}" : '';
        if ($isMove) {
            \App\Services\ActivityLogger::log('olt', 'onu_move_pon',
                "Pindah PON ONU {$sn}: {$oldPort}:{$oldId} → {$newPort}:{$newId} (OLT #{$onu->olt_device_id}){$snNote}");
            $message = "ONU berhasil dipindah ke {$newPort}:{$newId}. Konfigurasi PON lama ({$oldPort}:{$oldId}) sudah dihapus.";
        } else {
            \App\Services\ActivityLogger::log('olt', 'onu_edit_config',
                "Edit konfigurasi ONU {$newPort}:{$newId} (OLT #{$onu->olt_device_id}){$snNote}");
            $message = "Konfigurasi ONU {$newPort}:{$newId} berhasil diterapkan." . ($snNote ? " SN diganti ke {$sn}." : '');
        }
        // Catatan hasil OMCI (bila diterapkan).
        if (is_array($omciRes)) {
            $message .= empty($omciRes['success'])
                ? ' PERINGATAN: OMCI sebagian/seluruhnya ditolak OLT — cek output.'
                : ' OMCI berhasil diterapkan.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'output'  => trim("=== Hapus slot lama ===\n" . ($unreg['output'] ?? '')
                . "\n\n=== Register slot target ===\n" . ($reg['output'] ?? '')
                . (is_array($omciRes) ? "\n\n=== OMCI (pon-onu-mng) ===\n" . ($omciRes['output'] ?? '') : '')),
        ]);
    }

    /** Sinkron cache DB monitoring + relink pelanggan setelah ONU dipindah PON. */
    private function syncMovedOnuDb(OnuData $onu, string $oldPort, string $oldId, string $newPort, string $newId, string $type, ?string $name): void
    {
        OnuData::where('olt_device_id', $onu->olt_device_id)
            ->where('port', $oldPort)->where('onu_id', $oldId)->delete();
        OnuData::updateOrCreate(
            ['olt_device_id' => $onu->olt_device_id, 'port' => $newPort, 'onu_id' => $newId],
            [
                'serial_number'  => strtoupper((string) $onu->serial_number),
                'onu_name'       => $name ?: $onu->onu_name,
                'onu_type'       => $type,
                'status'         => 'online',
                'last_synced_at' => now(),
            ]
        );
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                Customer::on($conn)
                    ->where('olt_device_id', $onu->olt_device_id)
                    ->where('olt_port', $oldPort)->where('olt_ont_id', $oldId)
                    ->update(['olt_port' => $newPort, 'olt_ont_id' => $newId]);
            } catch (\Throwable $e) {
                \Log::warning("[movePonBulk] relink customer {$conn}: " . $e->getMessage());
            }
        }
    }

    /**
     * AJAX: PINDAH PON MASSAL (CONFIG-CHANGING). Untuk tiap ONU terpilih (harus 1 OLT
     * ZTE yang sama): hapus konfig PON lama → daftar ulang di PON tujuan dgn ONU-ID
     * kosong otomatis, parameter dari konfig PON lama masing-masing (profile default
     * PANDAWA). Berjalan berurutan dalam 1 sesi telnet.
     */
    public function movePonBulk(Request $request)
    {
        $data = $request->validate([
            'ids'      => ['required', 'array', 'min:1', 'max:100'],
            'ids.*'    => ['integer'],
            'new_port' => ['required', 'string', 'max:30'],
        ]);
        $newPort = trim($data['new_port']);

        $onus = OnuData::whereIn('id', $data['ids'])->get();
        if ($onus->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'ONU terpilih tidak ditemukan.']);
        }
        $oltIds = $onus->pluck('olt_device_id')->unique();
        if ($oltIds->count() > 1) {
            return response()->json(['success' => false, 'message' => 'ONU terpilih berada di OLT berbeda. Pilih hanya ONU dalam satu OLT.']);
        }
        $oltId = (int) $oltIds->first();

        $olt = OltDevice::on('mysql')->find($oltId);
        if (!$olt) {
            return response()->json(['success' => false, 'message' => 'OLT tidak ditemukan.']);
        }
        if (strcasecmp($olt->brand ?? '', 'hsgq') === 0) {
            return response()->json(['success' => false, 'message' => 'Pindah PON hanya tersedia untuk OLT ZTE GPON.']);
        }
        if (empty($olt->host) || empty($olt->username) || empty($olt->password)) {
            return response()->json(['success' => false, 'message' => 'Kredensial Telnet OLT belum lengkap.']);
        }

        @set_time_limit(600);

        $dev = clone $olt;
        $dev->connection_type = 'telnet';
        $svc = new OltService();
        $svc->setPersistent(true);
        if (!$svc->connect($dev)) {
            return response()->json(['success' => false, 'message' => 'Gagal telnet ke OLT: ' . $svc->getLastError()]);
        }

        $results = [];
        $okCount = 0;
        try {
            // ONU-ID terpakai di PON tujuan (sekali baca) + pointer ID kosong.
            $usedSet = array_flip($svc->getUsedOnuIds($newPort));
            $nextFree = function () use (&$usedSet): ?int {
                for ($i = 1; $i <= 128; $i++) {
                    if (!isset($usedSet[$i])) { $usedSet[$i] = true; return $i; }
                }
                return null;
            };

            foreach ($onus as $onu) {
                $oldPort = (string) $onu->port;
                $oldId   = (string) $onu->onu_id;
                $from    = "{$oldPort}:{$oldId}";
                $sn      = (string) $onu->serial_number;

                if ($oldPort === $newPort) {
                    $results[] = ['ok' => false, 'from' => $from, 'to' => null, 'message' => 'sudah di PON tujuan, dilewati'];
                    continue;
                }
                if ($sn === '') {
                    $results[] = ['ok' => false, 'from' => $from, 'to' => null, 'message' => 'SN kosong, dilewati'];
                    continue;
                }

                // Parameter dari konfig PON lama (profile default PANDAWA).
                $info    = $svc->getOnuProvisionInfo($oldPort, $oldId);
                $vlan    = $info['vlan'] ?? null;
                if (empty($vlan)) {
                    $results[] = ['ok' => false, 'from' => $from, 'to' => null, 'message' => 'VLAN PON lama tak terbaca, dilewati'];
                    continue;
                }
                $type    = $onu->onu_type ?: 'ALL';
                $profile = $info['profile'] ?: 'PANDAWA';
                $tcont   = (int) ($info['tcont'] ?? 1) ?: 1;
                $gemport = (int) ($info['gemport'] ?? 1) ?: 1;
                $sp      = (int) ($info['service_port'] ?? 1) ?: 1;
                $vport   = (int) ($info['vport'] ?? 1) ?: 1;
                $service = (int) ($info['service'] ?? 1) ?: 1;
                $uvlan   = (int) ($info['user_vlan'] ?? $vlan) ?: (int) $vlan;
                $name    = $onu->onu_name ?: '';

                $newId = $nextFree();
                if ($newId === null) {
                    $results[] = ['ok' => false, 'from' => $from, 'to' => null, 'message' => 'PON tujuan penuh (tak ada ONU-ID kosong)'];
                    continue;
                }

                // 1) Hapus konfig PON lama.
                $unreg = $svc->unregisterOnt($oldPort, $oldId);
                if (empty($unreg['success'])) {
                    unset($usedSet[$newId]); // kembalikan id yang tadi dialokasikan
                    $results[] = ['ok' => false, 'from' => $from, 'to' => null, 'message' => 'gagal hapus PON lama: ' . ($unreg['message'] ?? '')];
                    continue;
                }
                $svc->sendCommand('end', 5);

                // 2) Daftar ulang di PON tujuan.
                $reg = $svc->registerOnt(
                    $newPort, (string) $newId, $sn, $type, $name,
                    $gemport, $sp, $vport, (int) $vlan, $uvlan, $tcont, $profile, $service, '', ''
                );
                if (empty($reg['success'])) {
                    // Rollback ke PON lama (best-effort).
                    $svc->sendCommand('end', 5);
                    $rollback = $svc->registerOnt(
                        $oldPort, $oldId, $sn, $type, $name,
                        $gemport, $sp, $vport, (int) $vlan, $uvlan, $tcont, $profile, $service, '', ''
                    );
                    unset($usedSet[$newId]);
                    $results[] = ['ok' => false, 'from' => $from, 'to' => "{$newPort}:{$newId}",
                        'message' => 'gagal daftar di PON tujuan; rollback ' . (!empty($rollback['success']) ? 'OK' : 'GAGAL — cek manual')];
                    continue;
                }
                $svc->sendCommand('end', 5);

                // 3) DB sync + relink.
                $this->syncMovedOnuDb($onu, $oldPort, $oldId, $newPort, (string) $newId, $type, $name);
                $okCount++;
                $results[] = ['ok' => true, 'from' => $from, 'to' => "{$newPort}:{$newId}", 'message' => 'OK'];
            }
        } finally {
            $svc->disconnect();
        }

        \App\Services\ActivityLogger::log(
            'olt', 'onu_move_pon_bulk',
            "Pindah PON massal ke {$newPort} (OLT #{$oltId}): {$okCount}/{$onus->count()} berhasil."
        );

        return response()->json([
            'success' => $okCount > 0,
            'message' => "Pindah PON massal selesai: {$okCount} dari {$onus->count()} ONU berhasil dipindah ke {$newPort}.",
            'results' => $results,
        ]);
    }

    /** Simpan interval sync ringan (menit) + jam full sync harian ke pengaturan. */
    public function saveSyncInterval(Request $request)
    {
        $data = $request->validate([
            'interval_minutes' => 'required|integer|min:1|max:1440',
            'full_sync_time'   => 'required|date_format:H:i',
        ], [
            'interval_minutes.*' => 'Interval harus 1–1440 menit.',
            'full_sync_time.*'   => 'Jam full sync harus format HH:MM (mis. 03:00).',
        ]);
        \App\Models\Setting::set(
            'onu_sync_interval_minutes', (string) $data['interval_minutes'],
            'Interval sinkronisasi RX ONU (menit)', 'number', 'monitoring'
        );
        \App\Models\Setting::set(
            'onu_full_sync_time', $data['full_sync_time'],
            'Jam full sync ONU harian (SN/nama)', 'text', 'monitoring'
        );
        return back()->with('success', "Tersimpan. Sync RX tiap {$data['interval_minutes']} menit, full sync harian jam {$data['full_sync_time']}. Berlaku pada siklus berikutnya.");
    }

    /**
     * AJAX: cari pelanggan (nama / ID pelanggan / PPPoE username) untuk modal
     * "Tautkan Pelanggan" & combobox "Tautkan ke Pelanggan" di form Register ONU.
     * Customer memakai koneksi DB aktif (mysql / mysql_b sesuai perusahaan).
     * `full=1` → sertakan data teknis (PPPoE/VLAN) utk auto-isi form Register ONU.
     */
    public function customerSearch(Request $request)
    {
        $q    = trim((string) $request->input('q', ''));
        $full = $request->boolean('full');
        $rows = Customer::query()
            ->when($q !== '', fn($w) => $w->where(fn($s) => $s
                ->where('name', 'like', "%{$q}%")
                ->orWhere('customer_id', 'like', "%{$q}%")
                ->orWhere('pppoe_username', 'like', "%{$q}%")))
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'customer_id', 'address', 'status', 'pppoe_username', 'pppoe_password', 'vlan', 'olt_device_id', 'olt_port', 'olt_ont_id']);

        return response()->json($rows->map(fn($c) => array_merge([
            'id'             => $c->id,
            'name'           => $c->name,
            'customer_id'    => $c->customer_id,
            'address'        => $c->address,
            'status'         => $c->status,
            'pppoe_username' => $c->pppoe_username,
            // Tandai kalau pelanggan sudah tertaut ke ONU lain.
            'linked'         => $c->olt_device_id ? (($c->olt_port ?? '') . ':' . ($c->olt_ont_id ?? '')) : null,
        ], $full ? [
            'pppoe_password' => $c->pppoe_password,
            'vlan'           => $c->vlan,
        ] : [])));
    }

    /** AJAX: tautkan pelanggan ke ONU (set olt_device_id/port/ont_id pelanggan). */
    public function linkCustomer(Request $request, OnuData $onu)
    {
        $data = $request->validate(['customer_id' => 'required|integer']);

        $customer = Customer::find($data['customer_id']);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Pelanggan tidak ditemukan.']);
        }

        // Lepas tautan pelanggan lain yang mungkin masih menempel di ONU ini
        // (1 ONU = 1 pelanggan) agar tidak dobel.
        Customer::where('olt_device_id', $onu->olt_device_id)
            ->where('olt_port', $onu->port)
            ->where('olt_ont_id', $onu->onu_id)
            ->where('id', '!=', $customer->id)
            ->update(['olt_device_id' => null, 'olt_port' => null, 'olt_ont_id' => null]);

        $customer->update([
            'olt_device_id' => $onu->olt_device_id,
            'olt_port'      => $onu->port,
            'olt_ont_id'    => $onu->onu_id,
        ]);

        return response()->json([
            'success'  => true,
            'message'  => "Pelanggan {$customer->name} ditautkan ke ONU {$onu->port}:{$onu->onu_id}.",
            'customer' => ['name' => $customer->name, 'customer_id' => $customer->customer_id],
        ]);
    }

    /** AJAX: status progres sinkronisasi ONU (dipoll halaman Monitoring ONU). */
    public function syncStatus()
    {
        return response()->json(\Illuminate\Support\Facades\Cache::get(FetchOnuDataJob::STATUS_KEY) ?: ['status' => 'idle']);
    }

    public function sync(Request $request)
    {
        $oltId = $request->input('olt_id') ? (int) $request->input('olt_id') : null;
        $port  = trim((string) $request->input('port', '')) ?: null;

        // Sync per port wajib pilih OLT (tak masuk akal "semua OLT, port X").
        if ($port && !$oltId) $port = null;

        $oltName = $oltId ? (OltDevice::find($oltId)?->name ?? 'OLT terpilih') : 'semua OLT';
        $label   = $port ? "{$oltName} port {$port}" : $oltName;

        // Tandai "queued" supaya indikator progres langsung muncul di halaman.
        \Illuminate\Support\Facades\Cache::put(FetchOnuDataJob::STATUS_KEY, [
            'status' => 'queued', 'total_olt' => 0, 'done_olt' => 0,
            'current' => $label, 'synced' => 0,
            'started_at' => now()->toDateTimeString(), 'at' => now()->toDateTimeString(),
        ], 900);

        // Jalankan SETELAH response dikirim (dispatchAfterResponse): sync berjalan
        // di proses PHP yang sama begitu halaman selesai dibalas — TIDAK butuh
        // `queue:work` (di server sering tak ada worker → job antrian "database"
        // mengendap & sync tak pernah jalan; terutama terasa di OLT HSGQ yg lambat).
        // Untuk driver 'sync' dispatchAfterResponse tetap jalan pasca-response.
        // Job sendiri melepas time-limit (set_time_limit(0)) agar sync HSGQ yg
        // lama tak terpotong max_execution_time.
        FetchOnuDataJob::dispatchAfterResponse($oltId, false, $port);
        return back()->with('success', "Sinkronisasi ONU dari {$label} dimulai. Data diperbarui dalam beberapa menit — muat ulang halaman untuk melihat hasilnya.");
    }

    /** AJAX: daftar port (distinct dari DB) untuk dropdown "Sync per port". */
    public function oltPorts(Request $request)
    {
        $oltId = (int) $request->input('olt_id');
        if (!$oltId) return response()->json([]);
        $ports = OnuData::where('olt_device_id', $oltId)
            ->whereNotNull('port')->where('port', '!=', '')->where('port', '!=', '?')
            ->distinct()->pluck('port')
            ->sort(fn($a, $b) => strnatcmp($a, $b))->values();
        return response()->json($ports);
    }

    private function loadCustomers(\Illuminate\Support\Collection $onus): void
    {
        if ($onus->isEmpty()) return;

        // OnuData SHARED (pin mysql) tapi Customer PER-DB. OLT di-mirror dgn id
        // identik A&B → kunci olt_device_id+port+onu_id konsisten lintas-DB.
        // Cari pelanggan tertaut di KEDUA DB supaya tautan (nama+zona) yang dibuat
        // di Perusahaan A juga muncul saat dilihat dari B, dan sebaliknya.
        $match = function ($q) use ($onus) {
            foreach ($onus as $onu) {
                $q->orWhere(function ($q2) use ($onu) {
                    $q2->where('olt_device_id', $onu->olt_device_id)
                       ->where('olt_port', $onu->port)
                       ->where('olt_ont_id', $onu->onu_id);
                });
            }
        };
        $key = fn($c) => $c->olt_device_id . '_' . $c->olt_port . '_' . $c->olt_ont_id;

        $current = config('database.default');
        $other   = $current === \App\Services\CompanyContext::CONNECTION_B
            ? \App\Services\CompanyContext::CONNECTION_A
            : \App\Services\CompanyContext::CONNECTION_B;

        $fromCurrent = Customer::on($current)->with('zone')->where($match)->get()->keyBy($key);
        $fromOther   = collect();
        try {
            $fromOther = Customer::on($other)->with('zone')->where($match)->get()->keyBy($key);
        } catch (\Throwable $e) {
            \Log::warning('[OnuMonitor] loadCustomers DB lawan gagal: ' . $e->getMessage());
        }

        $onus->each(function ($onu) use ($fromCurrent, $fromOther, $key) {
            $k = $onu->olt_device_id . '_' . $onu->port . '_' . $onu->onu_id;
            // Prioritas pelanggan di DB perusahaan aktif; fallback ke DB lawan.
            $onu->setRelation('customer', $fromCurrent->get($k) ?? $fromOther->get($k));
        });
    }

    /** Query dasar daftar ONU (LEFT JOIN olt_devices → olt_name/olt_brand). */
    private function baseOnuQuery()
    {
        return OnuData::with(['oltDevice'])
            ->leftJoin('olt_devices', 'olt_devices.id', '=', 'onu_data.olt_device_id')
            ->select('onu_data.*', 'olt_devices.name as olt_name', 'olt_devices.brand as olt_brand');
    }

    /** Terapkan SEMUA filter halaman (dipakai index & export supaya identik). */
    private function applyOnuFilters($q, Request $request)
    {
        if ($oltId = $request->input('olt_id')) {
            $q->where('onu_data.olt_device_id', $oltId);
        }
        if ($status = $request->input('status')) {
            // 'online'/'offline' → kolom status. Selain itu = detail PHASE
            // (los, dyingGasp, working, authFailed, logging, syncMib, unknown).
            if (in_array($status, ['online', 'offline'], true)) {
                $q->where('onu_data.status', $status);
            } else {
                $q->whereRaw('LOWER(onu_data.phase) = ?', [strtolower($status)]);
            }
        }
        // Filter Card (segmen tengah port = slot) & PON (segmen akhir port).
        // Port format "shelf/card/pon" mis. 1/3/2 → card=3, pon=2.
        $card = trim((string) $request->input('card', ''));
        $pon  = trim((string) $request->input('pon', ''));
        if ($card !== '' && $pon !== '') {
            $q->where('onu_data.port', 'like', "%/{$card}/{$pon}");
        } elseif ($card !== '') {
            $q->where('onu_data.port', 'like', "%/{$card}/%");
        } elseif ($pon !== '') {
            $q->where('onu_data.port', 'like', "%/{$pon}");
        } elseif ($port = trim((string) $request->input('port', ''))) {
            $q->where('onu_data.port', 'like', "%{$port}%");
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('onu_data.serial_number', 'like', "%{$search}%")
                  ->orWhere('onu_data.description', 'like', "%{$search}%")
                  ->orWhere('onu_data.onu_name', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%")
                                                        ->orWhere('customer_id', 'like', "%{$search}%"));
            });
        }
        // Filter "Sinyal Lemah" (dari klik kartu statistik). Ambang bisa diatur
        // via query rx_min — SAMA dengan getStats() supaya jumlah kartu == baris terfilter.
        if ($request->input('signal') === 'weak') {
            $q->whereNotNull('onu_data.rx_power')->where('onu_data.rx_power', '<', $this->weakSignalThreshold($request));
        }
        return $q;
    }

    /** Urutan tampilan: per OLT → segmen port (shelf/slot/port) numerik → ONU-ID. */
    private function applyOnuOrder($q)
    {
        return $q->orderBy('olt_devices.name')
                 ->orderByRaw("CAST(SUBSTRING_INDEX(onu_data.port, '/', 1) AS UNSIGNED)")
                 ->orderByRaw("CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(onu_data.port, '/', 2), '/', -1) AS UNSIGNED)")
                 ->orderByRaw("CAST(SUBSTRING_INDEX(onu_data.port, '/', -1) AS UNSIGNED)")
                 ->orderByRaw("CAST(onu_data.onu_id AS UNSIGNED)");
    }

    /** Ambil koleksi ONU terfilter + resolusi pelanggan (dipakai export Excel & PDF). */
    private function collectFilteredOnus(Request $request): \Illuminate\Support\Collection
    {
        $q = $this->baseOnuQuery();
        $this->applyOnuFilters($q, $request);
        $onus = $this->applyOnuOrder($q)->get();
        $this->loadCustomers($onus);
        return $onus;
    }

    /** Ringkasan filter aktif untuk judul export. */
    private function onuFilterLabel(Request $request): string
    {
        $parts = [];
        if ($oltId = $request->input('olt_id')) {
            $parts[] = 'OLT: ' . (OltDevice::on('mysql')->where('id', $oltId)->value('name') ?? ('#' . $oltId));
        }
        if ($status = $request->input('status'))  $parts[] = 'Status: ' . $status;
        if ($card = trim((string) $request->input('card', '')))  $parts[] = 'Card: ' . $card;
        if ($pon = trim((string) $request->input('pon', '')))    $parts[] = 'PON: ' . $pon;
        if ($port = trim((string) $request->input('port', '')))  $parts[] = 'Port: ' . $port;
        if ($request->input('signal') === 'weak')                $parts[] = 'Sinyal Lemah (RX < ' . rtrim(rtrim(number_format($this->weakSignalThreshold($request), 1, '.', ''), '0'), '.') . ' dBm)';
        if ($search = trim((string) $request->input('search', ''))) $parts[] = 'Cari: "' . $search . '"';
        return $parts ? implode(' · ', $parts) : 'Semua ONU';
    }

    /** Export Excel daftar ONU sesuai filter yang ditampilkan. */
    public function exportExcel(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $onus  = $this->collectFilteredOnus($request);
        $label = $this->onuFilterLabel($request);
        $file  = 'monitoring-onu-' . now()->format('Ymd-Hi') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\OnuExport($onus, $label),
            $file
        );
    }

    /** Export PDF daftar ONU sesuai filter yang ditampilkan. */
    public function exportPdf(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $onus  = $this->collectFilteredOnus($request);
        $label = $this->onuFilterLabel($request);
        $file  = 'monitoring-onu-' . now()->format('Ymd-Hi') . '.pdf';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('monitoring.onu.export-pdf', [
            'onus'        => $onus,
            'label'       => $label,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($file);
    }

    private function getStats(?string $oltId, float $weakDbm = self::WEAK_SIGNAL_DBM): array
    {
        $base = OnuData::query();
        if ($oltId) $base->where('olt_device_id', $oltId);

        $online  = (clone $base)->where('status', 'online')->count();
        $offline = (clone $base)->where('status', 'offline')->count();
        $total   = (clone $base)->count();
        $noSignal = (clone $base)->whereNotNull('rx_power')->where('rx_power', '<', $weakDbm)->count();

        return compact('total', 'online', 'offline', 'noSignal');
    }
}

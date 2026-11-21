<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CompanyContext;
use Illuminate\Http\Request;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;

/**
 * Konteks pelanggan untuk AI CS Online (dipakai gateway WA CS Online standalone).
 *
 * GET /webhook/cs/customer-context?phone=62xxxx
 * Auth: header x-api-key == config('services.wa_gateway.key').
 *
 * Mengembalikan ringkasan AMAN untuk AI: identitas, paket, status layanan, dan
 * ringkasan tagihan (tunggakan + tagihan belum lunas). TIDAK mengembalikan data
 * sensitif (password PPPoE, dll). Dicari di DB Perusahaan A & B.
 */
class CsContextController extends Controller
{
    private function authorized(Request $request): bool
    {
        $key = $request->header('x-api-key');
        return $key && hash_equals((string) config('services.wa_gateway.key'), (string) $key);
    }

    /**
     * Info PUBLIK untuk calon pelanggan (dipakai AI CS Online): daftar paket,
     * area coverage (zona), dan link form pendaftaran/pasang baru publik.
     * GET /webhook/cs/public-info  (auth x-api-key). Aman — tak ada data pelanggan.
     */
    public function publicInfo(Request $request)
    {
        if (!$this->authorized($request)) {
            return response()->json(['ok' => false, 'msg' => 'Invalid API key'], 403);
        }

        $fmt = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

        // Paket yang ditampilkan ke publik (show_on_landing), ISP (bukan reseller), aktif.
        $packages = \App\Models\Package::where('is_active', true)
            ->whereNull('reseller_id')
            ->where('show_on_landing', true)
            ->orderBy('price')
            ->get(['name', 'price', 'speed_download', 'speed_upload'])
            ->map(fn ($p) => [
                'name'  => $p->name,
                'price' => (float) $p->price,
                'price_text' => $fmt($p->price) . '/bln',
                'speed' => ($p->speed_download ? $p->speed_download . ' Mbps' : null),
            ])->values();

        // Coverage = daftar zona unik (nama area layanan).
        $coverage = \App\Models\Zone::orderBy('name')->pluck('name')
            ->map(fn ($n) => trim((string) $n))->filter()->unique()->values();

        return response()->json([
            'ok'            => true,
            'company'       => setting('company_name', config('app.name')),
            'packages'      => $packages,
            'coverage'      => $coverage,
            'register_url'  => url('/'),   // landing page = form pasang baru publik
        ]);
    }

    public function show(Request $request)
    {
        if (!$this->authorized($request)) {
            return response()->json(['ok' => false, 'msg' => 'Invalid API key'], 403);
        }

        // Terima: phone, ip, customer_id, atau q (generik: salah satu dari ketiganya).
        // Verifikasi CUKUP dengan ID Pelanggan ATAU Nomor HP.
        $phoneRaw = (string) $request->query('phone', '');
        $cid      = trim((string) $request->query('customer_id', ''));
        $q        = trim((string) $request->query('q', ''));

        [$customer, $conn, $phone] = $this->findCustomer($request);
        if ($phone === false) {
            return response()->json(['ok' => false, 'msg' => 'customer_id atau phone wajib'], 422);
        }
        if (!$customer) {
            return response()->json(['ok' => true, 'found' => false, 'phone' => $phone]);
        }

        // Ringkasan tagihan.
        $invoices = $customer->invoices()
            ->whereNotIn('status', ['cancelled'])
            ->orderByDesc('period_start')->limit(6)->get();

        $unpaid = $invoices->whereIn('status', ['unpaid', 'overdue', 'partial']);
        $totalTunggakan = (float) $unpaid->sum(fn ($i) => max(0, $i->total_amount - $i->paid_amount));
        $overdue = $unpaid->filter(fn ($i) => $i->due_date && $i->due_date->lt(now()));

        $fmt = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

        $statusLayanan = $customer->service_status === 'isolir'
            ? 'ISOLIR (terblokir, kemungkinan karena tunggakan)'
            : ($customer->status === 'active' ? 'Aktif' : ($customer->status ?? '-'));

        // Link tagihan: invoice belum lunas TERLAMA (paling perlu dibayar) → URL publik.
        $billLink = null; $billLinkInvoice = null;
        $toPay = $unpaid->sortBy('period_start')->first();
        if ($toPay) {
            try {
                $billLink = $toPay->publicUrl();        // ensurePublicToken + route inv/{token}
                $billLinkInvoice = $toPay->invoice_number;
            } catch (\Throwable $e) { /* abaikan bila gagal generate */ }
        }

        // Status koneksi RADIUS (online/offline dari radacct) — hanya untuk PPPoE admin.
        $radius = ['available' => false, 'online' => false, 'text' => 'Tidak tersedia'];
        try {
            $rad = app(\App\Services\RadiusService::class);
            if ($rad->enabled() && empty($customer->reseller_id) && !empty($customer->pppoe_username)) {
                $st = $rad->userStatus($customer->pppoe_username);
                if ($st['available']) {
                    $radius = [
                        'available' => true,
                        'online'    => (bool) $st['online'],
                        'uptime'    => $st['uptime'] ?? null,
                        'text'      => $st['online']
                            ? ('ONLINE' . (!empty($st['uptime']) ? ' (uptime ' . $st['uptime'] . ')' : ''))
                            : 'OFFLINE (tidak ada sesi aktif)',
                    ];
                }
            }
        } catch (\Throwable $e) { /* radius opsional */ }

        return response()->json([
            'ok'    => true,
            'found' => true,
            'company' => $conn === CompanyContext::CONNECTION_A ? 'A' : 'B',
            // Payload MINIMAL & aman — tanpa data sensitif (IP, alamat, nomor HP,
            // password, koordinat). Hanya yang perlu AI untuk bantu pelanggan ybs.
            'customer' => [
                'name'           => $customer->name,
                'customer_id'    => $customer->customer_id,
                'package'        => $customer->package?->name,
                'zone'           => $customer->zone?->name,
                'status_label'   => $statusLayanan,
                'is_isolir'      => $customer->service_status === 'isolir',
            ],
            'radius' => $radius,
            'billing' => [
                'total_tunggakan'      => $totalTunggakan,
                'total_tunggakan_text' => $fmt($totalTunggakan),
                'jumlah_belum_lunas'   => $unpaid->count(),
                'jumlah_jatuh_tempo'   => $overdue->count(),
                'link_tagihan'         => $billLink,          // URL publik invoice belum lunas (bila ada)
                'link_tagihan_invoice' => $billLinkInvoice,
                'invoices' => $invoices->map(fn ($i) => [
                    'nomor'       => $i->invoice_number,
                    'periode'     => optional($i->period_start)->format('M Y'),
                    'jatuh_tempo' => optional($i->due_date)->format('d/m/Y'),
                    'total'       => (float) $i->total_amount,
                    'total_text'  => $fmt($i->total_amount),
                    'sisa'        => max(0, (float) $i->total_amount - (float) $i->paid_amount),
                    'status'      => $i->status,
                ])->values(),
            ],
        ]);
    }

    /**
     * Cari pelanggan dari query (phone / customer_id / q). Return [customer|null, conn|null, phone|false].
     * phone===false berarti tak ada kriteria.
     */
    private function findCustomer(Request $request): array
    {
        // input() membaca query-string DAN body JSON (POST admin-action kirim via body).
        $phoneRaw = (string) $request->input('phone', '');
        $cid      = trim((string) $request->input('customer_id', ''));
        $q        = trim((string) $request->input('q', ''));
        if ($q !== '') {
            if (preg_match('/^\d{6,15}$/', preg_replace('/\D/', '', $q))) { $phoneRaw = $phoneRaw ?: $q; }
            else { $cid = $cid ?: $q; }
        }
        $phone = $this->normalizePhone($phoneRaw);
        if ($phone === '' && $cid === '') return [null, null, false];

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
            $cust = Customer::on($c)
                ->with(['package:id,name,price', 'zone:id,name'])
                ->where(function ($w) use ($phone, $cid) {
                    if ($phone !== '') $w->orWhere('whatsapp', $phone)
                                         ->orWhere('whatsapp', 'like', '%' . substr($phone, -9));
                    if ($cid !== '')   $w->orWhere('customer_id', $cid);
                })
                ->first();
            if ($cust) return [$cust, $c, $phone];
        }
        return [null, null, $phone];
    }

    /**
     * Buat/ambil pembayaran QRIS (DOKU) untuk invoice belum lunas pelanggan + QR PNG.
     * GET /webhook/cs/pay-qris?q=<id/phone>. Auth x-api-key. HANYA untuk pelanggan
     * terverifikasi (lewat nomor/ID yang dikirim CS Online, yang sudah dikunci).
     */
    public function payQris(Request $request)
    {
        if (!$this->authorized($request)) {
            return response()->json(['ok' => false, 'msg' => 'Invalid API key'], 403);
        }
        [$customer, $conn, $phone] = $this->findCustomer($request);
        if ($phone === false) return response()->json(['ok' => false, 'msg' => 'customer_id atau phone wajib'], 422);
        if (!$customer) return response()->json(['ok' => true, 'found' => false]);

        // Invoice belum lunas TERLAMA.
        $inv = $customer->invoices()
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->orderBy('period_start')->first();
        if (!$inv) {
            return response()->json(['ok' => true, 'found' => true, 'has_unpaid' => false,
                'message' => 'Tidak ada tagihan yang perlu dibayar (sudah lunas).']);
        }

        $fmt = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

        // Buat/ambil QRIS DOKU (idempoten: reuse bila belum expire).
        try {
            // Pastikan konteks koneksi aktif sesuai DB pelanggan.
            \DB::setDefaultConnection($conn);
            $doku = app(\App\Services\DokuService::class);
            $doku->createQris($inv);     // set gateway_payment_url
            $inv->refresh();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[CS payQris] gagal: ' . $e->getMessage());
            return response()->json(['ok' => false, 'found' => true, 'msg' => 'Gagal membuat QRIS: ' . $e->getMessage()]);
        }

        $payUrl = $inv->gateway_payment_url ?: $inv->payUrl();

        // QR PNG (base64) berisi link bayar DOKU — bisa discan membuka halaman pembayaran.
        $qr = null;
        try {
            $qr = (new QRCode(new QROptions([
                'outputType' => QRGdImagePNG::class, 'outputBase64' => false,
                'scale' => 6, 'quietzoneSize' => 2,
            ])))->render($payUrl); // data URI → kita kirim base64 mentah
            // render() dgn outputBase64=false mengembalikan binary; ubah ke base64.
            $qr = base64_encode($qr);
        } catch (\Throwable $e) { $qr = null; }

        return response()->json([
            'ok' => true, 'found' => true, 'has_unpaid' => true,
            'invoice'   => $inv->invoice_number,
            'amount'    => (float) ($inv->total_amount - $inv->paid_amount),
            'amount_text' => $fmt($inv->total_amount - $inv->paid_amount),
            'due_date'  => optional($inv->due_date)->format('d/m/Y'),
            'pay_url'   => $payUrl,
            'qr_base64' => $qr,   // PNG base64 (tanpa prefix) | null
        ]);
    }

    /**
     * AKSI ADMIN dari AI CS Online (whitelist). Saat ini: extend_due (tunda jatuh tempo).
     * POST /webhook/cs/admin-action  { action, q (id/phone), date (Y-m-d) }. Auth x-api-key.
     * Hanya mengubah pending_due_date invoice belum lunas — tak menyentuh nominal/status bayar.
     */
    public function adminAction(Request $request)
    {
        if (!$this->authorized($request)) {
            return response()->json(['ok' => false, 'msg' => 'Invalid API key'], 403);
        }
        $action = (string) $request->input('action', '');
        if ($action !== 'extend_due') {
            return response()->json(['ok' => false, 'msg' => 'Aksi tidak dikenal/diizinkan.'], 422);
        }

        $date = (string) $request->input('date', '');
        try { $d = \Carbon\Carbon::parse($date); } catch (\Throwable $e) { $d = null; }
        if (!$d || $d->lt(today())) {
            return response()->json(['ok' => false, 'msg' => 'Tanggal tidak valid / sudah lewat.'], 422);
        }

        [$customer, $conn, $phone] = $this->findCustomer($request);
        if (!$customer) return response()->json(['ok' => true, 'found' => false, 'msg' => 'Pelanggan tidak ditemukan.']);

        // Invoice belum lunas (semua) → tunda jatuh tempo ke tanggal disetujui.
        $invoices = $customer->invoices()->whereIn('status', ['unpaid', 'overdue', 'partial'])->get();
        if ($invoices->isEmpty()) {
            return response()->json(['ok' => true, 'found' => true, 'changed' => 0,
                'msg' => 'Pelanggan tidak punya tagihan belum lunas.']);
        }

        $ymd = $d->format('Y-m-d');
        $changed = 0;
        foreach ($invoices as $inv) {
            $update = ['pending_due_date' => $ymd];
            if ($inv->due_at) { $update['due_date'] = $ymd; $update['due_at'] = null; }
            if ($inv->status === 'overdue') $update['status'] = 'unpaid';
            $inv->update($update);
            $changed++;
        }

        \Illuminate\Support\Facades\Log::info("[CS adminAction] extend_due cust={$customer->customer_id} ({$customer->name}) → {$ymd}, {$changed} invoice. by=AI-CS");

        return response()->json([
            'ok' => true, 'found' => true, 'changed' => $changed,
            'customer' => $customer->name, 'customer_id' => $customer->customer_id,
            'date' => $d->format('d/m/Y'),
            'msg' => "Jatuh tempo {$changed} tagihan {$customer->name} ditunda ke " . $d->format('d/m/Y') . '.',
        ]);
    }

    /**
     * QUERY DATA untuk ADMIN via AI CS (read-only). Jenis (type):
     *   - customer   : detail 1 pelanggan (tagihan, status, teknis ONU). butuh q.
     *   - onu        : data teknis ONU 1 pelanggan (redaman rx/tx, status). butuh q.
     *   - report     : ringkasan laporan (jumlah pelanggan, isolir, total tunggakan).
     * GET /webhook/cs/admin-query?type=...&q=... (auth x-api-key).
     */
    public function adminQuery(Request $request)
    {
        if (!$this->authorized($request)) {
            return response()->json(['ok' => false, 'msg' => 'Invalid API key'], 403);
        }
        $type = (string) $request->input('type', 'customer');
        $fmt  = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');

        // === LAPORAN RINGKAS (agregat lintas DB A & B) ===
        if ($type === 'report') {
            $totalCust = 0; $aktif = 0; $isolir = 0; $tunggakan = 0.0; $belumLunas = 0;
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
                $totalCust += Customer::on($c)->count();
                $aktif     += Customer::on($c)->where('status', 'active')->count();
                $isolir    += Customer::on($c)->where('service_status', 'isolir')->count();
                $inv = \App\Models\Invoice::on($c)->whereIn('status', ['unpaid', 'overdue', 'partial'])->get(['total_amount', 'paid_amount']);
                $tunggakan  += $inv->sum(fn ($i) => max(0, $i->total_amount - $i->paid_amount));
                $belumLunas += $inv->count();
            }
            return response()->json([
                'ok' => true, 'type' => 'report',
                'report' => [
                    'total_pelanggan'    => $totalCust,
                    'aktif'              => $aktif,
                    'isolir'             => $isolir,
                    'invoice_belum_lunas'=> $belumLunas,
                    'total_tunggakan'    => $tunggakan,
                    'total_tunggakan_text' => $fmt($tunggakan),
                ],
            ]);
        }

        // === TOTAL PEMASUKAN (sum pembayaran) ===
        if ($type === 'income') {
            $period = (string) $request->input('period', 'month'); // month|today|all
            $totalByDb = 0.0; $count = 0;
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
                $q = \App\Models\Payment::on($c);
                if ($period === 'today')      $q->whereDate('paid_at', today());
                elseif ($period === 'month')  $q->whereYear('paid_at', now()->year)->whereMonth('paid_at', now()->month);
                $totalByDb += (float) $q->sum('amount');
                $count     += $q->count();
            }
            $labelMap = ['today' => 'hari ini', 'month' => now()->translatedFormat('F Y'), 'all' => 'keseluruhan'];
            return response()->json([
                'ok' => true, 'type' => 'income', 'period' => $period,
                'period_label' => $labelMap[$period] ?? $period,
                'total' => $totalByDb, 'total_text' => $fmt($totalByDb), 'jumlah_transaksi' => $count,
            ]);
        }

        // === DAFTAR / TOTAL ONU per OLT ===
        if ($type === 'onu_list') {
            $oltName = trim((string) $request->input('olt', ''));
            $rows = [];
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
                $olts = \App\Models\OltDevice::on($c)->get(['id', 'name']);
                foreach ($olts as $olt) {
                    if ($oltName !== '' && stripos($olt->name, $oltName) === false) continue;
                    $base = \App\Models\OnuData::on($c)->where('olt_device_id', $olt->id);
                    $total  = (clone $base)->count();
                    if ($total === 0) continue;
                    $online = (clone $base)->where('status', 'online')->count();
                    $key = $olt->name;
                    if (!isset($rows[$key])) $rows[$key] = ['olt' => $olt->name, 'total' => 0, 'online' => 0];
                    $rows[$key]['total']  += $total;
                    $rows[$key]['online'] += $online;
                }
            }
            return response()->json(['ok' => true, 'type' => 'onu_list', 'olts' => array_values($rows),
                'grand_total' => array_sum(array_column($rows, 'total'))]);
        }

        // === ONU SINYAL BURUK / TINGGI (redaman di luar ambang) ===
        if ($type === 'onu_signal') {
            // rx_power dBm: sehat kira-kira -8 s/d -27. >-8 = TERLALU TINGGI (overload),
            // <-27 = terlalu lemah. Default tampilkan yang bermasalah.
            $mode = (string) $request->input('mode', 'bad'); // bad|high|low
            $list = [];
            foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $c) {
                $q = \App\Models\OnuData::on($c)->whereNotNull('rx_power')->where('rx_power', '!=', 0);
                if ($mode === 'high')      $q->where('rx_power', '>', -8);    // sinyal terlalu tinggi
                elseif ($mode === 'low')   $q->where('rx_power', '<', -27);   // terlalu lemah
                else $q->where(fn ($w) => $w->where('rx_power', '>', -8)->orWhere('rx_power', '<', -27));
                foreach ($q->orderByDesc('rx_power')->limit(30)->get(['port', 'onu_id', 'onu_name', 'rx_power', 'status', 'serial_number']) as $o) {
                    $list[] = [
                        'onu'      => ($o->onu_name ?: ($o->port . ':' . $o->onu_id)),
                        'port'     => $o->port . ':' . $o->onu_id,
                        'rx_power' => $o->rx_power,
                        'status'   => $o->status,
                        'sn'       => $o->serial_number,
                    ];
                }
            }
            return response()->json(['ok' => true, 'type' => 'onu_signal', 'mode' => $mode,
                'count' => count($list), 'onus' => array_slice($list, 0, 30)]);
        }

        // === DATA PER-PELANGGAN (customer / onu) ===
        [$customer, $conn, $phone] = $this->findCustomer($request);
        if (!$customer) return response()->json(['ok' => true, 'found' => false, 'msg' => 'Pelanggan tidak ditemukan.']);

        if ($type === 'onu') {
            $onu = null;
            if ($customer->olt_device_id && $customer->olt_port && $customer->olt_ont_id) {
                $onu = \App\Models\OnuData::on($conn)
                    ->where('olt_device_id', $customer->olt_device_id)
                    ->where('port', $customer->olt_port)
                    ->where('onu_id', $customer->olt_ont_id)->first();
            }
            return response()->json([
                'ok' => true, 'found' => true, 'type' => 'onu',
                'customer' => $customer->name, 'customer_id' => $customer->customer_id,
                'onu' => $onu ? [
                    'status'   => $onu->status,
                    'rx_power' => $onu->rx_power,   // redaman ONU (dBm)
                    'tx_power' => $onu->tx_power,
                    'olt_rx'   => $onu->olt_rx,     // redaman diterima OLT
                    'sn'       => $onu->serial_number,
                    'port'     => $onu->port . ':' . $onu->onu_id,
                    'last_sync'=> optional($onu->last_synced_at)->format('d/m/Y H:i'),
                ] : null,
                'msg' => $onu ? null : 'Data ONU belum ada (pelanggan bukan GPON / belum sinkron).',
            ]);
        }

        // default: detail pelanggan (tagihan + status + ONU singkat) → pakai show() payload.
        $request->merge(['q' => $customer->customer_id]);
        return $this->show($request);
    }

    private function normalizePhone(string $phone): string
    {
        $p = preg_replace('/\D/', '', $phone);
        if ($p === '') return '';
        if (str_starts_with($p, '0'))  $p = '62' . substr($p, 1);
        if (!str_starts_with($p, '62')) $p = '62' . $p;
        return $p;
    }
}

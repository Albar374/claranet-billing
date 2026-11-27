<?php
namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\BroadcastTemplate;
use App\Models\Customer;
use App\Models\CustomerDismantle;
use App\Models\Reseller;
use App\Models\WhatsappGateway;
use App\Models\Zone;
use App\Services\PushNotificationService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Concerns\CompressesImageUpload;

class AnnouncementController extends Controller
{
    use CompressesImageUpload;

    public function index()
    {
        // Halaman Pengumuman kini fokus pada Broadcast Qiscus saja.
        $zones              = Zone::active()->orderBy('name')->get(['id', 'name']);
        $broadcastTemplates = BroadcastTemplate::orderBy('name')->get();
        $qiscusReady        = WhatsappGateway::where('provider', 'qiscus')->where('is_active', true)->exists();
        // Opsi bulan isolir (Opsi B) untuk dropdown target "Pelanggan Isolir".
        $isolirMonths       = $this->isolirMonthOptions();

        return view('announcements.index', compact('zones', 'broadcastTemplates', 'qiscusReady', 'isolirMonths'));
    }

    /**
     * Bucket bulan isolir (Opsi B): bulan = period_start tagihan bulanan belum
     * lunas (unpaid/overdue/partial, non-manual) TERTUA milik pelanggan isolir.
     * Return ['months' => [['key','label','count'],...], 'no_invoice' => N].
     */
    private function isolirMonthOptions(): array
    {
        $rows = \App\Models\Invoice::where('is_manual', false)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->whereHas('customer', fn($q) => $q->where('service_status', 'isolir'))
            ->selectRaw("customer_id, MIN(period_start) as isolir_period")
            ->groupBy('customer_id')
            ->get();

        $by = [];
        foreach ($rows as $r) {
            if (!$r->isolir_period) continue;
            $key = \Carbon\Carbon::parse($r->isolir_period)->format('Y-m');
            $by[$key] = ($by[$key] ?? 0) + 1;
        }
        krsort($by);

        $months = [];
        foreach ($by as $key => $count) {
            $months[] = [
                'key'   => $key,
                'label' => \Carbon\Carbon::createFromFormat('Y-m', $key)->locale('id')->isoFormat('MMMM YYYY'),
                'count' => $count,
            ];
        }
        $totalIsolir = Customer::where('service_status', 'isolir')->count();
        return ['months' => $months, 'no_invoice' => max(0, $totalIsolir - array_sum($by))];
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);

        if ($request->hasFile('image')) {
            $data['image'] = $this->storeUpload($request->file('image'), 'announcements');
        }

        $data['created_by'] = auth()->id();

        $ann = Announcement::create($data);

        // Trigger pengiriman push notification (kalau aktif & dipilih)
        if ($ann->is_active && $ann->send_push) {
            $this->dispatchPush($ann);
        }

        // Trigger pengiriman WhatsApp (kalau aktif & dipilih)
        if ($ann->is_active && $ann->send_whatsapp) {
            $result = $this->dispatchWhatsapp($ann);
            if (!empty($result['queued'])) {
                return \App\Support\Features\WaSafe\WaSafeBroadcast::redirectQueued($result['queued']);
            }
            if ($result['count'] > 0) {
                return back()->with('success',
                    "Pengumuman dipublikasikan. WhatsApp dikirim ke {$result['count']} pelanggan (" .
                    "berhasil: {$result['ok']}, gagal: {$result['fail']})."
                );
            }
        }

        return back()->with('success', 'Pengumuman berhasil ditambahkan.');
    }

    public function update(Request $request, Announcement $announcement)
    {
        $data = $this->validateData($request);

        if ($request->hasFile('image')) {
            if ($announcement->image) Storage::disk('public')->delete($announcement->image);
            $data['image'] = $this->storeUpload($request->file('image'), 'announcements');
        } elseif ($request->boolean('remove_image') && $announcement->image) {
            Storage::disk('public')->delete($announcement->image);
            $data['image'] = null;
        }

        $announcement->update($data);
        return back()->with('success', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Announcement $announcement)
    {
        if ($announcement->image) Storage::disk('public')->delete($announcement->image);
        $announcement->delete();
        return back()->with('success', 'Pengumuman dihapus.');
    }

    public function resendPush(Announcement $announcement)
    {
        try {
            $this->dispatchPush($announcement);
            return back()->with('success', 'Push notification dikirim ulang.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal kirim push: ' . $e->getMessage());
        }
    }

    public function resendWhatsapp(Announcement $announcement)
    {
        $result = $this->dispatchWhatsapp($announcement);
        if ($result['count'] === 0) {
            return back()->with('error', 'Tidak ada pelanggan dengan nomor WhatsApp yang cocok filter.');
        }
        if (!empty($result['queued'])) {
            return \App\Support\Features\WaSafe\WaSafeBroadcast::redirectQueued($result['queued']);
        }
        return back()->with('success',
            "WhatsApp dikirim ke {$result['count']} pelanggan (berhasil: {$result['ok']}, gagal: {$result['fail']})."
        );
    }

    // ─── Broadcast Qiscus ───────────────────────────────────────────────────────

    /** Label target broadcast → dipakai untuk pesan hasil. */
    private const BROADCAST_TARGETS = [
        'all'           => 'Semua Pelanggan',
        'active'        => 'Pelanggan Aktif',
        'off_sementara' => 'Pelanggan Off Sementara',
        'inactive'     => 'Pelanggan Off Permanen',
        'isolir'        => 'Pelanggan Isolir',
        'dismantle'     => 'Pelanggan Dismantle',
        'specific'      => 'Pelanggan Tertentu',
    ];

    /** Autocomplete pelanggan untuk target "Pelanggan Tertentu" (JSON). */
    public function searchCustomers(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 1) return response()->json([]);

        $customers = Customer::with(['package', 'zone'])
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                  ->orWhere('customer_id', 'like', "%{$q}%")
                  ->orWhere('whatsapp', 'like', "%{$q}%");
            })
            ->orderBy('name')->limit(30)->get();

        return response()->json($customers->map(fn($c) => [
            'id'   => $c->id,
            'name' => $c->name,
            'sub'  => '(' . $c->customer_id . ') — ' . ($c->zone->name ?? 'Tanpa Zona'),
        ])->values());
    }

    /**
     * Broadcast WhatsApp (template Qiscus) ke pelanggan sesuai target + zona.
     */
    public function broadcastQiscus(Request $request)
    {
        @set_time_limit(0);

        $data = $request->validate([
            'target'          => 'required|in:' . implode(',', array_keys(self::BROADCAST_TARGETS)),
            // BroadcastTemplate di-pin ke koneksi mysql → cek exists di mysql (bukan
            // koneksi aktif), supaya tetap valid saat konteks perusahaan B.
            'template_id'     => 'required|exists:mysql.broadcast_templates,id',
            'zone_id'         => 'nullable|integer',
            'zone_ids'        => 'nullable|array',
            'zone_ids.*'      => 'integer',
            'isolir_month'    => 'nullable|string|max:10',
            'customer_ids'    => 'required_if:target,specific|array',
            'customer_ids.*'  => 'integer',
        ], [
            'target.required'          => 'Pilih tujuan pesan terlebih dahulu.',
            'template_id.required'     => 'Pilih template Qiscus terlebih dahulu.',
            'template_id.exists'       => 'Template broadcast yang dipilih tidak ditemukan. Tambahkan/aktifkan template dulu, lalu pilih ulang.',
            'customer_ids.required_if' => 'Pilih minimal satu pelanggan untuk target "Pelanggan Tertentu".',
        ]);

        $tpl = BroadcastTemplate::findOrFail($data['template_id']);
        if (!$tpl->is_active) {
            return back()->with('error', 'Template broadcast tidak aktif.');
        }

        $gateway = WhatsappGateway::where('provider', 'qiscus')->where('is_active', true)->first();
        if (!$gateway) {
            return back()->with('error', 'Tidak ada gateway Qiscus aktif. Aktifkan di Pengaturan → WhatsApp / Qiscus.');
        }

        // Filter zona: dropdown tunggal `zone_id` (default kosong = semua zona);
        // tetap dukung `zone_ids[]` lama bila dikirim.
        $zoneIds = [];
        if ($request->filled('zone_id')) {
            $zoneIds = [(int) $request->input('zone_id')];
        } elseif (!empty($data['zone_ids'])) {
            $zoneIds = array_values(array_unique(array_map('intval', $data['zone_ids'])));
        }

        // Bulan isolir (Opsi B) — hanya relevan utk target "isolir".
        $isolirMonth = $data['target'] === 'isolir' ? trim((string) ($data['isolir_month'] ?? '')) : '';

        $tplConfig = $tpl->toQiscusConfig();
        $wa = app(WhatsappService::class);
        $companyName = setting('company_name', config('app.name'));

        $sent = 0; $failed = 0; $skipped = 0;
        $results = [];             // detail status per pelanggan (dibatasi $detailCap)
        $detailCap = 300;

        $customerIds = ($data['target'] === 'specific')
            ? array_values(array_unique(array_map('intval', $data['customer_ids'] ?? [])))
            : [];

        $this->broadcastQuery($data['target'], $zoneIds, $customerIds, $isolirMonth)
            ->with(['package', 'zone'])
            ->chunkById(200, function ($customers) use ($wa, $tplConfig, $gateway, $companyName, $detailCap, &$sent, &$failed, &$skipped, &$results) {
                // Tunggakan per pelanggan (1 query per chunk) — untuk var total_tunggakan.
                $ids = $customers->pluck('id');
                $arrears = \App\Models\Invoice::whereIn('customer_id', $ids)
                    ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                    ->selectRaw('customer_id, SUM(total_amount - paid_amount) as due')
                    ->groupBy('customer_id')->pluck('due', 'customer_id');

                foreach ($customers as $c) {
                    $phone = $c->whatsapp_number;
                    if (empty($phone)) {
                        $skipped++;
                        if (count($results) < $detailCap) {
                            $results[] = ['name' => $c->name, 'phone' => '-', 'status' => 'skipped', 'error' => 'Pelanggan tidak punya nomor WhatsApp.'];
                        }
                        continue;
                    }
                    $vars = [
                        'nama_pelanggan'  => $c->name,
                        'id_pelanggan'    => $c->customer_id,
                        'paket'           => $c->package?->name ?? '',
                        'zona'            => $c->zone?->name ?? '',
                        'status'          => $c->status ?? '',
                        'alamat'          => $c->installation_address ?? $c->address ?? '',
                        'no_hp'           => $phone,
                        'total_tunggakan' => number_format((float) ($arrears[$c->id] ?? 0), 0, ',', '.'),
                        'nama_isp'        => $companyName,
                    ];
                    $ok = false; $err = null;
                    try {
                        $ok = $wa->sendQiscusBroadcast($phone, $vars, $tplConfig, $gateway);
                        if (!$ok) $err = $wa->lastError ?: 'Gagal mengirim (tidak ada detail).';
                    } catch (\Throwable $e) {
                        $err = $e->getMessage();
                        Log::warning('[Broadcast Qiscus] gagal ke ' . $phone . ': ' . $e->getMessage());
                    }
                    $ok ? $sent++ : $failed++;
                    if (count($results) < $detailCap) {
                        $results[] = [
                            'name'   => $c->name,
                            'phone'  => $phone,
                            'status' => $ok ? 'sent' : 'failed',
                            'error'  => $ok ? null : $err,
                        ];
                    }
                }
            });

        $total = $sent + $failed + $skipped;
        if ($total === 0) {
            return back()->with('info', 'Tidak ada pelanggan yang cocok dengan target/zona tersebut.');
        }
        $label = self::BROADCAST_TARGETS[$data['target']] ?? $data['target'];
        if ($data['target'] === 'isolir' && $isolirMonth !== '' && $isolirMonth !== 'all') {
            $label .= $isolirMonth === 'none'
                ? ' (tanpa tagihan bulanan)'
                : ' (isolir ' . \Carbon\Carbon::createFromFormat('Y-m', $isolirMonth)->locale('id')->isoFormat('MMMM YYYY') . ')';
        }
        $msg = "Broadcast \"{$tpl->name}\" ke {$label}: {$sent} terkirim";
        if ($failed)  $msg .= ", {$failed} gagal";
        if ($skipped) $msg .= ", {$skipped} dilewati (tanpa nomor WA)";
        $msg .= '.';

        return back()
            ->with($sent > 0 ? 'success' : 'error', $msg)
            ->with('broadcastResults', $results)
            ->with('broadcastResultTruncated', $total > count($results));
    }

    /** Query pelanggan berdasarkan target broadcast + filter zona (+ bulan isolir). */
    private function broadcastQuery(string $target, array $zoneIds, array $customerIds = [], string $isolirMonth = ''): \Illuminate\Database\Eloquent\Builder
    {
        $q = Customer::query()->whereNotNull('whatsapp')->where('whatsapp', '!=', '');

        switch ($target) {
            case 'isolir':
                $q->where('service_status', 'isolir');
                // Filter bulan isolir (Opsi B): patokan bulan = period_start tagihan
                // bulanan belum lunas TERTUA. 'none' = isolir tanpa tagihan bulanan.
                // '' / 'all' = semua bulan.
                $unpaid = fn() => \App\Models\Invoice::where('is_manual', false)
                    ->whereIn('status', ['unpaid', 'overdue', 'partial']);
                if ($isolirMonth === 'none') {
                    $q->whereNotIn('id', $unpaid()->select('customer_id'));
                } elseif ($isolirMonth !== '' && $isolirMonth !== 'all') {
                    $ids = $unpaid()
                        ->groupBy('customer_id')
                        ->havingRaw("DATE_FORMAT(MIN(period_start), '%Y-%m') = ?", [$isolirMonth])
                        ->pluck('customer_id');
                    $q->whereIn('id', $ids->all() ?: [0]);
                }
                break;
            case 'dismantle':
                $q->whereIn('id', CustomerDismantle::query()->select('customer_id'));
                break;
            case 'active':
            case 'off_sementara':
            case 'inactive':
                $q->where('status', $target);
                break;
            case 'specific':
                // Pelanggan terpilih manual (whereIn kosong → tak ada hasil = aman).
                $q->whereIn('id', $customerIds ?: [0]);
                break;
            case 'all':
            default:
                break;
        }

        // Filter zona TIDAK diterapkan pada target "specific" (pelanggan sudah spesifik).
        if ($target !== 'specific' && !empty($zoneIds)) {
            $q->whereIn('zone_id', $zoneIds);
        }
        return $q;
    }

    public function storeBroadcastTemplate(Request $request)
    {
        $data = $this->validateBroadcastTemplate($request);
        $data['created_by'] = auth()->id();
        BroadcastTemplate::create($data);
        return back()->with('success', 'Template broadcast "' . $data['name'] . '" ditambahkan.');
    }

    public function updateBroadcastTemplate(Request $request, BroadcastTemplate $broadcastTemplate)
    {
        $data = $this->validateBroadcastTemplate($request);
        $broadcastTemplate->update($data);
        return back()->with('success', 'Template broadcast "' . $broadcastTemplate->name . '" diperbarui.');
    }

    public function destroyBroadcastTemplate(BroadcastTemplate $broadcastTemplate)
    {
        $name = $broadcastTemplate->name;
        $broadcastTemplate->delete();
        return back()->with('success', 'Template broadcast "' . $name . '" dihapus.');
    }

    /** Validasi + normalisasi field template broadcast. */
    private function validateBroadcastTemplate(Request $request): array
    {
        $data = $request->validate([
            'name'                      => 'required|string|max:150',
            'qiscus_template_name'      => 'required|string|max:150',
            'qiscus_template_namespace' => 'nullable|string|max:191',
            'qiscus_language_code'      => 'nullable|string|max:10',
            'qiscus_template_params'    => 'nullable|string',
            'body'                      => 'nullable|string',
            'is_active'                 => 'nullable|boolean',
        ]);

        // params: string dipisah koma/baris → array nama variabel (urut).
        $params = [];
        if (!empty($data['qiscus_template_params'])) {
            $params = collect(preg_split('/[\r\n,]+/', $data['qiscus_template_params']))
                ->map(fn($v) => trim($v))->filter()->values()->all();
        }
        $data['qiscus_template_params'] = $params ?: null;
        $data['qiscus_language_code']   = $data['qiscus_language_code'] ?: 'id';
        $data['is_active']              = $request->boolean('is_active', true);

        return $data;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Aturan validasi (untuk store & update).
     */
    private function validateData(Request $request): array
    {
        $data = $request->validate([
            'title'                => 'required|string|max:200',
            'body'                 => 'required|string',
            'type'                 => 'required|in:info,warning,promo',
            'image'                => 'nullable|image|max:4096',
            'is_active'            => 'nullable|boolean',
            'send_push'            => 'nullable|boolean',
            'published_at'         => 'nullable|date',
            'target_type'          => 'required|in:all,isp,reseller',
            'target_reseller_id'   => 'nullable|exists:resellers,id',
            'target_zone_ids'      => 'nullable|array',
            'target_zone_ids.*'    => 'integer|exists:zones,id',
            'send_whatsapp'        => 'nullable|boolean',
            'whatsapp_gateway_id'  => 'nullable|exists:whatsapp_gateways,id',
        ]);

        $data['is_active']     = $request->boolean('is_active', true);
        $data['send_push']     = $request->boolean('send_push', true);
        $data['send_whatsapp'] = $request->boolean('send_whatsapp', false);

        // Reset reseller_id kalau target bukan reseller (hindari data sampah)
        if ($data['target_type'] !== 'reseller') {
            $data['target_reseller_id'] = null;
        }

        // Reset whatsapp_gateway_id kalau tidak kirim WhatsApp
        if (!$data['send_whatsapp']) {
            $data['whatsapp_gateway_id'] = null;
        }

        // Filter zone IDs (buang yang kosong)
        $data['target_zone_ids'] = !empty($data['target_zone_ids'])
            ? array_values(array_unique(array_map('intval', $data['target_zone_ids'])))
            : null;

        return $data;
    }

    /**
     * Broadcast push notification (FCM) — preserve perilaku lama.
     */
    private function dispatchPush(Announcement $ann): void
    {
        try {
            app(PushNotificationService::class)->broadcast($ann->title, strip_tags($ann->body), [
                'type'            => 'announcement',
                'announcement_id' => (string) $ann->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Announcement] Push gagal: ' . $e->getMessage());
        }
    }

    /**
     * Kirim WhatsApp ke daftar pelanggan sesuai target+filter zona.
     * Return ['count' => N, 'ok' => N_sukses, 'fail' => N_gagal]
     */
    private function dispatchWhatsapp(Announcement $ann): array
    {
        // Tentukan gateway: yang dipilih > default
        $gateway = $ann->whatsapp_gateway_id
            ? WhatsappGateway::find($ann->whatsapp_gateway_id)
            : WhatsappGateway::getDefault();

        if (!$gateway) {
            Log::warning('[Announcement] Tidak ada WhatsApp gateway untuk pengumuman #' . $ann->id);
            return ['count' => 0, 'ok' => 0, 'fail' => 0];
        }

        $customers = $this->resolveTargetCustomers($ann);
        $message   = $this->formatWhatsappMessage($ann);

        // Mode Aman (gateway tidak resmi): masuk antrian, dikirim bertahap oleh wa:broadcast-run.
        if (count($customers) > 0 && \App\Support\Features\WaSafe\WaSafe::appliesTo($gateway)) {
            $b = \App\Support\Features\WaSafe\WaSafeBroadcast::queue('announcement', 'Pengumuman — ' . $ann->title, $message,
                $customers->map(fn ($c) => ['customer_id' => $c->id, 'phone' => $c->phone, 'name' => $c->name])->all(),
                $gateway, 'announcement');
            return ['count' => count($customers), 'ok' => 0, 'fail' => 0, 'queued' => $b];
        }

        $ok = 0; $fail = 0;
        $waService = app(WhatsappService::class);

        foreach ($customers as $customer) {
            try {
                $sent = $waService->send(
                    $customer->phone,
                    $message,
                    $gateway,
                    'announcement'
                );
                $sent ? $ok++ : $fail++;
            } catch (\Throwable $e) {
                $fail++;
                Log::warning('[Announcement] WA gagal ke ' . $customer->phone . ': ' . $e->getMessage());
            }
        }

        return ['count' => count($customers), 'ok' => $ok, 'fail' => $fail];
    }

    /**
     * Resolve daftar pelanggan target berdasarkan target_type + zone filter.
     * - target_type=all      → semua customer
     * - target_type=isp      → customer tanpa reseller_id (atau reseller_id=null)
     * - target_type=reseller → customer dengan reseller_id = target_reseller_id
     * - Filter zona berlaku sebagai INTERSECTION (kalau ada)
     * Kembalikan koleksi Customer dengan phone non-kosong.
     */
    private function resolveTargetCustomers(Announcement $ann): \Illuminate\Support\Collection
    {
        $q = Customer::query()->whereNotNull('phone')->where('phone', '!=', '');

        if ($ann->target_type === 'isp') {
            $q->whereNull('reseller_id');
        } elseif ($ann->target_type === 'reseller' && $ann->target_reseller_id) {
            $q->where('reseller_id', $ann->target_reseller_id);
        }

        if (!empty($ann->target_zone_ids)) {
            $q->whereIn('zone_id', $ann->target_zone_ids);
        }

        return $q->get(['id', 'name', 'phone']);
    }

    /**
     * Format pesan WA dari pengumuman. Plain text, support emoji bawaan.
     */
    private function formatWhatsappMessage(Announcement $ann): string
    {
        $icon = match ($ann->type) {
            'warning' => '⚠️',
            'promo'   => '🎁',
            default   => '📢',
        };
        return $icon . ' *' . $ann->title . "*\n\n" . strip_tags($ann->body);
    }
}

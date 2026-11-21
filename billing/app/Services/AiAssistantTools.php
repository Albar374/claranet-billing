<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\Zone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tool untuk AI Assistant — POWERFUL EDITION.
 *
 * Prinsip keamanan:
 * - DATABASE hanya operasi BACA (SELECT). Tidak ada insert/update/delete di mana pun.
 * - SQL bebas (run_sql) hanya menerima SELECT dan dipaksa LIMIT.
 * - Kolom sensitif (password, token) TIDAK pernah dikembalikan.
 * - read_code_file: whitelist directory + max 2000 baris.
 * - Semua query mengikuti koneksi default (ter-scope ke DB perusahaan aktif).
 * - PENGECUALIAN: tool OLT (olt_register_ont, olt_send_cli) BISA mengubah konfigurasi
 *   perangkat OLT via Telnet — perintah berbahaya level chassis (reload/format/erase)
 *   ditolak, dan semua aksi dicatat ke system_logs via ActivityLogger.
 */
class AiAssistantTools
{
    private const MAX_LIMIT      = 50;
    private const SQL_MAX_LIMIT  = 500;
    private const CODE_MAX_LINES = 2000;

    /** Whitelist directory yang boleh dibaca via read_code_file. */
    private const CODE_WHITELIST = [
        'app/', 'resources/views/', 'resources/lang/', 'resources/js/',
        'routes/', 'config/', 'database/migrations/', 'lang/',
    ];

    /** Definisi tool dalam format OpenAI function-calling. */
    public function definitions(): array
    {
        $fn = fn (string $name, string $desc, array $props = [], array $required = []) => [
            'type'     => 'function',
            'function' => [
                'name'        => $name,
                'description' => $desc,
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => (object) $props,
                    'required'   => $required,
                ],
            ],
        ];

        return [
            // ── Customer & Pelanggan ──
            $fn('search_customers', 'Cari pelanggan berdasarkan nama, ID pelanggan, atau nomor WhatsApp. Bisa difilter status.', [
                'query'  => ['type' => 'string', 'description' => 'Kata kunci nama / ID / WhatsApp (opsional)'],
                'status' => ['type' => 'string', 'enum' => ['active', 'off_sementara', 'inactive'], 'description' => 'Filter status (opsional)'],
                'service_status' => ['type' => 'string', 'enum' => ['aktif', 'isolir'], 'description' => 'Filter status layanan (opsional)'],
                'reseller_id' => ['type' => 'integer', 'description' => 'Filter per reseller (opsional)'],
                'zone_id' => ['type' => 'integer', 'description' => 'Filter per zona (opsional)'],
                'limit'  => ['type' => 'integer', 'description' => 'Maks baris (default 10, maksimum 50)'],
            ]),
            $fn('get_customer', 'Ambil detail satu pelanggan berdasarkan ID pelanggan atau nama persis, plus riwayat invoice & pembayaran ringkas.', [
                'customer_id' => ['type' => 'string', 'description' => 'customer_id atau nama pelanggan'],
            ], ['customer_id']),
            $fn('stats_customers', 'Statistik jumlah pelanggan: total, aktif, isolir, off sementara, nonaktif. Per reseller juga.'),
            $fn('top_customers', 'Top N pelanggan dengan total pembayaran tertinggi dalam periode tertentu.', [
                'period_days' => ['type' => 'integer', 'description' => 'Periode mundur dalam hari (default 90)'],
                'limit'       => ['type' => 'integer', 'description' => 'Top N (default 10, maks 50)'],
            ]),
            $fn('customer_growth', 'Pertumbuhan pelanggan baru per bulan (last 12 months).', []),
            $fn('predict_churn', 'Pelanggan kandidat churn — overdue lama / tidak ada pembayaran > N hari. Return list + saran.', [
                'days_overdue' => ['type' => 'integer', 'description' => 'Hari overdue minimal (default 30)'],
                'limit'        => ['type' => 'integer', 'description' => 'Maks pelanggan (default 20)'],
            ]),

            // ── Invoice & Pendapatan ──
            $fn('search_invoices', 'Cari/daftar invoice. Filter status & bulan. Mengembalikan ringkasan + daftar.', [
                'status' => ['type' => 'string', 'enum' => ['paid', 'unpaid', 'overdue', 'temporarily_off'], 'description' => 'Filter status'],
                'month'  => ['type' => 'string', 'description' => 'Bulan format YYYY-MM (opsional)'],
                'reseller_id' => ['type' => 'integer', 'description' => 'Filter per reseller'],
                'limit'  => ['type' => 'integer', 'description' => 'Maks baris (default 10, maks 50)'],
            ]),
            $fn('revenue_summary', 'Ringkasan pendapatan (invoice lunas) untuk satu bulan.', [
                'month' => ['type' => 'string', 'description' => 'Bulan format YYYY-MM (default bulan ini)'],
            ]),
            $fn('revenue_trend', 'Tren pendapatan & invoice 12 bulan terakhir (untuk grafik & analisis).'),
            $fn('predict_revenue_next_month', 'Prediksi pendapatan bulan depan berdasarkan trend & pelanggan aktif. Pakai linear regression sederhana.'),
            $fn('unpaid_aging', 'Aging report invoice belum lunas: <7 hari, 7-30, 30-60, 60-90, >90 hari.'),
            $fn('payments_breakdown', 'Breakdown jenis pembayaran (cash/transfer/doku/midtrans/xendit) untuk periode.', [
                'month' => ['type' => 'string', 'description' => 'Bulan format YYYY-MM (default bulan ini)'],
            ]),
            $fn('outstanding_summary', 'Total piutang outstanding (invoice belum lunas) per reseller & total.'),

            // ── Reseller & Mitra ──
            $fn('list_resellers', 'Daftar reseller beserta jumlah pelanggan, revenue, & komisi.'),
            $fn('reseller_performance', 'Performance ranking reseller berdasarkan revenue, pelanggan aktif, dan tingkat lunas.', [
                'month_from' => ['type' => 'string', 'description' => 'YYYY-MM mulai (default 3 bulan lalu)'],
                'month_to'   => ['type' => 'string', 'description' => 'YYYY-MM akhir (default bulan ini)'],
            ]),

            // ── Paket & Zona & Infra ──
            $fn('list_packages', 'Daftar paket internet: nama, harga, kecepatan, jumlah pelanggan.'),
            $fn('package_popularity', 'Paket paling banyak dipakai pelanggan + revenue per paket.'),
            $fn('list_zones', 'Daftar zona beserta jumlah pelanggan per zona.'),
            $fn('mikrotik_status', 'Status MikroTik devices: total, aktif, terakhir koneksi.'),

            // ── OLT / ONU (AKSI — bisa mengubah konfigurasi perangkat OLT) ──
            $fn('list_olts', 'Daftar perangkat OLT: id, nama, brand/model, host, status. Pakai id-nya sebagai olt_id untuk tool OLT lain.'),
            $fn('olt_unconfigured_onts', 'Daftar ONU/ONT yang terhubung tapi BELUM teregistrasi (uncfg) pada sebuah OLT — konek via Telnet. Hasil di-cache 5 menit; set refresh=true untuk ambil ulang langsung dari OLT.', [
                'olt_id'  => ['type' => 'integer', 'description' => 'ID perangkat OLT (lihat list_olts)'],
                'refresh' => ['type' => 'boolean', 'description' => 'true = abaikan cache, ambil langsung dari OLT'],
            ], ['olt_id']),
            $fn('olt_register_ont', 'AKSI: Register/provision ONU/ONT baru di OLT (ZTE) via Telnet CLI — onu type+sn, tcont, gemport, service-port, vlan, opsional WAN PPPoE. WAJIB tampilkan ringkasan parameter & minta konfirmasi admin SEBELUM memanggil tool ini. Jangan menebak type/profile/vlan — tanyakan bila tidak disebut admin.', [
                'olt_id'         => ['type' => 'integer', 'description' => 'ID perangkat OLT (lihat list_olts)'],
                'port'           => ['type' => 'string',  'description' => 'Port PON format shelf/slot/port, mis. "1/1/3"'],
                'ont_id'         => ['type' => 'integer', 'description' => 'Nomor ONU pada port (slot ID kosong, mis. 5)'],
                'sn'             => ['type' => 'string',  'description' => 'Serial number ONU, mis. ZTEGC1234567'],
                'type'           => ['type' => 'string',  'description' => 'Tipe ONU sesuai onu-type di OLT, mis. ZTE-F660'],
                'name'           => ['type' => 'string',  'description' => 'Nama/label ONU (biasanya nama pelanggan)'],
                'profile'        => ['type' => 'string',  'description' => 'Nama tcont profile di OLT, mis. PROFILE-1G'],
                'vlan'           => ['type' => 'integer', 'description' => 'VLAN service'],
                'user_vlan'      => ['type' => 'integer', 'description' => 'User VLAN (default = vlan)'],
                'gemport'        => ['type' => 'integer', 'description' => 'Gemport (default 1)'],
                'tcont'          => ['type' => 'integer', 'description' => 'Tcont (default 1)'],
                'service_port'   => ['type' => 'integer', 'description' => 'Service-port (default 1)'],
                'vport'          => ['type' => 'integer', 'description' => 'Vport (default 1)'],
                'service'        => ['type' => 'integer', 'description' => 'Nomor service pon-onu-mng (default 1)'],
                'pppoe_username' => ['type' => 'string',  'description' => 'Username PPPoE WAN (opsional — kalau diisi, ONU auto-dial)'],
                'pppoe_password' => ['type' => 'string',  'description' => 'Password PPPoE WAN (opsional)'],
            ], ['olt_id', 'port', 'ont_id', 'sn', 'type', 'name', 'profile', 'vlan']),
            $fn('olt_send_cli', 'AKSI: Kirim perintah CLI mentah ke OLT via Telnet (sesi sama, multi-baris dipisah newline — urutan masuk/keluar context configure/interface jadi tanggung jawab Anda). Perintah berbahaya level chassis (reload/format/erase/delete flash) DITOLAK. Untuk perintah yang mengubah konfigurasi, WAJIB tampilkan perintahnya & minta konfirmasi admin dulu; perintah show/read boleh langsung.', [
                'olt_id'  => ['type' => 'integer', 'description' => 'ID perangkat OLT (lihat list_olts)'],
                'command' => ['type' => 'string',  'description' => 'Perintah CLI, bisa multi-baris (dipisah newline), dieksekusi berurutan dalam satu sesi Telnet'],
                'timeout' => ['type' => 'integer', 'description' => 'Timeout per perintah dalam detik (default 10, maks 30)'],
            ], ['olt_id', 'command']),

            // ── Tiket ──
            $fn('stats_tickets', 'Statistik tiket: open, in_progress, resolved, closed + breakdown tipe.'),

            // ── Database Introspection ──
            $fn('list_tables', 'Daftar semua tabel di database aktif beserta jumlah baris.'),
            $fn('describe_table', 'Tampilkan struktur kolom suatu tabel (column, type, nullable).', [
                'table' => ['type' => 'string', 'description' => 'Nama tabel'],
            ], ['table']),
            $fn('run_sql', 'Jalankan SQL query READ-ONLY (SELECT). Otomatis cap LIMIT 500. Tolak query non-SELECT atau yang mengubah data.', [
                'sql' => ['type' => 'string', 'description' => 'SQL SELECT yang ingin dijalankan'],
            ], ['sql']),

            // ── Source Code ──
            $fn('list_code_files', 'Daftar file kode di directory tertentu (whitelist: app/, routes/, resources/views/, config/, database/migrations/).', [
                'directory' => ['type' => 'string', 'description' => 'Path relatif dari root project (default "app/")'],
                'pattern'   => ['type' => 'string', 'description' => 'Glob pattern, default "*.php"'],
            ]),
            $fn('read_code_file', 'Baca isi satu file kode (max 2000 baris). Whitelist: app/, routes/, resources/views/, config/, database/migrations/.', [
                'path' => ['type' => 'string', 'description' => 'Path relatif file'],
                'start_line' => ['type' => 'integer', 'description' => 'Mulai dari baris (default 1)'],
                'lines' => ['type' => 'integer', 'description' => 'Jumlah baris (default 500, max 2000)'],
            ], ['path']),
            $fn('search_code', 'Cari pattern di code base. Return list file + nomor baris match.', [
                'pattern' => ['type' => 'string', 'description' => 'Regex atau text yang dicari'],
                'directory' => ['type' => 'string', 'description' => 'Filter directory (default "app/")'],
                'limit' => ['type' => 'integer', 'description' => 'Max result (default 30)'],
            ], ['pattern']),

            // ── Grafik / Visualisasi ──
            $fn('generate_chart', 'Buat spec chart (Chart.js compatible) untuk divisualisasikan di UI. Frontend otomatis render chart dari spec yang dikembalikan.', [
                'type'   => ['type' => 'string', 'enum' => ['bar', 'line', 'pie', 'doughnut'], 'description' => 'Jenis chart'],
                'title'  => ['type' => 'string', 'description' => 'Judul chart'],
                'labels' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Label axis-X / category'],
                'datasets' => [
                    'type' => 'array',
                    'description' => 'Array dataset. Tiap item: {label: string, data: number[]}',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'label' => ['type' => 'string'],
                            'data'  => ['type' => 'array', 'items' => ['type' => 'number']],
                        ],
                    ],
                ],
            ], ['type', 'labels', 'datasets']),
        ];
    }

    /** Eksekusi sebuah tool. Selalu read-only. Mengembalikan array yang akan di-JSON-kan. */
    public function execute(string $name, array $args): array
    {
        try {
            return match ($name) {
                'search_customers'  => $this->searchCustomers($args),
                'get_customer'      => $this->getCustomer($args),
                'stats_customers'   => $this->statsCustomers(),
                'top_customers'     => $this->topCustomers($args),
                'customer_growth'   => $this->customerGrowth(),
                'predict_churn'     => $this->predictChurn($args),
                'search_invoices'   => $this->searchInvoices($args),
                'revenue_summary'   => $this->revenueSummary($args),
                'revenue_trend'     => $this->revenueTrend(),
                'predict_revenue_next_month' => $this->predictRevenueNextMonth(),
                'unpaid_aging'      => $this->unpaidAging(),
                'payments_breakdown'=> $this->paymentsBreakdown($args),
                'outstanding_summary' => $this->outstandingSummary(),
                'list_resellers'    => $this->listResellers(),
                'reseller_performance' => $this->resellerPerformance($args),
                'list_packages'     => $this->listPackages(),
                'package_popularity'=> $this->packagePopularity(),
                'list_zones'        => $this->listZones(),
                'mikrotik_status'   => $this->mikrotikStatus(),
                'list_olts'         => $this->listOlts(),
                'olt_unconfigured_onts' => $this->oltUnconfiguredOnts($args),
                'olt_register_ont'  => $this->oltRegisterOnt($args),
                'olt_send_cli'      => $this->oltSendCli($args),
                'stats_tickets'     => $this->statsTickets(),
                'list_tables'       => $this->listTables(),
                'describe_table'    => $this->describeTable($args),
                'run_sql'           => $this->runSql($args),
                'list_code_files'   => $this->listCodeFiles($args),
                'read_code_file'    => $this->readCodeFile($args),
                'search_code'       => $this->searchCode($args),
                'generate_chart'    => $this->generateChart($args),
                default             => ['error' => "Tool tidak dikenal: {$name}"],
            };
        } catch (\Throwable $e) {
            return ['error' => 'Gagal menjalankan tool: ' . $e->getMessage()];
        }
    }

    /**
     * Total pemasukan mitra (reseller) hanya untuk Developer. Tanpa user web (mis. gerbang
     * integrasi / CLI) perilaku lama dipertahankan — gerbang punya daftar izinnya sendiri.
     */
    private function canSeeMitraRevenue(): bool
    {
        $u = auth()->user();
        if (!$u) return true;
        return method_exists($u, 'canSeeMitraRevenue') && $u->canSeeMitraRevenue();
    }

    /** Batasi query Invoice/Payment ke pelanggan ISP bila pemasukan mitra disembunyikan. */
    private function ispOnly($q, bool $hide)
    {
        return $hide ? $q->whereHas('customer', fn ($c) => $c->whereNull('reseller_id')) : $q;
    }

    private const MITRA_HIDDEN_NOTE = 'Pemasukan mitra (pelanggan reseller) disembunyikan — hanya Developer yang dapat melihatnya. Angka nominal di sini hanya pelanggan ISP.';

    private function limit(array $args, int $default = 10, int $max = self::MAX_LIMIT): int
    {
        $n = (int) ($args['limit'] ?? $default);
        return max(1, min($n, $max));
    }

    // ═════════ CUSTOMER ═════════

    private function searchCustomers(array $args): array
    {
        $q = Customer::query()->with(['package:id,name,price', 'zone:id,name', 'reseller:id,name']);
        if (!empty($args['query'])) {
            $kw = trim($args['query']);
            $q->where(fn ($w) => $w->where('name', 'like', "%{$kw}%")
                ->orWhere('customer_id', 'like', "%{$kw}%")
                ->orWhere('whatsapp', 'like', "%{$kw}%"));
        }
        if (!empty($args['status']))         $q->where('status', $args['status']);
        if (!empty($args['service_status'])) $q->where('service_status', $args['service_status']);
        if (!empty($args['reseller_id']))    $q->where('reseller_id', (int) $args['reseller_id']);
        if (!empty($args['zone_id']))        $q->where('zone_id', (int) $args['zone_id']);

        $total = (clone $q)->count();
        $rows  = $q->latest('id')->limit($this->limit($args))->get()->map(fn ($c) => [
            'customer_id'    => $c->customer_id,
            'name'           => $c->name,
            'whatsapp'       => $c->whatsapp,
            'status'         => $c->status,
            'service_status' => $c->service_status,
            'package'        => $c->package?->name,
            'package_price'  => (float) ($c->package?->price ?? 0),
            'zone'           => $c->zone?->name,
            'reseller'       => $c->reseller?->name,
            'address'        => $c->address,
        ]);
        return ['total_match' => $total, 'shown' => $rows->count(), 'customers' => $rows];
    }

    private function getCustomer(array $args): array
    {
        $key = trim((string) ($args['customer_id'] ?? ''));
        if ($key === '') return ['error' => 'customer_id wajib diisi'];

        $c = Customer::with(['package:id,name,price', 'zone:id,name', 'reseller:id,name', 'mikrotikDevice:id,name'])
            ->where('customer_id', $key)->orWhere('name', $key)->first();
        if (!$c) return ['error' => "Pelanggan \"{$key}\" tidak ditemukan."];

        $invoiceStats = [
            'total'   => Invoice::where('customer_id', $c->id)->count(),
            'paid'    => Invoice::where('customer_id', $c->id)->where('status', 'paid')->count(),
            'unpaid'  => Invoice::where('customer_id', $c->id)->whereIn('status', ['unpaid', 'overdue'])->count(),
            'overdue' => Invoice::where('customer_id', $c->id)->where('status', 'overdue')->count(),
        ];
        $lastInvoices = Invoice::where('customer_id', $c->id)->latest('id')->limit(5)->get(
            ['invoice_number', 'total_amount', 'paid_amount', 'status', 'due_date', 'paid_at']
        );

        return [
            'customer_id'     => $c->customer_id,
            'name'            => $c->name,
            'whatsapp'        => $c->whatsapp,
            'email'           => $c->email,
            'address'         => $c->address,
            'status'          => $c->status,
            'service_status'  => $c->service_status,
            'connection_type' => $c->connection_type,
            'pppoe_username'  => $c->pppoe_username,
            'ip_address'      => $c->ip_address,
            'package'         => $c->package?->name,
            'package_price'   => (float) ($c->package?->price ?? 0),
            'zone'            => $c->zone?->name,
            'reseller'        => $c->reseller?->name,
            'mikrotik'        => $c->mikrotikDevice?->name,
            'billing_date'    => $c->billing_date,
            'join_date'       => optional($c->join_date)->format('Y-m-d'),
            'invoice_stats'   => $invoiceStats,
            'last_invoices'   => $lastInvoices,
        ];
    }

    private function statsCustomers(): array
    {
        $byReseller = Reseller::orderBy('name')->get(['id', 'name'])
            ->map(fn ($r) => [
                'reseller' => $r->name,
                'active'   => Customer::where('reseller_id', $r->id)->where('status', 'active')->count(),
                'total'    => Customer::where('reseller_id', $r->id)->count(),
            ])->all();

        return [
            'total'         => Customer::count(),
            'active'        => Customer::where('status', 'active')->count(),
            'isolir'        => Customer::where('service_status', 'isolir')->count(),
            'off_sementara' => Customer::where('status', 'off_sementara')->count(),
            'inactive'      => Customer::where('status', 'inactive')->count(),
            'isp_only'      => Customer::whereNull('reseller_id')->count(),
            'reseller_total'=> Customer::whereNotNull('reseller_id')->count(),
            'by_reseller'   => $byReseller,
        ];
    }

    private function topCustomers(array $args): array
    {
        $days  = max(7, (int) ($args['period_days'] ?? 90));
        $limit = $this->limit($args, 10);
        $since = now()->subDays($days);

        $hide = !$this->canSeeMitraRevenue();
        $rows = DB::table('payments')
            ->join('customers', 'payments.customer_id', '=', 'customers.id')
            ->where('payments.paid_at', '>=', $since)
            ->when($hide, fn ($q) => $q->whereNull('customers.reseller_id'))
            ->select('customers.customer_id', 'customers.name',
                DB::raw('SUM(payments.amount) as total_paid'),
                DB::raw('COUNT(payments.id) as payment_count'))
            ->groupBy('customers.id', 'customers.customer_id', 'customers.name')
            ->orderByDesc('total_paid')->limit($limit)->get();

        return [
            'period_days'   => $days,
            'shown'         => $rows->count(),
            'top_customers' => $rows,
        ] + ($hide ? ['note' => self::MITRA_HIDDEN_NOTE] : []);
    }

    private function customerGrowth(): array
    {
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonths($i)->startOfMonth();
            $months[] = [
                'month'    => $m->format('Y-m'),
                'new'      => Customer::whereBetween('join_date', [$m, $m->copy()->endOfMonth()])->count(),
                'total_at_end' => Customer::where('join_date', '<=', $m->copy()->endOfMonth())->count(),
            ];
        }
        return ['monthly' => $months];
    }

    private function predictChurn(array $args): array
    {
        $daysOverdue = max(7, (int) ($args['days_overdue'] ?? 30));
        $limit       = $this->limit($args, 20);
        $threshold   = now()->subDays($daysOverdue);

        $candidates = Customer::with('package:id,name,price', 'reseller:id,name')
            ->where('status', 'active')
            ->whereHas('invoices', fn ($q) => $q
                ->whereIn('status', ['unpaid', 'overdue'])
                ->where('due_date', '<=', $threshold))
            ->orderBy('id')->limit($limit)->get()
            ->map(function ($c) use ($daysOverdue) {
                $oldestOverdue = Invoice::where('customer_id', $c->id)
                    ->whereIn('status', ['unpaid', 'overdue'])
                    ->orderBy('due_date')->first();
                $daysLate = $oldestOverdue ? (int) now()->diffInDays($oldestOverdue->due_date) : null;
                return [
                    'customer_id'  => $c->customer_id,
                    'name'         => $c->name,
                    'reseller'     => $c->reseller?->name,
                    'package'      => $c->package?->name,
                    'unpaid_count' => Invoice::where('customer_id', $c->id)->whereIn('status', ['unpaid', 'overdue'])->count(),
                    'days_overdue' => $daysLate,
                ];
            });

        return [
            'threshold_days' => $daysOverdue,
            'candidates'     => $candidates,
            'recommendation' => 'Hubungi pelanggan via WA — tawarkan promo / restructure. Pertimbangkan isolir setelah 45 hari.',
        ];
    }

    // ═════════ INVOICE & REVENUE ═════════

    private function searchInvoices(array $args): array
    {
        $q = Invoice::query()->with(['customer:id,name,customer_id,reseller_id']);
        if (!empty($args['status']))      $q->where('status', $args['status']);
        if (!empty($args['reseller_id'])) {
            $q->whereHas('customer', fn ($c) => $c->where('reseller_id', (int) $args['reseller_id']));
        }
        if (!empty($args['month'])) {
            try {
                $start = \Carbon\Carbon::createFromFormat('Y-m', $args['month'])->startOfMonth();
                $q->whereBetween('invoice_date', [$start, $start->copy()->endOfMonth()]);
            } catch (\Throwable) {}
        }

        $total   = (clone $q)->count();
        $hide    = !$this->canSeeMitraRevenue();
        if ($hide && !empty($args['reseller_id'])) {
            $sumAll = $sumPaid = null; // total tagihan/terbayar 1 reseller = pemasukan mitra
        } else {
            $sumAll  = (float) $this->ispOnly(clone $q, $hide)->sum('total_amount');
            $sumPaid = (float) $this->ispOnly(clone $q, $hide)->sum('paid_amount');
        }
        $rows = $q->latest('id')->limit($this->limit($args))->get()->map(fn ($i) => [
            'invoice_number' => $i->invoice_number,
            'customer'       => $i->customer?->name,
            'total_amount'   => (float) $i->total_amount,
            'paid_amount'    => (float) $i->paid_amount,
            'status'         => $i->status,
            'due_date'       => optional($i->due_date)->format('Y-m-d'),
            'paid_at'        => optional($i->paid_at)->format('Y-m-d'),
        ]);
        return ['total_match' => $total, 'sum_total' => $sumAll, 'sum_paid' => $sumPaid,
                'shown' => $rows->count(), 'invoices' => $rows]
            + ($hide ? ['note' => self::MITRA_HIDDEN_NOTE] : []);
    }

    private function revenueSummary(array $args): array
    {
        $month = $args['month'] ?? now()->format('Y-m');
        try { $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth(); }
        catch (\Throwable) { $start = now()->startOfMonth(); $month = $start->format('Y-m'); }
        $end = $start->copy()->endOfMonth();

        $hide = !$this->canSeeMitraRevenue();
        return [
            'month'        => $month,
            'paid_total'   => (float) $this->ispOnly(Invoice::where('status', 'paid')->whereBetween('paid_at', [$start, $end]), $hide)->sum('paid_amount'),
            'paid_count'   => Invoice::where('status', 'paid')->whereBetween('paid_at', [$start, $end])->count(),
            'unpaid_count' => Invoice::whereIn('status', ['unpaid', 'overdue'])->whereBetween('invoice_date', [$start, $end])->count(),
            'unpaid_total' => (float) Invoice::whereIn('status', ['unpaid', 'overdue'])->whereBetween('invoice_date', [$start, $end])->sum('total_amount'),
        ] + ($hide ? ['note' => self::MITRA_HIDDEN_NOTE] : []);
    }

    private function revenueTrend(): array
    {
        $hide   = !$this->canSeeMitraRevenue();
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonths($i)->startOfMonth();
            $months[] = [
                'month'        => $m->format('Y-m'),
                'paid_total'   => (float) $this->ispOnly(Invoice::where('status', 'paid')->whereBetween('paid_at', [$m, $m->copy()->endOfMonth()]), $hide)->sum('paid_amount'),
                'paid_count'   => Invoice::where('status', 'paid')->whereBetween('paid_at', [$m, $m->copy()->endOfMonth()])->count(),
                'total_invoiced' => (float) $this->ispOnly(Invoice::whereBetween('invoice_date', [$m, $m->copy()->endOfMonth()]), $hide)->sum('total_amount'),
            ];
        }
        return ['monthly' => $months] + ($hide ? ['note' => self::MITRA_HIDDEN_NOTE] : []);
    }

    private function predictRevenueNextMonth(): array
    {
        $trend = $this->revenueTrend()['monthly'];
        $values = array_column($trend, 'paid_total');
        $n = count($values);
        if ($n < 2) return ['error' => 'Data tidak cukup untuk prediksi.'];

        // Simple linear regression: y = a + bx
        $sumX = $sumY = $sumXY = $sumX2 = 0;
        foreach ($values as $i => $y) {
            $x = $i + 1; $sumX += $x; $sumY += $y; $sumXY += $x * $y; $sumX2 += $x * $x;
        }
        $b = ($n * $sumXY - $sumX * $sumY) / max(1, ($n * $sumX2 - $sumX * $sumX));
        $a = ($sumY - $b * $sumX) / $n;
        $predicted = $a + $b * ($n + 1);

        $avg = $sumY / $n;
        $lastMonth = end($values);

        return [
            'method'                => 'linear regression (12 bulan terakhir)',
            'next_month'            => now()->addMonth()->format('Y-m'),
            'predicted_revenue'     => max(0, round($predicted, 2)),
            'last_month_revenue'    => $lastMonth,
            'average_12_months'     => round($avg, 2),
            'trend_slope_per_month' => round($b, 2),
            'recommendation'        => $b >= 0
                ? 'Tren naik. Maintain layanan, fokus retensi pelanggan existing.'
                : 'Tren turun. Cek churn rate, tingkatkan kualitas layanan / marketing.',
        ] + ($this->canSeeMitraRevenue() ? [] : ['note' => self::MITRA_HIDDEN_NOTE]);
    }

    private function unpaidAging(): array
    {
        $now = now();
        $buckets = [
            'lt_7'     => 0, 'lt_7_amount'    => 0,
            'd7_30'    => 0, 'd7_30_amount'   => 0,
            'd30_60'   => 0, 'd30_60_amount'  => 0,
            'd60_90'   => 0, 'd60_90_amount'  => 0,
            'gt_90'    => 0, 'gt_90_amount'   => 0,
        ];
        Invoice::whereIn('status', ['unpaid', 'overdue'])->chunk(500, function ($invs) use (&$buckets, $now) {
            foreach ($invs as $i) {
                if (!$i->due_date) continue;
                $days = max(0, $now->diffInDays(\Carbon\Carbon::parse($i->due_date), false) * -1);
                $amt  = (float) ($i->total_amount - $i->paid_amount);
                if ($days < 7)        { $buckets['lt_7']++;   $buckets['lt_7_amount']   += $amt; }
                elseif ($days <= 30)  { $buckets['d7_30']++;  $buckets['d7_30_amount']  += $amt; }
                elseif ($days <= 60)  { $buckets['d30_60']++; $buckets['d30_60_amount'] += $amt; }
                elseif ($days <= 90)  { $buckets['d60_90']++; $buckets['d60_90_amount'] += $amt; }
                else                  { $buckets['gt_90']++;  $buckets['gt_90_amount']  += $amt; }
            }
        });
        return $buckets;
    }

    private function paymentsBreakdown(array $args): array
    {
        $month = $args['month'] ?? now()->format('Y-m');
        try { $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth(); }
        catch (\Throwable) { $start = now()->startOfMonth(); $month = $start->format('Y-m'); }
        $end = $start->copy()->endOfMonth();

        $hide = !$this->canSeeMitraRevenue();
        $rows = $this->ispOnly(Payment::whereBetween('paid_at', [$start, $end]), $hide)
            ->selectRaw('COALESCE(method, "lainnya") as method, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('method')->get();
        return [
            'month'    => $month,
            'methods'  => $rows,
            'grand_total' => (float) $rows->sum('total'),
        ] + ($hide ? ['note' => self::MITRA_HIDDEN_NOTE] : []);
    }

    private function outstandingSummary(): array
    {
        $perReseller = Reseller::orderBy('name')->get(['id', 'name'])
            ->map(function ($r) {
                $unpaid = Invoice::whereHas('customer', fn ($q) => $q->where('reseller_id', $r->id))
                    ->whereIn('status', ['unpaid', 'overdue']);
                return [
                    'reseller'        => $r->name,
                    'unpaid_count'    => (clone $unpaid)->count(),
                    'unpaid_amount'   => (float) (clone $unpaid)->sum(DB::raw('total_amount - paid_amount')),
                ];
            })->all();
        $grand = (float) Invoice::whereIn('status', ['unpaid', 'overdue'])->sum(DB::raw('total_amount - paid_amount'));

        return [
            'grand_outstanding' => $grand,
            'per_reseller'      => $perReseller,
        ];
    }

    // ═════════ RESELLER ═════════

    private function listResellers(): array
    {
        return ['resellers' => Reseller::orderBy('name')
            ->get(['id', 'name', 'commission_percent'])
            ->map(fn ($r) => [
                'name'               => $r->name,
                'commission_percent' => (float) $r->commission_percent,
                'customers'          => Customer::where('reseller_id', $r->id)->count(),
                'active'             => Customer::where('reseller_id', $r->id)->where('status', 'active')->count(),
            ])->all()];
    }

    private function resellerPerformance(array $args): array
    {
        $monthFrom = $args['month_from'] ?? now()->subMonths(2)->format('Y-m');
        $monthTo   = $args['month_to']   ?? now()->format('Y-m');
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $monthFrom)->startOfMonth();
            $end   = \Carbon\Carbon::createFromFormat('Y-m', $monthTo)->endOfMonth();
        } catch (\Throwable) { $start = now()->startOfMonth(); $end = now()->endOfMonth(); }

        $hide = !$this->canSeeMitraRevenue();
        $rows = Reseller::orderBy('name')->get(['id', 'name'])
            ->map(function ($r) use ($start, $end, $hide) {
                $base = Invoice::whereHas('customer', fn ($q) => $q->where('reseller_id', $r->id))
                    ->whereBetween('period_start', [$start->toDateString(), $end->toDateString()]);
                $total      = (clone $base)->count();
                $paid       = (clone $base)->where('status', 'paid')->count();
                $paidAmount = $hide ? null : (float) (clone $base)->where('status', 'paid')->sum('total_amount');
                return [
                    'reseller'   => $r->name,
                    'active'     => Customer::where('reseller_id', $r->id)->where('status', 'active')->count(),
                    'total_inv'  => $total,
                    'paid_inv'   => $paid,
                    'paid_pct'   => $total > 0 ? round($paid / $total * 100, 1) : 0,
                    'revenue'    => $paidAmount,
                ];
            })
            ->sortByDesc($hide ? 'paid_inv' : 'revenue')->values()->all();
        return ['period' => "{$monthFrom} → {$monthTo}", 'ranking' => $rows]
            + ($hide ? ['note' => 'Revenue reseller disembunyikan — hanya Developer yang dapat melihat pemasukan mitra. Ranking memakai jumlah invoice lunas.'] : []);
    }

    // ═════════ PAKET, ZONA, INFRA ═════════

    private function listPackages(): array
    {
        return ['packages' => Package::where('is_active', true)
            ->orderBy('price')->get(['id', 'name', 'price', 'speed_limit', 'billing_cycle', 'reseller_id'])
            ->map(fn ($p) => [
                'name'      => $p->name,
                'price'     => (float) $p->price,
                'speed'     => $p->speed_limit,
                'cycle'     => $p->billing_cycle,
                'owner'     => $p->reseller_id ? 'reseller' : 'admin',
                'customers' => Customer::where('package_id', $p->id)->count(),
            ])->all()];
    }

    private function packagePopularity(): array
    {
        $hide = !$this->canSeeMitraRevenue();
        $rows = Package::orderBy('price')->get(['id', 'name', 'price'])
            ->map(function ($p) use ($hide) {
                $custCount = Customer::where('package_id', $p->id)->count();
                // Estimasi pendapatan: tanpa akses pemasukan mitra hanya dari pelanggan ISP.
                $revCount  = $hide ? Customer::where('package_id', $p->id)->whereNull('reseller_id')->count() : $custCount;
                $monthlyRevenue = $revCount * (float) $p->price;
                return [
                    'package'         => $p->name,
                    'price'           => (float) $p->price,
                    'customers'       => $custCount,
                    'est_monthly_rev' => $monthlyRevenue,
                ];
            })->sortByDesc('customers')->values()->all();
        return ['packages' => $rows] + ($hide ? ['note' => self::MITRA_HIDDEN_NOTE] : []);
    }

    private function listZones(): array
    {
        return ['zones' => Zone::orderBy('name')->get(['id', 'name', 'reseller_id'])
            ->map(fn ($z) => [
                'name'      => $z->name,
                'owner'     => $z->reseller_id ? 'reseller' : 'admin',
                'customers' => Customer::where('zone_id', $z->id)->count(),
            ])->all()];
    }

    private function mikrotikStatus(): array
    {
        return ['devices' => \App\Models\MikrotikDevice::orderBy('name')
            ->get(['id', 'name', 'host', 'is_active', 'last_connected'])
            ->map(fn ($d) => [
                'name'           => $d->name,
                'host'           => $d->host,
                'is_active'      => (bool) $d->is_active,
                'last_connected' => optional($d->last_connected)->format('Y-m-d H:i'),
            ])->all()];
    }

    private function statsTickets(): array
    {
        $base = DB::table('tickets');
        return [
            'open'        => (clone $base)->where('status', 'open')->count(),
            'in_progress' => (clone $base)->where('status', 'in_progress')->count(),
            'resolved'    => (clone $base)->where('status', 'resolved')->count(),
            'closed'      => (clone $base)->where('status', 'closed')->count(),
            'by_type'     => (clone $base)->select('type', DB::raw('count(*) as count'))->groupBy('type')->get(),
        ];
    }

    // ═════════ OLT / ONU ═════════

    private function listOlts(): array
    {
        return ['olts' => \App\Models\OltDevice::orderBy('name')
            ->get(['id', 'name', 'brand', 'model', 'host', 'connection_type', 'is_active', 'last_connected'])
            ->map(fn ($d) => [
                'id'             => $d->id,
                'name'           => $d->name,
                'brand'          => $d->brand,
                'model'          => $d->model,
                'host'           => $d->host,
                'is_active'      => (bool) $d->is_active,
                'last_connected' => optional($d->last_connected)->format('Y-m-d H:i'),
            ])->all()];
    }

    /**
     * Konek Telnet ke OLT (paksa connection_type telnet tanpa menyimpan ke DB,
     * sama seperti OltController). Return [OltService, OltDevice] atau throw.
     */
    private function connectOlt(array $args): array
    {
        $olt = \App\Models\OltDevice::find((int) ($args['olt_id'] ?? 0));
        if (!$olt) {
            throw new \RuntimeException('OLT tidak ditemukan — cek olt_id via tool list_olts.');
        }
        if (empty($olt->host) || empty($olt->username)) {
            throw new \RuntimeException("Konfigurasi Telnet OLT \"{$olt->name}\" belum lengkap (host/username).");
        }

        $device = $olt->replicate(['id']);
        $device->id = $olt->id;
        $device->connection_type = 'telnet';

        $svc = new OltService();
        if (!$svc->connect($device)) {
            throw new \RuntimeException($svc->getLastError() ?: "Gagal konek Telnet ke OLT \"{$olt->name}\".");
        }
        return [$svc, $olt];
    }

    private function oltUnconfiguredOnts(array $args): array
    {
        $oltId    = (int) ($args['olt_id'] ?? 0);
        $cacheKey = 'olt_unconfig_' . $oltId; // key sama dengan halaman OLT agar cache shared

        if (empty($args['refresh']) && ($cached = Cache::get($cacheKey))) {
            return [
                'onts'      => $cached['onts'],
                'jumlah'    => count($cached['onts']),
                'cached_at' => $cached['at'],
                'note'      => 'Hasil dari cache (maks 5 menit). Panggil lagi dengan refresh=true untuk ambil langsung dari OLT.',
            ];
        }

        [$svc, $olt] = $this->connectOlt($args);
        try {
            $result = $svc->getUnconfigOntList();
        } finally {
            $svc->disconnect();
        }

        Cache::put($cacheKey, ['onts' => $result['onts'], 'raw' => $result['raw'], 'at' => now()->toDateTimeString()], 300);

        return ['olt' => $olt->name, 'onts' => $result['onts'], 'jumlah' => count($result['onts'])];
    }

    private function oltRegisterOnt(array $args): array
    {
        foreach (['olt_id', 'port', 'ont_id', 'sn', 'type', 'name', 'profile', 'vlan'] as $req) {
            if (!isset($args[$req]) || trim((string) $args[$req]) === '') {
                return ['error' => "Parameter \"{$req}\" wajib diisi. Tanyakan ke admin bila belum jelas."];
            }
        }
        if (!preg_match('/^\d+\/\d+\/\d+$/', (string) $args['port'])) {
            return ['error' => 'Format port harus shelf/slot/port, contoh "1/1/3".'];
        }

        [$svc, $olt] = $this->connectOlt($args);
        try {
            $result = $svc->registerOnt(
                (string) $args['port'],
                (string) $args['ont_id'],
                strtoupper(trim((string) $args['sn'])),
                (string) $args['type'],
                (string) $args['name'],
                (int) ($args['gemport'] ?? 1),
                (int) ($args['service_port'] ?? 1),
                (int) ($args['vport'] ?? 1),
                (int) $args['vlan'],
                (int) ($args['user_vlan'] ?? $args['vlan']),
                (int) ($args['tcont'] ?? 1),
                (string) $args['profile'],
                (int) ($args['service'] ?? 1),
                (string) ($args['pppoe_username'] ?? ''),
                (string) ($args['pppoe_password'] ?? ''),
            );
        } finally {
            $svc->disconnect();
        }

        Cache::forget('olt_unconfig_' . $olt->id); // refresh card uncfg di halaman OLT

        ActivityLogger::log('ai_assistant', 'olt_register_ont',
            "AI Assistant register ONU SN {$args['sn']} di OLT {$olt->name} port {$args['port']}:{$args['ont_id']}",
            ['level' => ($result['success'] ?? false) ? 'info' : 'warning']);

        return $result;
    }

    private function oltSendCli(array $args): array
    {
        $command = trim((string) ($args['command'] ?? ''));
        if ($command === '') {
            return ['error' => 'Parameter "command" wajib diisi.'];
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $command)), fn ($l) => $l !== ''));

        // Blokir perintah berbahaya level chassis. "reboot" per-ONU (dalam pon-onu-mng) tetap boleh.
        foreach ($lines as $line) {
            if (preg_match('/^(reload|format|erase)\b|^delete\s+(flash|file|startup)/i', $line)) {
                return ['error' => "Perintah \"{$line}\" ditolak — berisiko mematikan/menghapus konfigurasi seluruh OLT. Jalankan manual di terminal bila memang diperlukan."];
            }
        }

        $timeout = max(3, min((int) ($args['timeout'] ?? 10), 30));

        [$svc, $olt] = $this->connectOlt($args);
        $transcript = [];
        try {
            foreach ($lines as $line) {
                $out = $svc->sendCommand($line, $timeout);
                $transcript[] = "> {$line}\n" . trim($out);
            }
        } finally {
            $svc->disconnect();
        }

        ActivityLogger::log('ai_assistant', 'olt_send_cli',
            "AI Assistant kirim CLI ke OLT {$olt->name}: " . \Illuminate\Support\Str::limit(implode(' | ', $lines), 300));

        return ['olt' => $olt->name, 'output' => implode("\n\n", $transcript)];
    }

    // ═════════ DATABASE INTROSPECTION ═════════

    private function listTables(): array
    {
        $conn = DB::getDefaultConnection();
        $rows = DB::select('SHOW TABLES');
        $key = "Tables_in_" . config("database.connections.{$conn}.database");
        $tables = [];
        foreach ($rows as $r) {
            $name = $r->{$key} ?? array_values((array) $r)[0];
            try {
                $count = (int) DB::table($name)->count();
            } catch (\Throwable) { $count = -1; }
            $tables[] = ['name' => $name, 'rows' => $count];
        }
        return ['connection' => $conn, 'count' => count($tables), 'tables' => $tables];
    }

    private function describeTable(array $args): array
    {
        $table = trim((string) ($args['table'] ?? ''));
        if ($table === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) return ['error' => 'Nama tabel tidak valid.'];
        if (!Schema::hasTable($table)) return ['error' => "Tabel \"{$table}\" tidak ada."];

        $columns = DB::select("SHOW COLUMNS FROM {$table}");
        $cols = array_map(fn ($c) => [
            'column'   => $c->Field,
            'type'     => $c->Type,
            'nullable' => $c->Null === 'YES',
            'key'      => $c->Key,
            'default'  => $c->Default,
        ], $columns);
        return ['table' => $table, 'columns' => $cols, 'row_count' => DB::table($table)->count()];
    }

    private function runSql(array $args): array
    {
        $sql = trim((string) ($args['sql'] ?? ''));
        if ($sql === '') return ['error' => 'SQL kosong.'];

        // Strip trailing semicolon, lowercase untuk cek
        $normalized = strtolower(rtrim($sql, "; \t\n\r"));

        // Hanya SELECT yang boleh
        if (!str_starts_with($normalized, 'select')) {
            return ['error' => 'Hanya SELECT yang diizinkan.'];
        }
        // Block kata-kata berbahaya
        $forbidden = ['insert ', 'update ', 'delete ', 'drop ', 'truncate ', 'alter ',
            'create ', 'rename ', 'grant ', 'revoke ', 'load_file', 'into outfile', 'into dumpfile', '--', '/*'];
        foreach ($forbidden as $bad) {
            if (str_contains($normalized, $bad)) {
                return ['error' => "Query mengandung keyword tidak diizinkan: \"{$bad}\""];
            }
        }
        // Multiple statements via semicolon di tengah
        if (str_contains(rtrim($sql, "; \t\n\r"), ';')) {
            return ['error' => 'Multiple statements tidak diizinkan.'];
        }
        // Pemasukan mitra hanya untuk Developer: SQL bebas atas data keuangan/reseller ditolak
        // (bisa dipakai menghitung total pemasukan reseller). Pakai tool ringkasan yang sudah tersaring.
        if (!$this->canSeeMitraRevenue()
            && preg_match('/\b(payments|invoices|reseller[a-z_]*|commission[a-z_]*|reseller_id)\b/', $normalized)) {
            return ['error' => 'SQL bebas atas data tagihan/pembayaran/reseller tidak diizinkan untuk akun Anda (pemasukan mitra hanya untuk Developer). Gunakan tool ringkasan seperti revenue_summary atau search_invoices.'];
        }

        // Inject LIMIT otomatis kalau belum ada
        if (!preg_match('/\blimit\b/i', $sql)) {
            $sql = rtrim($sql, "; \t\n\r") . ' LIMIT ' . self::SQL_MAX_LIMIT;
        }

        try {
            $rows = DB::select($sql);
            $arr  = array_map(fn ($r) => (array) $r, $rows);
            return [
                'sql'    => $sql,
                'count'  => count($arr),
                'rows'   => array_slice($arr, 0, self::SQL_MAX_LIMIT),
                'note'   => count($arr) >= self::SQL_MAX_LIMIT ? 'Hasil di-cap di ' . self::SQL_MAX_LIMIT . ' baris.' : null,
            ];
        } catch (\Throwable $e) {
            return ['error' => 'SQL error: ' . $e->getMessage()];
        }
    }

    // ═════════ CODE READING ═════════

    private function isPathAllowed(string $relPath): bool
    {
        $relPath = ltrim($relPath, '/');
        if (str_contains($relPath, '..')) return false;
        foreach (self::CODE_WHITELIST as $allowed) {
            if (str_starts_with($relPath, $allowed)) return true;
        }
        return false;
    }

    private function listCodeFiles(array $args): array
    {
        $dir     = ltrim($args['directory'] ?? 'app/', '/');
        $pattern = $args['pattern'] ?? '*.php';
        if (!$this->isPathAllowed($dir)) return ['error' => "Directory \"{$dir}\" tidak diizinkan."];
        if (!preg_match('/^[a-zA-Z0-9_.\-\*\?]+$/', $pattern)) return ['error' => 'Pattern tidak valid.'];

        $base = base_path($dir);
        if (!is_dir($base)) return ['error' => "Directory \"{$dir}\" tidak ada."];

        $files = [];
        $rii = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($rii as $f) {
            if (!$f->isFile()) continue;
            if (!fnmatch($pattern, $f->getFilename())) continue;
            $rel = str_replace(base_path() . '/', '', $f->getPathname());
            $files[] = ['path' => $rel, 'size' => $f->getSize(), 'lines' => $this->countLines($f->getPathname())];
            if (count($files) >= 200) break;
        }
        usort($files, fn ($a, $b) => strcmp($a['path'], $b['path']));
        return ['directory' => $dir, 'count' => count($files), 'files' => $files];
    }

    private function countLines(string $path): int
    {
        $count = 0;
        $h = @fopen($path, 'r');
        if (!$h) return 0;
        while (!feof($h)) { fgets($h); $count++; }
        fclose($h);
        return $count;
    }

    private function readCodeFile(array $args): array
    {
        $path  = ltrim((string) ($args['path'] ?? ''), '/');
        if ($path === '') return ['error' => 'path wajib diisi'];
        if (!$this->isPathAllowed($path)) return ['error' => "Path \"{$path}\" tidak diizinkan."];

        $abs = base_path($path);
        if (!is_file($abs)) return ['error' => "File \"{$path}\" tidak ada."];

        $start = max(1, (int) ($args['start_line'] ?? 1));
        $lines = min(self::CODE_MAX_LINES, max(1, (int) ($args['lines'] ?? 500)));

        $h = fopen($abs, 'r');
        $current = 0;
        $out = [];
        while (!feof($h)) {
            $line = fgets($h);
            $current++;
            if ($current < $start) continue;
            if (count($out) >= $lines) break;
            $out[] = sprintf('%5d: %s', $current, rtrim($line, "\n"));
        }
        fclose($h);
        return [
            'path'  => $path,
            'start' => $start,
            'shown' => count($out),
            'total_lines' => $this->countLines($abs),
            'content' => implode("\n", $out),
        ];
    }

    private function searchCode(array $args): array
    {
        $pattern = trim((string) ($args['pattern'] ?? ''));
        if ($pattern === '') return ['error' => 'pattern wajib diisi'];
        if (strlen($pattern) > 200) return ['error' => 'Pattern terlalu panjang.'];

        $dir = ltrim($args['directory'] ?? 'app/', '/');
        if (!$this->isPathAllowed($dir)) return ['error' => "Directory tidak diizinkan."];

        $limit = min(50, max(1, (int) ($args['limit'] ?? 30)));
        $base  = base_path($dir);
        if (!is_dir($base)) return ['error' => "Directory tidak ada."];

        // Use grep for speed (better than PHP recursive iterator for large codebases)
        $escaped = escapeshellarg($pattern);
        $baseEsc = escapeshellarg($base);
        $cmd = "grep -rn --include='*.php' --include='*.blade.php' -F {$escaped} {$baseEsc} 2>/dev/null | head -" . ($limit + 5);
        $out = @shell_exec($cmd);
        if (!$out) return ['matches' => [], 'count' => 0];

        $matches = [];
        foreach (explode("\n", trim($out)) as $line) {
            if ($line === '') continue;
            if (count($matches) >= $limit) break;
            // Format: /full/path:LINE:content
            if (preg_match('/^(.+?):(\d+):(.*)$/', $line, $m)) {
                $matches[] = [
                    'path' => str_replace(base_path() . '/', '', $m[1]),
                    'line' => (int) $m[2],
                    'text' => mb_substr(trim($m[3]), 0, 200),
                ];
            }
        }
        return ['pattern' => $pattern, 'count' => count($matches), 'matches' => $matches];
    }

    // ═════════ CHART GENERATION ═════════

    /**
     * Return spec Chart.js. Frontend AI widget akan detect dan render.
     * Marker `__chart_spec__` agar bisa dipisahkan dari hasil tool biasa.
     */
    private function generateChart(array $args): array
    {
        $type   = $args['type'] ?? 'bar';
        $labels = $args['labels'] ?? [];
        $datasets = $args['datasets'] ?? [];
        $title  = $args['title'] ?? '';

        if (!in_array($type, ['bar', 'line', 'pie', 'doughnut'], true)) {
            return ['error' => 'type harus bar/line/pie/doughnut.'];
        }
        if (empty($labels) || empty($datasets)) {
            return ['error' => 'labels dan datasets wajib diisi.'];
        }

        $colors = [
            'rgba(59, 130, 246, 0.85)',  // blue
            'rgba(16, 185, 129, 0.85)',  // green
            'rgba(245, 158, 11, 0.85)',  // amber
            'rgba(239, 68, 68, 0.85)',   // red
            'rgba(139, 92, 246, 0.85)',  // purple
            'rgba(6, 182, 212, 0.85)',   // cyan
            'rgba(236, 72, 153, 0.85)',  // pink
        ];

        $ds = [];
        foreach ($datasets as $i => $d) {
            $color = $colors[$i % count($colors)];
            $ds[] = [
                'label'           => $d['label'] ?? "Dataset " . ($i + 1),
                'data'            => $d['data'] ?? [],
                'backgroundColor' => in_array($type, ['pie', 'doughnut'], true) ? $colors : $color,
                'borderColor'     => $color,
                'borderWidth'     => 2,
            ];
        }

        $spec = [
            'type' => $type,
            'data' => ['labels' => $labels, 'datasets' => $ds],
            'options' => [
                'responsive' => true,
                'plugins' => [
                    'title'  => ['display' => $title !== '', 'text' => $title, 'font' => ['size' => 14]],
                    'legend' => ['position' => in_array($type, ['pie', 'doughnut'], true) ? 'right' : 'top'],
                ],
            ],
        ];
        return ['__chart_spec__' => $spec, 'title' => $title];
    }
}

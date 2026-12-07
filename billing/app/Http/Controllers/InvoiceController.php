<?php
namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Customer;
use App\Services\InvoiceService;
use App\Services\InvoiceTemplateService;
use App\Services\DokuService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoiceService) {}

    /**
     * Export Excel tagihan bulanan (pelanggan non-reseller) sesuai filter aktif
     * di halaman index — search, status, month, year, zona, metode bayar.
     */
    public function export(Request $request)
    {
        // Export ribuan baris → PhpSpreadsheet butuh memori besar sesaat.
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $month = $request->has('month') ? ($request->month ?: null) : now()->month;
        $year  = $request->has('year')  ? ($request->year  ?: null) : now()->year;
        // Alias period=Y-m (konvensi link widget dashboard/APK) bila month/year tak dikirim.
        if (!$request->has('month') && !$request->has('year')
            && preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('period'), $pm)) {
            $year = (int) $pm[1]; $month = (int) $pm[2];
        }

        $sz = safe_zone_ids();
        $q = Invoice::with(['customer.zone', 'package'])
            ->whereHas('customer', fn ($c) => $c->whereNull('reseller_id')
                ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)))
            ->where('is_manual', false)
            ->latest();
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($q); // MULTI CABANG

        if ($request->search) {
            $search  = $request->search;
            $numOnly = preg_replace('/\D/', '', $search);
            $q->where(function ($q) use ($search, $numOnly) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($c) use ($search, $numOnly) {
                      $c->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_id', 'like', "%{$search}%");
                      if (strlen($numOnly) >= 5) {
                          foreach (Customer::phoneVariants($numOnly) as $v) {
                              $c->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                          }
                      }
                  });
            });
        }
        if ($request->status) {
            self::applyStatusFilter($q, (string) $request->status);
        }
        if ($month) $q->whereMonth('period_start', $month);
        if ($year)  $q->whereYear('period_start', $year);
        if ($request->zone_id) $q->whereHas('customer', fn($c) => $c->where('zone_id', $request->zone_id));
        if ($pm = $request->input('payment_method')) {
            if ($pm === '_none') {
                $q->where(fn($w) => $w->whereNull('payment_method')->orWhere('payment_method', ''));
            } else {
                $q->where('payment_method', $pm);
            }
        }

        $total       = (clone $q)->count();
        $periodLabel = $this->periodLabel($month, $year);
        $fileName    = 'tagihan-bulanan-' . str_replace([' ', '/'], '-', strtolower($periodLabel)) . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\InvoiceExport($q, 'Tagihan Bulanan', $periodLabel, false, $total),
            $fileName
        );
    }

    /** Label periode untuk judul/file export. */
    private function periodLabel(?int $month, ?int $year): string
    {
        if ($month && $year) {
            return \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY');
        }
        if ($year)  return 'Tahun ' . $year;
        if ($month) return \Carbon\Carbon::create(now()->year, $month, 1)->locale('id')->isoFormat('MMMM');
        return 'Semua Periode';
    }

    /**
     * Filter status invoice. Selain status tunggal (unpaid/paid/...), mendukung alias
     * dari widget dashboard:
     *  - pending_due  → dipending (scope pendingDue)
     *  - open (alias outstanding)   → belum lunas: unpaid + overdue + partial
     *  - past_due (alias jatuh_tempo) → belum lunas, due_date < hari ini, tanpa pending_due_date
     * Nama open/past_due sama dengan modul APK native (app/AppModules).
     * Dipakai juga oleh KemitraanController (halaman tagihan reseller).
     */
    public static function applyStatusFilter($q, string $status): void
    {
        if ($status === '') return;
        match ($status) {
            'pending_due' => $q->pendingDue(),
            'open', 'outstanding'     => $q->whereIn('status', ['unpaid', 'overdue', 'partial']),
            'past_due', 'jatuh_tempo' => $q->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->where('due_date', '<', today())
                ->whereNull('pending_due_date'),
            default       => $q->where('status', $status),
        };
    }

    public function index(Request $request)
    {
        // Jika parameter ada di URL (termasuk kosong = "Semua"), gunakan nilainya; jika tidak ada sama sekali (kunjungan pertama), default bulan ini
        $month = $request->has('month') ? ($request->month ?: null) : now()->month;
        $year  = $request->has('year')  ? ($request->year  ?: null) : now()->year;
        // Alias period=Y-m (konvensi link widget dashboard/APK) bila month/year tak dikirim.
        if (!$request->has('month') && !$request->has('year')
            && preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('period'), $pm)) {
            $year = (int) $pm[1]; $month = (int) $pm[2];
        }

        // Invoice pelanggan reseller punya halaman terpisah di Kemitraan — keluar dari tagihan utama
        // Invoice manual (pemasangan baru, aktivasi ulang, dll) masuk ke halaman Invoice Manual
        $sz = safe_zone_ids();
        $q = Invoice::with(['customer', 'package', 'payments'])
            ->whereHas('customer', fn ($c) => $c->whereNull('reseller_id')
                ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)))
            ->where('is_manual', false)
            ->latest();
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($q); // MULTI CABANG

        if ($request->search) {
            $search  = $request->search;
            $numOnly = preg_replace('/\D/', '', $search);
            $q->where(function ($q) use ($search, $numOnly) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($c) use ($search, $numOnly) {
                      $c->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_id', 'like', "%{$search}%");
                      // Pencarian nomor WA/HP: dukung format 08 dan 628
                      if (strlen($numOnly) >= 5) {
                          foreach (\App\Models\Customer::phoneVariants($numOnly) as $v) {
                              $c->orWhere('whatsapp', 'like', "%{$v}%")
                                ->orWhere('phone', 'like', "%{$v}%");
                          }
                      }
                  });
            });
        }
        if ($request->status) {
            self::applyStatusFilter($q, (string) $request->status);
        }
        if ($month) $q->whereMonth('period_start', $month);
        if ($year)  $q->whereYear('period_start', $year);
        if ($request->zone_id) {
            $q->whereHas('customer', fn($c) => $c->where('zone_id', $request->zone_id));
        }
        // Filter berdasarkan metode pembayaran. "_none" = belum ada metode (NULL/kosong).
        if ($pm = $request->input('payment_method')) {
            if ($pm === '_none') {
                $q->where(fn($w) => $w->whereNull('payment_method')->orWhere('payment_method', ''));
            } else {
                $q->where('payment_method', $pm);
            }
        }

        $zones   = \App\Models\Zone::safeMode()->orderBy('name')->get();
        $regionals = \App\Models\Regional::orderBy('name')->get();
        $paymentMethods = $this->availablePaymentMethods(/* kemitraan */ false);
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100, 500, 1000]) ? (int) $request->per_page : 10;
        $invoices = $q->paginate($perPage)->appends(array_merge(
            $request->only(['search', 'status', 'zone_id', 'payment_method', 'per_page']),
            ['month' => $month ?? '', 'year' => $year ?? '']
        ));

        // Base query untuk stats — ikuti filter bulan, tahun, zona, exclude reseller dan invoice manual
        $base = Invoice::query()->whereHas('customer', fn($c) => $c->whereNull('reseller_id')
            ->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)))->where('is_manual', false);
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($base); // MULTI CABANG
        if ($month) $base->whereMonth('period_start', $month);
        if ($year)  $base->whereYear('period_start', $year);
        if ($request->zone_id) $base->whereHas('customer', fn($c) => $c->where('zone_id', $request->zone_id));

        $overdueBase = (clone $base)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->where('due_date', '<', today())
            ->where(fn($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()));

        $pendingBase = (clone $base)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->whereNotNull('pending_due_date')
            ->where('pending_due_date', '>=', today());

        $stats = [
            'total'                 => (clone $base)->count(),
            'total_amount'          => (clone $base)->sum('total_amount'),
            'paid'                  => (clone $base)->where('status', 'paid')->count(),
            'unpaid'                => (clone $base)->whereIn('status', ['unpaid', 'overdue'])->count(),
            'overdue'               => (clone $overdueBase)->count(),
            'pending_due'           => (clone $pendingBase)->count(),
            'temporarily_off'       => (clone $base)->where('status', 'temporarily_off')->count(),
            'paid_amount'           => (clone $base)->where('status', 'paid')->sum('total_amount'),
            'unpaid_amount'         => (clone $base)->whereIn('status', ['unpaid', 'overdue'])->sum('total_amount'),
            'overdue_amount'        => (clone $overdueBase)->sum('total_amount'),
            'pending_due_amount'    => (clone $pendingBase)->sum('total_amount'),
            'temporarily_off_amount'=> (clone $base)->where('status', 'temporarily_off')->sum('total_amount'),
        ];

        $allAddons = \App\Models\Addon::orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
        // Rekening aktif terdaftar — untuk modal "Terima Uang" titip (pilih cash/transfer).
        $bankAccounts = \App\Models\BankAccount::active()->orderBy('bank_type')->get();
        return view('invoices.index', compact('invoices', 'stats', 'zones', 'regionals', 'paymentMethods', 'month', 'year', 'allAddons', 'bankAccounts'));
    }

    /**
     * Daftar invoice dengan status Titip Bayar (punya pembayaran is_titip).
     * Submenu "Titip Bayar" pada menu Invoice. Filter: search, status setoran.
     */
    /**
     * Query invoice dengan pembayaran titip, sudah menerapkan SEMUA filter
     * (owner, reseller_id, settle, month, search). Dipakai bersama oleh halaman & export.
     */
    private function titipBayarQuery(Request $request)
    {
        $sz = safe_zone_ids();
        $q = Invoice::with(['customer.reseller', 'package', 'payments'])
            ->whereHas('customer', fn($c) => $c->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)))
            ->whereHas('payments', fn($p) => $p->where('is_titip', true));
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($q); // MULTI CABANG

        // Filter pemilik: ISP (tanpa reseller) / Reseller. Default: tampilkan keduanya.
        if ($request->owner === 'isp') {
            $q->whereHas('customer', fn($c) => $c->whereNull('reseller_id'));
        } elseif ($request->owner === 'reseller') {
            $q->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id'));
        }

        // Filter per reseller tertentu — hanya relevan saat pemilik = Reseller.
        $resellerId = $request->owner === 'reseller' ? (int) $request->input('reseller_id') : 0;
        if ($resellerId > 0) {
            $q->whereHas('customer', fn($c) => $c->where('reseller_id', $resellerId));
        }

        // Filter status setoran: settled / unsettled
        if ($request->settle === 'settled') {
            $q->whereHas('payments', fn($p) => $p->where('is_titip', true)->whereNotNull('titip_settled_at'));
        } elseif ($request->settle === 'unsettled') {
            $q->whereHas('payments', fn($p) => $p->where('is_titip', true)->whereNull('titip_settled_at'));
        }

        // Filter bulan berdasarkan tanggal pembayaran titip (paid_at). Format: Y-m.
        if (preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('month'), $mm)) {
            $q->whereHas('payments', fn($p) => $p->where('is_titip', true)
                ->whereYear('paid_at', $mm[1])->whereMonth('paid_at', $mm[2]));
        }

        if ($request->search) {
            $search = $request->search;
            $q->where(function ($w) use ($search) {
                $w->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_id', 'like', "%{$search}%"))
                  ->orWhereHas('payments', fn($p) => $p->where('is_titip', true)
                        ->where('titip_by', 'like', "%{$search}%"));
            });
        }

        return $q;
    }

    /** Export daftar titip bayar ke Excel — mengikuti filter yang sedang aktif. */
    public function titipBayarExport(Request $request)
    {
        @ini_set('memory_limit', '512M');
        $invoices = $this->titipBayarQuery($request)->latest()->get();
        $filename = 'titip-bayar-' . now()->format('Ymd-His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\TitipBayarExport($invoices),
            $filename
        );
    }

    public function titipBayar(Request $request)
    {
        $sz = safe_zone_ids();
        $q  = $this->titipBayarQuery($request);

        // Nilai filter dipakai lagi untuk statistik & payBase di bawah.
        $resellerId = $request->owner === 'reseller' ? (int) $request->input('reseller_id') : 0;
        $monthFilter = null;
        if (preg_match('/^(\d{4})-(\d{2})$/', (string) $request->input('month'), $mm)) {
            $monthFilter = [$mm[1], $mm[2]];
        }

        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 25;
        $invoices = $q->latest()->paginate($perPage)->withQueryString();

        // Statistik berdasarkan pembayaran titip (ikut scope zona + filter bulan bila dipilih)
        $payBase = \App\Models\Payment::where('is_titip', true)
            ->whereHas('customer', fn($c) => $c->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)));
        \App\Support\Features\Branch\BranchAccess::applyViaCustomer($payBase); // MULTI CABANG
        if ($monthFilter) {
            $payBase->whereYear('paid_at', $monthFilter[0])->whereMonth('paid_at', $monthFilter[1]);
        }
        if ($request->owner === 'isp') {
            $payBase->whereHas('customer', fn($c) => $c->whereNull('reseller_id'));
        } elseif ($request->owner === 'reseller') {
            $payBase->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id'));
        }
        if ($resellerId > 0) {
            $payBase->whereHas('customer', fn($c) => $c->where('reseller_id', $resellerId));
        }
        $stats = [
            'total'           => (clone $payBase)->count(),
            'total_amount'    => (clone $payBase)->sum('amount'),
            'settled'         => (clone $payBase)->whereNotNull('titip_settled_at')->count(),
            'settled_amount'  => (clone $payBase)->whereNotNull('titip_settled_at')->sum('amount'),
            'unsettled'       => (clone $payBase)->whereNull('titip_settled_at')->count(),
            'unsettled_amount'=> (clone $payBase)->whereNull('titip_settled_at')->sum('amount'),
        ];

        // Daftar bulan yang punya pembayaran titip (untuk dropdown filter) — ikut scope zona.
        $months = \App\Models\Payment::where('is_titip', true)
            ->whereHas('customer', fn($c) => $c->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz)))
            ->whereNotNull('paid_at')
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as ym")
            ->distinct()->orderByDesc('ym')->pluck('ym')
            ->map(fn ($ym) => [
                'value' => $ym,
                'label' => \Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('id')->isoFormat('MMMM YYYY'),
            ])->all();

        // Daftar reseller untuk dropdown filter (ikut scope safe mode).
        $resellers = \App\Models\Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        // Rekening aktif terdaftar — untuk modal "Terima Uang" pilih metode transfer.
        $bankAccounts = \App\Models\BankAccount::active()->orderBy('bank_type')->get();

        return view('invoices.titip-bayar', compact('invoices', 'stats', 'bankAccounts', 'months', 'resellers'));
    }

    /**
     * Build daftar metode pembayaran untuk dropdown filter.
     * Gabungan: nilai distinct dari DB (sesuai scope) + label readable.
     * Return: [['value' => '...', 'label' => '...'], ...]
     */
    private function availablePaymentMethods(bool $kemitraan): array
    {
        $labels = [
            'cash'       => 'Cash',
            'transfer'   => 'Transfer Bank',
            'doku'       => 'DOKU Checkout',
            'qris'       => 'QRIS',
            'va_bca'     => 'VA BCA',
            'va_bni'     => 'VA BNI',
            'va_bri'     => 'VA BRI',
            'va_mandiri' => 'VA Mandiri',
            'va_cimb'    => 'VA CIMB',
            'va_permata' => 'VA Permata',
            'va_bsi'     => 'VA BSI',
            'checkout'   => 'Checkout',
        ];

        // Ambil distinct values dari invoices dalam scope yg relevan
        $q = Invoice::query()->whereNotNull('payment_method')->where('payment_method', '!=', '');
        if ($kemitraan) {
            $q->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id'));
        } else {
            $q->whereHas('customer', fn($c) => $c->whereNull('reseller_id'));
        }
        $distinct = $q->distinct()->pluck('payment_method')->sort()->values();

        $options = [];
        foreach ($distinct as $val) {
            $options[] = [
                'value' => $val,
                'label' => $labels[$val] ?? ucfirst(str_replace('_', ' ', $val)),
            ];
        }
        return $options;
    }

    public function bulkAction(Request $request)
    {
        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');
        // Persetujuan Berjenjang (mati = tanpa efek): hapus / batal massal ditahan, diputar ulang saat disetujui.
        if (in_array($action, ['delete', 'cancel'], true) && \App\Support\Features\Approval\ActionRegistry::needs($gk = $action === 'delete' ? 'invoice_delete' : 'invoice_cancel')) {
            $nums = Invoice::whereIn('id', (array) $ids)->limit(20)->pluck('invoice_number')->implode(', ');
            return \App\Support\Features\Approval\ActionRegistry::hold($gk, count((array) $ids) === 1 ? Invoice::find(array_values((array) $ids)[0]) : null,
                ($action === 'delete' ? 'Hapus ' : 'Batalkan ') . count((array) $ids) . ' invoice',
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'bulkAction'),
                 'details' => ['Jumlah invoice' => count((array) $ids), 'Invoice' => $nums]]);
        }
        switch ($action) {
            case 'delete':
                Invoice::whereIn('id', $ids)->delete();
                return back()->with('success', count($ids) . ' invoice dihapus.');
            case 'cancel':
                Invoice::whereIn('id', $ids)->whereNotIn('status', ['paid'])->update(['status' => 'cancelled']);
                return back()->with('success', count($ids) . ' invoice dibatalkan.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    public function create(Request $request)
    {
        $kemitraanMode = $request->routeIs('kemitraan.invoices.create');
        $preselected   = $request->customer_id ? Customer::with('package')->find($request->customer_id) : null;
        return view('invoices.create', compact('preselected', 'kemitraanMode'));
    }

    public function searchCustomers(Request $request)
    {
        $q = trim($request->input('q', ''));
        if (strlen($q) < 1) {
            return response()->json([]);
        }

        $kemitraanMode = $request->routeIs('kemitraan.search-customers');
        $sz = safe_zone_ids(); $sr = safe_reseller_ids();

        $customers = \App\Support\Features\Branch\BranchAccess::applyToCustomers(Customer::active()) // MULTI CABANG
            ->with(['package', 'zone'])
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                      ->orWhere('customer_id', 'like', "%{$q}%");
            })
            ->when($kemitraanMode,
                fn($q) => $q->whereNotNull('reseller_id')->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr)),
                fn($q) => $q->whereNull('reseller_id')->when($sz !== null, fn($q) => $q->whereIn('zone_id', $sz))
            )
            ->orderBy('name')
            ->limit(30)
            ->get();

        return response()->json($customers->map(function ($c) {
            return [
                'id'          => $c->id,
                'name'        => $c->name,
                'sub'         => '(' . $c->customer_id . ') — ' . ($c->package->name ?? 'No Package'),
                'whatsapp'    => $c->whatsapp ?? '-',
                'zone'        => $c->zone?->name ?? '-',
                'package'     => $c->package?->name ?? '-',
                'status'      => $c->status ?? '-',
            ];
        })->values());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id'       => 'required|exists:customers,id',
            'period_start'      => 'required|date',
            'period_end'        => 'required|date|after:period_start',
            'due_date'          => 'required|date',
            'discount_amount'   => 'nullable|numeric|min:0',
            'notes'             => 'nullable|string',
            'is_new_customer'   => 'nullable|boolean',
            'use_admin_fee'     => 'nullable|boolean',
            'send_wa'           => 'nullable|boolean',
        ]);

        $sendWa = (bool) ($data['send_wa'] ?? true);

        // Cek overlap: tolak jika ada invoice aktif yang periodenya bertampalan
        $newStart = $data['period_start'];
        $newEnd   = $data['period_end'];

        $exists = Invoice::where('customer_id', $data['customer_id'])
            ->whereNotIn('status', ['cancelled'])
            ->where('period_start', '<=', $newEnd)
            ->where('period_end', '>=', $newStart)
            ->exists();

        if ($exists) {
            return back()
                ->withInput()
                ->withErrors(['period_start' => 'Invoice untuk pelanggan ini sudah ada pada periode tersebut atau periodenya bertumpang tindih.']);
        }

        // Pelanggan RESELLER yang BARU bergabung di bulan periode ini tidak ditagih bulanan
        // (bulan pertama sudah ditangani saat aktivasi/pemasangan). Kecuali invoice pemasangan baru.
        $cust = Customer::find($data['customer_id']);
        if (empty($data['is_new_customer']) && $cust && $cust->reseller_id && $cust->join_date
            && $cust->join_date->format('Y-m') === \Carbon\Carbon::parse($newStart)->format('Y-m')) {
            return back()->withInput()->withErrors([
                'customer_id' => "Pelanggan \"{$cust->name}\" baru bergabung " . $cust->join_date->isoFormat('MMMM YYYY')
                    . " — invoice bulanan untuk bulan tersebut dilewati (tidak dibuat).",
            ]);
        }

        // Persetujuan Berjenjang (mati = tanpa efek): invoice berdiskon ≥ ambang dibuat setelah disetujui.
        if (($disc = (float) ($data['discount_amount'] ?? 0)) > 0 && \App\Support\Features\Approval\ActionRegistry::needs('invoice_discount', $disc)) {
            return \App\Support\Features\Approval\ActionRegistry::hold('invoice_discount', $cust,
                'Invoice baru berdiskon ' . \App\Support\Features\Approval\ActionRegistry::rp($disc) . ' — ' . ($cust?->name ?? ''),
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'store'),
                 'details' => ['Pelanggan' => $cust ? "{$cust->name} ({$cust->customer_id})" : '-', 'Periode' => "{$newStart} s/d {$newEnd}",
                     'Diskon' => \App\Support\Features\Approval\ActionRegistry::rp($disc), 'Catatan' => $data['notes'] ?? null]],
                $disc);
        }

        $invoice = $this->invoiceService->create(
            $data['customer_id'],
            $data['period_start'],
            $data['period_end'],
            $data['due_date'],
            $data['discount_amount'] ?? 0,
            $data['notes'] ?? '',
            null,
            !empty($data['use_admin_fee']),
            false,
            $sendWa
        );

        if (!empty($data['is_new_customer'])) {
            $hours = (int) setting('new_customer_due_hours', 3);
            if ($hours < 1) $hours = 3;
            $invoice->update([
                'is_new_customer' => true,
                'is_manual'       => true,
                'manual_type'     => 'pemasangan_baru',
                'due_at'          => now()->addHours($hours),
            ]);
        }

        $kemitraanMode = $request->routeIs('kemitraan.invoices.store');
        $route = $kemitraanMode ? 'kemitraan.invoices.show' : 'invoices.show';
        $waInfo = $sendWa ? ' & notifikasi WA dikirim.' : ' (tanpa kirim WA).';
        return redirect()->route($route, $invoice)
            ->with('success', "Invoice {$invoice->invoice_number} berhasil dibuat{$waInfo}");
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['customer', 'package', 'items', 'payments.receivedBy']);
        $bankAccounts = \App\Models\BankAccount::active()->latest()->get();
        return view('invoices.show', compact('invoice', 'bankAccounts'));
    }

    public function edit(Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return back()->with('error', 'Invoice yang sudah lunas tidak bisa diedit.');
        }
        return view('invoices.edit', compact('invoice'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'invoice_number'  => 'required|string|max:50',
            'invoice_date'    => 'required|date',
            'due_date'        => 'required|date',
            'period_start'    => 'required|date',
            'period_end'      => 'required|date|after_or_equal:period_start',
            'discount_amount' => 'nullable|numeric|min:0',
            'notes'           => 'nullable|string',
            'status'          => 'required|in:unpaid,partial,paid,overdue,cancelled',
            'use_admin_fee'   => 'nullable|boolean',
        ]);

        // Nomor invoice boleh diedit, TAPI wajib tetap unik lintas Perusahaan A & B.
        // Kalau berubah dari nilai lama, pastikan belum dipakai invoice lain (di A maupun B).
        $newNumber = trim($data['invoice_number']);
        if ($newNumber !== $invoice->invoice_number && Invoice::existsAcrossCompanies($newNumber)) {
            return back()->withInput()
                ->withErrors(['invoice_number' => 'Nomor invoice sudah dipakai di Perusahaan A atau B. Pilih nomor lain.']);
        }

        // Persetujuan Berjenjang (mati = tanpa efek): ubah status → dibatalkan, atau diskon dinaikkan, ditahan
        // (seluruh isian edit diputar ulang saat disetujui).
        $gDisc = (float) ($data['discount_amount'] ?? 0);
        $gKey  = $data['status'] === 'cancelled' && $invoice->status !== 'cancelled' && \App\Support\Features\Approval\ActionRegistry::needs('invoice_cancel') ? 'invoice_cancel'
            : ($gDisc > (float) $invoice->discount_amount && \App\Support\Features\Approval\ActionRegistry::needs('invoice_discount', $gDisc) ? 'invoice_discount' : null);
        if ($gKey) {
            return \App\Support\Features\Approval\ActionRegistry::hold($gKey, $invoice,
                ($gKey === 'invoice_cancel' ? 'Batalkan invoice ' : 'Diskon ' . \App\Support\Features\Approval\ActionRegistry::rp($gDisc) . ' untuk invoice ') . $invoice->invoice_number,
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'update',
                    ['request', \App\Support\Features\Approval\Handlers\BaseHandler::modelArg($invoice)]),
                 'details' => ['Invoice' => $invoice->invoice_number, 'Pelanggan' => $invoice->customer?->name,
                     'Status' => $invoice->status . ' → ' . $data['status'],
                     'Diskon' => \App\Support\Features\Approval\ActionRegistry::rp((float) $invoice->discount_amount) . ' → ' . \App\Support\Features\Approval\ActionRegistry::rp($gDisc),
                     'Total sekarang' => \App\Support\Features\Approval\ActionRegistry::rp((float) $invoice->total_amount)]],
                $gKey === 'invoice_discount' ? $gDisc : (float) $invoice->total_amount);
        }

        $useAdminFee    = !empty($data['use_admin_fee']);
        $settingAdminFee = (float) setting('admin_fee', 5000);

        $periodStart  = \Carbon\Carbon::parse($data['period_start']);
        // EDIT invoice: hormati tanggal akhir periode yang diisi admin (mis. 1–25),
        // tidak lagi dipaksa ke akhir bulan seperti sebelumnya. Kalau end = akhir bulan,
        // hasil kalkulasi tetap sama dengan perilaku lama (backward compatible).
        $periodEnd    = \Carbon\Carbon::parse($data['period_end']);
        $packagePrice = (float) $invoice->package->price;
        $daysInMonth  = $periodStart->daysInMonth;
        $endsAtMonthEnd = $periodEnd->isSameDay($periodStart->copy()->endOfMonth());
        // Jumlah hari inklusif periode terpilih (dari tanggal saja).
        $selectedDays = $periodStart->startOfDay()->diffInDays($periodEnd->startOfDay()) + 1;

        if ($periodStart->day >= 26) {
            // Gratis: mulai 26–akhir bulan, nominal 0, langsung lunas
            $subtotal    = 0;
            $taxAmount   = 0;
            $discount    = 0;
            $adminFee    = 0;
            $total       = 0;
            $status      = 'paid';
            $paidAt      = $invoice->paid_at ?? now();
            $paidAmount  = 0;
            $itemDesc    = 'Gratis - ' . ($invoice->package->name ?? '')
                         . ' (' . $periodStart->isoFormat('D MMM')
                         . ' s/d ' . $periodEnd->isoFormat('D MMM YYYY') . ')';
        } elseif ($periodStart->day <= 7 && $endsAtMonthEnd) {
            // Bulan penuh: mulai 1–7 DAN berakhir di akhir bulan → tarif penuh.
            // Normalisasi tanggal mulai ke hari 1 (perilaku lama).
            // PPN INKLUSIF: subtotal = harga paket yang SUDAH termasuk PPN. tax_amount=0;
            // PPN diturunkan saat tampil (subtotal × pct/(100+pct)). total = subtotal + admin − diskon.
            $periodStart = $periodStart->copy()->startOfMonth();
            $subtotal    = $packagePrice;
            $taxAmount   = 0;
            $discount    = (float) ($data['discount_amount'] ?? 0);
            $adminFee    = $useAdminFee ? $settingAdminFee : 0;
            $total       = $subtotal + $adminFee - $discount;
            $status      = $data['status'];
            $paidAt      = null;
            $paidAmount  = $invoice->paid_amount;
            $itemDesc    = $invoice->package->name ?? ''
                         . ' - ' . $periodStart->isoFormat('MMMM YYYY');
        } else {
            // Prorate: berdasarkan jumlah hari periode terpilih (period_start s/d period_end).
            // PPN INKLUSIF: subtotal = hasil prorate yang SUDAH termasuk PPN. tax_amount=0;
            // PPN dipisah saat tampil. total = hasil prorate + admin − diskon (PPN tidak ditambah di atas).
            $periodDays  = max(1, $selectedDays);
            $subtotal    = round($packagePrice * $periodDays / $daysInMonth); // hasil prorate (termasuk PPN)
            $taxAmount   = 0;
            $discount    = (float) ($data['discount_amount'] ?? 0);
            $adminFee    = $useAdminFee ? $settingAdminFee : 0;
            $total       = $subtotal + $adminFee - $discount;
            $status      = $data['status'];
            $paidAt      = null;
            $paidAmount  = $invoice->paid_amount;
            $itemDesc    = $invoice->package->name ?? ''
                         . ' (' . $periodStart->isoFormat('D MMM')
                         . ' s/d ' . $periodEnd->isoFormat('D MMM YYYY') . ')'
                         . " [{$periodDays}/{$daysInMonth} hari - Prorate]";
        }

        $updateData = [
            'invoice_number'  => $newNumber,
            'invoice_date'    => $data['invoice_date'],
            'due_date'        => $data['due_date'],
            'period_start'    => $periodStart->toDateString(),
            'period_end'      => $periodEnd->toDateString(),
            'subtotal'        => $subtotal,
            'tax_amount'      => $taxAmount,
            'discount_amount' => $discount,
            'admin_fee'       => $adminFee,
            'total_amount'    => $total,
            'paid_amount'     => $paidAmount,
            'notes'           => $data['notes'] ?? '',
            'status'          => $status,
        ];
        if ($paidAt) $updateData['paid_at'] = $paidAt;

        $invoice->update($updateData);

        $invoice->items()->update([
            'unit_price'  => $subtotal,
            'total_price' => $subtotal,
            'description' => $itemDesc,
        ]);

        $moved = $this->applyNewInstallFlag($request, $invoice);

        // Invoice kemitraan/reseller: kembali ke halaman kemitraan supaya submenu sidebar
        // tetap "Tagihan Reseller", bukan "Invoice Bulanan".
        $route = $request->boolean('kemitraan_mode') ? 'kemitraan.invoices.show' : 'invoices.show';
        return redirect()->route($route, $invoice)
            ->with('success', 'Invoice berhasil diperbarui.' . ($moved ? ' Ditandai sebagai Invoice Pemasangan Baru & dipindah ke Invoice Manual.' : ''));
    }

    /**
     * Bila checkbox "Pemasangan baru" (mark_new_install) dicentang saat edit invoice
     * BULANAN: ubah invoice menjadi INVOICE MANUAL bertipe pemasangan_baru → otomatis
     * pindah ke daftar Invoice Manual & ditandai invoice pemasangan baru.
     * Return true bila baru dipindahkan.
     */
    private function applyNewInstallFlag(Request $request, Invoice $invoice): bool
    {
        if (!$request->boolean('mark_new_install')) return false;
        if ($invoice->is_manual && $invoice->manual_type === 'pemasangan_baru') return false; // sudah

        $invoice->update([
            'is_manual'       => true,
            'manual_type'     => 'pemasangan_baru',
            'is_new_customer' => true,
        ]);

        \App\Services\ActivityLogger::log('invoice', 'mark_new_install',
            "Invoice {$invoice->invoice_number} ditandai Pemasangan Baru & dipindah ke Invoice Manual");

        return true;
    }

    /**
     * Edit tanggal invoice (periode, tanggal tagihan, jatuh tempo). Aman dipakai pada
     * invoice yang sudah LUNAS — tidak menghapus pembayaran.
     *
     * Untuk invoice berbasis paket (ISP & reseller), tarif PRORATE ikut disesuaikan
     * sesuai ketentuan billing berdasarkan tanggal periode mulai:
     *   - tgl 1–5   : bulan penuh
     *   - tgl 6–25  : prorate (paket + addon ikut prorate, periode s/d akhir bulan)
     *   - tgl 26–akhir bulan : gratis (Rp 0)
     * Periode selesai untuk invoice paket selalu di-set ke akhir bulan periode mulai.
     *
     * Invoice tanpa paket (mis. manual) hanya diubah tanggalnya, tanpa recalc.
     */
    public function updateDates(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'invoice_date' => 'required|date',
            'due_date'     => 'required|date',
            'period_start' => 'nullable|date',
            'period_end'   => 'nullable|date|after_or_equal:period_start',
            // Bulan tagihan invoice manual (opsional): "YYYY-MM" → periode 1 bln penuh.
            // WAJIB array (regex mengandung "|" → kalau string dipecah Laravel = rusak).
            'billing_month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $update = [
            'invoice_date' => $data['invoice_date'],
            'due_date'     => $data['due_date'],
        ];

        $invoice->loadMissing(['package', 'customer', 'items']);
        $package = $invoice->package;

        // Prorate hanya untuk invoice bulanan berbasis paket (ISP & reseller).
        // Invoice manual (pemasangan/ad-hoc) tidak di-prorate walau punya paket.
        if ($package && !$invoice->is_manual && !empty($data['period_start'])) {
            $periodStart = \Carbon\Carbon::parse($data['period_start']);
            $periodEnd   = $periodStart->copy()->endOfMonth();
            $day         = (int) $periodStart->day;
            $daysInMonth = $periodStart->daysInMonth;

            // Rasio prorate sesuai ketentuan billing
            if ($day >= 26) {
                $ratio = 0.0;                                   // gratis
            } elseif ($day <= 5) {
                $ratio = 1.0;                                   // bulan penuh
            } else {
                // Hari inklusif dari tanggal saja (hindari pecahan dari endOfMonth 23:59:59 yang bikin lebih 1 hari).
                $periodDays = $daysInMonth - $day + 1;
                $ratio      = $periodDays / max(1, $daysInMonth);
            }

            // Harga paket penuh dari paket; harga addon penuh dari addon pelanggan
            // (urutan = konvensi item: item[0] = paket, sisanya = addon).
            $pkgFull = (float) $package->price;
            $addonFulls = collect();
            if (!empty($invoice->customer?->addon_ids)) {
                $addonFulls = \App\Models\Addon::whereIn('id', $invoice->customer->addon_ids)
                    ->orderBy('sort_order')->orderBy('name')->get()->values();
            }

            $pkgPrice = $ratio == 1.0 ? $pkgFull : round($pkgFull * $ratio);

            $items      = $invoice->items()->orderBy('id')->get();
            $addonItems = $items->slice(1)->values();
            $addonPrices = [];
            foreach ($addonItems as $i => $ai) {
                $full = isset($addonFulls[$i]) ? (float) $addonFulls[$i]->price : (float) $ai->total_price;
                $addonPrices[$i] = $ratio == 1.0 ? $full : round($full * $ratio);
            }

            // PPN INKLUSIF: subtotal (paket+addon hasil prorate) sudah termasuk PPN.
            // tax_amount=0; PPN diturunkan saat tampil. total = subtotal + admin − diskon (tidak ditambah di atas).
            $subtotal   = $pkgPrice + array_sum($addonPrices);
            $taxAmount  = 0;
            // Diskon & biaya admin dipertahankan; untuk gratis di-nol-kan.
            $discount = $day >= 26 ? 0.0 : (float) $invoice->discount_amount;
            $adminFee = $day >= 26 ? 0.0 : (float) $invoice->admin_fee;
            $total    = max(0, $subtotal + $adminFee - $discount);

            // Update item paket (item[0]) + item addon (sisanya)
            if ($items->isNotEmpty()) {
                $label   = $day >= 26 ? ' [Gratis]' : ($day >= 6 ? " [{$periodDays}/{$daysInMonth} hari - Prorate]" : '');
                $pkgDesc = ($package->name ?? 'Paket')
                    . ' (' . $periodStart->isoFormat('D MMM') . ' s/d ' . $periodEnd->isoFormat('D MMM YYYY') . ')'
                    . $label;
                $items->first()->update([
                    'unit_price'  => $pkgPrice,
                    'total_price' => $pkgPrice,
                    'description' => $pkgDesc,
                ]);
                foreach ($addonItems as $i => $ai) {
                    $ai->update(['unit_price' => $addonPrices[$i], 'total_price' => $addonPrices[$i]]);
                }
            }

            $update += [
                'period_start'    => $periodStart->toDateString(),
                'period_end'      => $periodEnd->toDateString(),
                'subtotal'        => $subtotal,
                'tax_amount'      => $taxAmount,
                'discount_amount' => $discount,
                'admin_fee'       => $adminFee,
                'total_amount'    => $total,
            ];

            // Status mengikuti pembayaran vs total baru (tidak menghapus pembayaran).
            $paid = (float) $invoice->paid_amount;
            if ($total <= 0 || $paid >= $total) {
                $update['status']  = 'paid';
                $update['paid_at'] = $invoice->paid_at ?? now();
            } elseif ($paid > 0) {
                $update['status'] = 'partial';
            } else {
                $update['status'] = 'unpaid';
            }
        } elseif (!empty($data['billing_month'])) {
            // Invoice manual dgn "Bulan Tagihan" → periode 1 bulan PENUH (tgl 1 s/d
            // akhir bulan). startOfMonth() dulu → bebas month-overflow Carbon.
            $start = \Carbon\Carbon::createFromFormat('Y-m', $data['billing_month'])->startOfMonth();
            $end   = $start->copy()->endOfMonth();
            $update['period_start'] = $start->toDateString();
            $update['period_end']   = $end->toDateString();

            // Selaraskan label item berpola trailing "- <Bulan> <Tahun>" ke bulan baru.
            $newLabel = $start->locale('id')->isoFormat('MMMM YYYY');
            $bulan = 'Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember';
            foreach ($invoice->items as $item) {
                $newDesc = preg_replace(
                    '/\s*-\s*(?:' . $bulan . ')\s+\d{4}\s*$/u',
                    ' - ' . $newLabel,
                    $item->description
                );
                if ($newDesc !== null && $newDesc !== $item->description) {
                    $item->update(['description' => $newDesc]);
                }
            }
        } else {
            // Tanpa paket (manual) → hanya tanggal
            $update['period_start'] = $data['period_start'] ?: null;
            $update['period_end']   = $data['period_end'] ?: null;
        }

        $wasProrated = $package && !$invoice->is_manual;
        $invoice->update($update);

        $moved = $this->applyNewInstallFlag($request, $invoice);

        return back()->with('success', 'Tanggal invoice berhasil diperbarui'
            . ($wasProrated ? ' beserta penyesuaian prorate.' : '.')
            . ($moved ? ' Ditandai sebagai Invoice Pemasangan Baru & dipindah ke Invoice Manual.' : ''));
    }

    public function destroy(Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return back()->with('error', 'Invoice lunas tidak bisa dihapus.');
        }
        // Persetujuan Berjenjang (mati = tanpa efek).
        if (\App\Support\Features\Approval\ActionRegistry::needs('invoice_delete')) {
            return \App\Support\Features\Approval\ActionRegistry::hold('invoice_delete', $invoice, 'Hapus invoice ' . $invoice->invoice_number,
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload(request(), self::class, 'destroy',
                    [\App\Support\Features\Approval\Handlers\BaseHandler::modelArg($invoice)]),
                 'details' => ['Invoice' => $invoice->invoice_number, 'Pelanggan' => $invoice->customer?->name, 'Status' => $invoice->status,
                     'Total' => \App\Support\Features\Approval\ActionRegistry::rp((float) $invoice->total_amount)]],
                (float) $invoice->total_amount);
        }
        $invoice->delete();
        return redirect()->route('invoices.index')->with('success', 'Invoice berhasil dihapus.');
    }

    public function print(Invoice $invoice)
    {
        $invoice->load(['customer', 'package', 'items', 'payments']);
        $themeColor = setting('invoice_theme_color', '#1e40af');
        $showLogo   = setting('invoice_show_logo', '1') === '1';
        $logoPath   = setting('invoice_logo') ?: ($showLogo ? setting('company_logo') : null);
        $sigPath    = setting('invoice_show_signature', '1') === '1' ? setting('invoice_signature') : null;
        $stempelPath      = setting('invoice_show_stempel', '1') === '1' ? setting('invoice_stempel') : null;
        $stempelLunasPath = $invoice->status === 'paid' ? setting('invoice_stempel_lunas') : null;
        $sigName    = setting('invoice_signature_name', '');
        $headerText = setting('invoice_header_text', '');
        $footerText = setting('invoice_footer_text', '');

        // Konversi gambar ke base64 agar langsung tampil saat print tanpa tunggu load HTTP
        $toBase64 = function(?string $path): ?string {
            if (!$path) return null;
            $file = \Storage::disk('public')->path($path);
            if (!file_exists($file)) return null;
            $mime = mime_content_type($file) ?: 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file));
        };
        $logoSrc         = $toBase64($logoPath);
        $sigSrc          = $toBase64($sigPath);
        $stempelSrc      = $toBase64($stempelPath);
        $stempelLunasSrc = $toBase64($stempelLunasPath);

        return view('invoices.print', compact(
            'invoice', 'themeColor', 'logoPath', 'sigPath',
            'stempelPath', 'stempelLunasPath', 'sigName', 'headerText', 'footerText',
            'logoSrc', 'sigSrc', 'stempelSrc', 'stempelLunasSrc'
        ));
    }

    public function pdf(Invoice $invoice)
    {
        $invoice->load(['customer', 'package', 'items', 'payments']);
        $docTitle = $invoice->status === 'paid' ? 'Kwitansi' : 'Invoice';

        try {
            $qrCode = (new QRCode(new QROptions([
                'outputType'   => \chillerlan\QRCode\Output\QRGdImagePNG::class,
                'outputBase64' => true,
                'scale'        => 4,
                'quietzoneSize'=> 2,
            ])))->render($invoice->publicUrl());
        } catch (\Throwable $e) {
            $qrCode = null;
        }

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice', 'qrCode'))->setPaper('a4', 'portrait');
        return $pdf->download("{$docTitle}-{$invoice->invoice_number}.pdf");
    }

    public function pay(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'amount'           => 'required|numeric|min:1',
            'method'           => 'required|in:cash,transfer,midtrans,xendit,doku',
            'notes'            => 'nullable|string',
            'bank_account_info'=> 'nullable|string|max:255',
            'paid_at'          => 'nullable|date',
            'is_titip'         => 'nullable|boolean',
            'titip_by'         => 'nullable|string|max:150|required_if:is_titip,1',
        ], [
            'titip_by.required_if' => 'Nama yang menitipkan wajib diisi untuk titip bayar.',
        ]);

        // Cegah pembayaran GANDA (klik/submit ganda, retry jaringan) yang bikin
        // "tiba-tiba pay lebih dari 1". Serialkan per-invoice dengan lock singkat.
        $lock = \Illuminate\Support\Facades\Cache::lock('invoice-pay:' . $invoice->id, 10);
        if (!$lock->get()) {
            return back()->with('error', 'Pembayaran sedang diproses. Tunggu sebentar lalu periksa riwayat pembayaran.');
        }

        try {
            $invoice->refresh();

            // Sudah lunas / dibatalkan → jangan tambah pembayaran lagi.
            if (in_array($invoice->status, ['paid', 'cancelled'], true)) {
                return back()->with('error', 'Invoice ini sudah ' . ($invoice->status === 'paid' ? 'lunas' : 'dibatalkan') . ' — pembayaran tidak ditambahkan.');
            }

            // Dedup submit ganda: pembayaran dengan jumlah sama < 15 detik terakhir.
            $recentDup = $invoice->payments()
                ->where('amount', $data['amount'])
                ->where('created_at', '>=', now()->subSeconds(15))
                ->exists();
            if ($recentDup) {
                return back()->with('success', 'Pembayaran sudah tercatat (permintaan ganda diabaikan).');
            }

            // Biaya admin dibebaskan jika checkbox tidak dicentang
            if (!$request->boolean('apply_admin_fee') && $invoice->admin_fee > 0) {
                $invoice->update([
                    'total_amount' => $invoice->total_amount - $invoice->admin_fee,
                    'admin_fee'    => 0,
                ]);
                $invoice->refresh();
            }

            // Gabungkan info rekening ke notes jika transfer bank
            $notes = $data['notes'] ?? '';
            if ($data['method'] === 'transfer' && !empty($data['bank_account_info'])) {
                $notes = trim('Transfer ' . $data['bank_account_info'] . ($notes ? ' — ' . $notes : ''));
            }

            // Tanggal bayar — kalau admin tidak set, default = sekarang (waktu klik bayar)
            $paidAt = !empty($data['paid_at']) ? \Carbon\Carbon::parse($data['paid_at']) : null;

            $isTitip = $request->boolean('is_titip');
            $titipBy = $isTitip ? ($data['titip_by'] ?? null) : null;

            $this->invoiceService->pay($invoice, $data['amount'], $data['method'], $notes, '', '', '', null, $paidAt, $isTitip, $titipBy);
            return back()->with('success', $isTitip ? 'Pembayaran (titip bayar) berhasil dicatat.' : 'Pembayaran berhasil dicatat.');
        } finally {
            $lock->release();
        }
    }

    /**
     * Batalkan pembayaran invoice (ISP bulanan/manual maupun reseller): hapus semua pembayaran,
     * kembalikan poin loyalti, reset status invoice, dan isolir ulang bila menunggak.
     * Aksi ADMIN-ONLY (tombol hanya ada di halaman detail invoice admin). Untuk invoice reseller,
     * saldo/komisi reseller otomatis ikut berkurang karena dihitung dari invoice berstatus paid.
     */
    public function cancelPayment(Request $request, Invoice $invoice)
    {
        $customer = $invoice->customer;

        if (!$customer) {
            return back()->with('error', 'Data pelanggan invoice tidak ditemukan.');
        }
        if (!$invoice->payments()->exists()) {
            return back()->with('error', 'Invoice ini belum memiliki pembayaran yang bisa dibatalkan.');
        }

        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        // Persetujuan Berjenjang (mati = tanpa efek): nilai ambang = total yang sudah dibayar.
        $gPaid = (float) $invoice->paid_amount;
        if (\App\Support\Features\Approval\ActionRegistry::needs('payment_cancel', $gPaid)) {
            return \App\Support\Features\Approval\ActionRegistry::hold('payment_cancel', $invoice,
                'Batalkan pembayaran ' . \App\Support\Features\Approval\ActionRegistry::rp($gPaid) . ' invoice ' . $invoice->invoice_number,
                ['replay' => \App\Support\Features\Approval\Handlers\BaseHandler::replayPayload($request, self::class, 'cancelPayment',
                    ['request', \App\Support\Features\Approval\Handlers\BaseHandler::modelArg($invoice)]),
                 'details' => ['Invoice' => $invoice->invoice_number, 'Pelanggan' => $customer->name, 'Status' => $invoice->status,
                     'Total dibayar' => \App\Support\Features\Approval\ActionRegistry::rp($gPaid), 'Alasan' => $data['reason'] ?? null]],
                $gPaid, $data['reason'] ?? null);
        }

        $result = $this->invoiceService->cancelPayment($invoice, trim((string) ($data['reason'] ?? '')));

        $msg = "Pembayaran invoice {$invoice->invoice_number} berhasil dibatalkan.";
        if (($result['points_reversed'] ?? 0) > 0) {
            $msg .= " {$result['points_reversed']} poin loyalti dikembalikan.";
        }
        if (!empty($result['reisolir'])) {
            $msg .= " Pelanggan diisolir kembali karena masih ada tunggakan.";
        }

        return back()->with('success', $msg);
    }

    public function payWithDoku(Invoice $invoice)
    {
        if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
            return back()->with('error', 'Invoice ini sudah lunas atau dibatalkan.');
        }

        $doku = app(DokuService::class);

        if (!$doku->isEnabled()) {
            return back()->with('error', 'DOKU payment gateway belum dikonfigurasi.');
        }

        // SELALU regenerate link saat tombol diklik — tidak redirect ke DOKU,
        // hanya buat/perbarui link supaya admin bisa salin & bagikan ke pelanggan.
        try {
            $invoice->load('customer');
            $response = $doku->createPayment($invoice);

            $paymentUrl = $response['response']['payment']['url'] ?? null;
            $tokenId    = $response['response']['payment']['token_id'] ?? null;
            $sessionId  = $response['response']['order']['session_id'] ?? null;

            if (!$paymentUrl) {
                throw new \RuntimeException('URL pembayaran tidak ditemukan dalam respons DOKU.');
            }

            $updates = [
                'payment_method'         => 'doku',
                'payment_gateway'        => 'doku',
                'gateway_payment_url'    => $paymentUrl,
                'gateway_transaction_id' => $tokenId ?? $sessionId,
            ];
            // Reuse → pertahankan expiry asli supaya WA link bisa redirect langsung tanpa
            // panggil DOKU API lagi. Link baru → set expiry baru.
            if (empty($response['_reused'])) {
                $updates['gateway_expires_at'] = now()->addMinutes($doku->expiryMinutes());
            }
            $invoice->update($updates);

            return back()->with('success', 'Link pembayaran DOKU berhasil dibuat. Salin & bagikan ke pelanggan.');

        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat pembayaran DOKU: ' . $e->getMessage());
        }
    }

    public function dokuCallback(Invoice $invoice)
    {
        return $this->processDokuCallback($invoice, route('invoices.show', $invoice));
    }

    private function processDokuCallback(Invoice $invoice, string $redirectUrl): \Illuminate\Http\RedirectResponse
    {
        if ($invoice->status === 'paid') {
            return redirect($redirectUrl)->with('success', 'Invoice sudah lunas.');
        }

        $doku = app(DokuService::class);
        try {
            $result = $doku->checkStatus($invoice);
            $status = $result['transaction']['status'] ?? $result['response']['transaction']['status'] ?? null;

            if ($status === 'SUCCESS') {
                $extracted     = $doku->extractTransactionData($result);
                $amount        = $extracted['amount'] ?: (float) $invoice->total_amount;
                $transactionId = $extracted['txn_id'] ?? '';
                $acquirer      = $extracted['acquirer'] ?? '';

                if ($transactionId && !$invoice->payments()->where('gateway_transaction_id', $transactionId)->exists()) {
                    $notes    = $doku->formatPaymentNotes($extracted, '(callback)');
                    $payerRef = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));
                    app(\App\Services\InvoiceService::class)->pay($invoice, $amount, 'doku', $notes, $acquirer, $transactionId, $payerRef, $result);
                }
                $invoice->update(['gateway_transaction_id' => $transactionId]);

                return redirect($redirectUrl)->with('success', 'Pembayaran berhasil! Invoice telah lunas.');
            }

            return redirect($redirectUrl)->with('info', 'Pembayaran sedang diproses. Silakan tunggu konfirmasi.');

        } catch (\Throwable $e) {
            return redirect($redirectUrl)->with('error', 'Tidak dapat memverifikasi status pembayaran: ' . $e->getMessage());
        }
    }

    public function bulkGenerate(Request $request)
    {
        $data  = $request->validate([
            'month'       => 'required|date_format:Y-m',
            'send_wa'     => 'nullable|boolean',
            'area_scope'  => 'nullable|in:all,zone,regional',
            'zone_ids'    => 'nullable|array',
            'zone_ids.*'  => 'integer|exists:zones,id',
            'regional_id' => 'nullable|integer|exists:regionals,id',
        ]);
        $sendWa  = (bool) ($data['send_wa'] ?? true);

        // Filter wilayah: hanya zona tertentu, atau per regional, atau semua.
        $scope      = $data['area_scope'] ?? 'all';
        $zoneIds    = $scope === 'zone'     ? array_values(array_filter($data['zone_ids'] ?? [])) : null;
        $regionalId = $scope === 'regional' ? ($data['regional_id'] ?? null) : null;
        if ($scope === 'zone' && empty($zoneIds)) {
            return back()->with('error', 'Pilih minimal satu zona, atau pilih "Semua Zona".');
        }
        if ($scope === 'regional' && empty($regionalId)) {
            return back()->with('error', 'Pilih regional terlebih dahulu, atau pilih "Semua Zona".');
        }

        $service = app(\App\Services\InvoiceService::class);
        $count   = $service->bulkGenerate($data['month'], null, null, true, $sendWa, $zoneIds, $regionalId);
        $waInfo  = $sendWa ? ' Notifikasi WA dikirim di latar belakang.' : ' (tanpa kirim WA)';
        $skipInfo = $service->skippedOverdueCount > 0
            ? " {$service->skippedOverdueCount} pelanggan dilewati karena masih ada tagihan jatuh tempo (belum lunas)."
            : '';
        return back()->with('success', "Generate invoice untuk {$data['month']} selesai: {$count} invoice berhasil dibuat.{$skipInfo}{$waInfo}");
    }

    public function sendWhatsapp(Invoice $invoice)
    {
        try {
            $service = app(WhatsappService::class);

            if (in_array($invoice->status, ['paid', 'verified'])) {
                $service->sendPaymentConfirmation($invoice);
            } else {
                $service->sendInvoiceNotification($invoice, $invoice->customer?->reseller ?? null);
            }

            $invoice->update(['wa_notified_at' => now()]);
            return back()->with('success', 'Notifikasi WhatsApp berhasil dikirim.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal kirim WA: ' . $e->getMessage());
        }
    }

    public function waProgress()
    {
        $data = \Illuminate\Support\Facades\Cache::get('wa_bulk_progress', [
            'status' => 'idle', 'total' => 0, 'sent' => 0, 'failed' => 0, 'no_phone' => 0,
        ]);
        // jobs table di-pin ke koneksi mysql (lihat config/queue.php) supaya queue
        // dispatch lintas DB tetap masuk satu antrian. Hindari pakai default
        // connection di sini — admin B (default=mysql_b) bakal lihat empty.
        $data['pending_jobs'] = \DB::connection(\App\Services\CompanyContext::CONNECTION_A)
            ->table('jobs')
            ->where('payload', 'like', '%SendWaInvoiceNotificationsJob%')
            ->count();
        return response()->json($data);
    }

    public function waClearProgress()
    {
        \Illuminate\Support\Facades\Cache::forget('wa_bulk_progress');
        return response()->json(['status' => 'idle']);
    }

    public function resendWaBulk(Request $request)
    {
        $data = $request->validate([
            'month'       => 'required|date_format:Y-m',
            'scope'       => 'nullable|in:isp,reseller,all',
            'reseller_id' => 'nullable|integer|exists:resellers,id',
            'zone_ids'    => 'nullable|array',
            'zone_ids.*'  => 'integer|exists:zones,id',
        ]);
        $periodStart = $data['month'] . '-01';
        // Default scope: 'all' (semua pelanggan ISP + reseller). Form bisa kirim 'isp' atau 'reseller' kalau perlu spesifik.
        $scope       = $data['scope'] ?? 'all';
        $resellerId  = $data['reseller_id'] ?? null;
        // Filter zona tertentu (opsional) — kirim WA hanya ke pelanggan pada zona terpilih.
        $zoneIds     = array_values(array_filter(array_map('intval', (array) ($data['zone_ids'] ?? []))));

        if (!setting('whatsapp_enabled') || !setting('whatsapp_send_invoice')) {
            return back()->with('error', 'WhatsApp tidak aktif atau pengiriman invoice dinonaktifkan di pengaturan.');
        }

        $query = \App\Models\Invoice::where('period_start', $periodStart)
            ->whereNull('wa_notified_at')
            ->whereNotIn('status', ['paid', 'verified']);

        // Filter scope + reseller_id
        if ($resellerId) {
            // Reseller spesifik dipilih → otomatis scope reseller, filter ke reseller itu
            $query->whereHas('customer', fn($q) => $q->where('reseller_id', $resellerId));
        } elseif ($scope === 'isp') {
            $query->whereHas('customer', fn($q) => $q->whereNull('reseller_id'));
        } elseif ($scope === 'reseller') {
            $query->whereHas('customer', fn($q) => $q->whereNotNull('reseller_id'));
        }
        // 'all' tanpa reseller_id → tidak filter, kirim semua pelanggan

        // Filter zona (opsional) — hanya pelanggan di zona terpilih.
        if ($zoneIds) {
            $query->whereHas('customer', fn($q) => $q->whereIn('zone_id', $zoneIds));
        }

        $ids = $query->pluck('id')->all();

        if (empty($ids)) {
            return back()->with('success', 'Semua notifikasi WA untuk periode ini sudah terkirim.');
        }

        // Label untuk pesan sukses
        $label = '';
        if ($resellerId) {
            $reseller = \App\Models\Reseller::find($resellerId);
            $label    = $reseller ? " (reseller: {$reseller->name})" : '';
        }
        if ($zoneIds) {
            $zoneNames = \App\Models\Zone::whereIn('id', $zoneIds)->pluck('name')->all();
            $label    .= ' (zona: ' . implode(', ', $zoneNames) . ')';
        }

        // Pass connection saat ini ke job — multi-company aware (Perusahaan A: mysql, B: mysql_b)
        \App\Jobs\SendWaInvoiceNotificationsJob::dispatch($ids, \DB::getDefaultConnection());

        return back()->with('success', count($ids) . " notifikasi WA dijadwalkan dan sedang dikirim di latar belakang{$label}.");
    }

    public function setPendingDue(Request $request, Invoice $invoice)
    {
        $request->validate([
            'pending_due_date' => 'required|date|after:today',
        ]);

        $update = ['pending_due_date' => $request->pending_due_date];

        // Khusus invoice ber-countdown 24 jam (due_at, mis. pemasangan baru): saat diundur
        // ke tanggal tertentu, hilangkan jam → jatuh tempo jadi TANGGAL itu (tanpa countdown).
        if ($invoice->due_at) {
            $update['due_date'] = $request->pending_due_date;
            $update['due_at']   = null;
        }

        // Jika sebelumnya overdue, kembalikan ke unpaid karena jatuh tempo sudah diundur
        if ($invoice->status === 'overdue') {
            $update['status'] = 'unpaid';
        }

        $invoice->update($update);

        return back()->with('success', "Jatuh tempo invoice {$invoice->invoice_number} dipending hingga " . \Carbon\Carbon::parse($request->pending_due_date)->format('d M Y') . '.');
    }

    public function setTemporarilyOff(Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return back()->with('error', 'Invoice yang sudah lunas tidak bisa diubah.');
        }

        $invoice->update(['status' => 'temporarily_off']);
        return back()->with('success', "Invoice {$invoice->invoice_number} ditandai Temporarily Off.");
    }

    public function unsetTemporarilyOff(Invoice $invoice)
    {
        if ($invoice->status !== 'temporarily_off') {
            return back()->with('error', 'Invoice ini tidak berstatus Temporarily Off.');
        }

        $invoice->update(['status' => 'unpaid']);
        return back()->with('success', "Invoice {$invoice->invoice_number} diaktifkan kembali.");
    }
}

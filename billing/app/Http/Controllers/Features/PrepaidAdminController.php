<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PrepaidPeriod;
use App\Models\PrepaidProduct;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Prepaid\Prepaid;
use App\Support\Features\Prepaid\PrepaidException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Paket Prabayar — produk masa aktif, daftar pelanggan prabayar + masa berlaku, tambah masa aktif
 * manual (tercatat), ubah tipe tagihan pelanggan, pengaturan.
 * Permission: prepaid.index (lihat); aksi tulis wajib prepaid.index.edit (menu.access + dicek ulang di sini).
 */
class PrepaidAdminController extends Controller
{
    private const EXPORT_MAX = 50000;

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'prepaid.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Paket Prabayar.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Paket Prabayar belum ada. Jalankan php artisan migrate.');
    }

    public function index(Request $request)
    {
        if (!Prepaid::ready()) return $this->notReady();

        $products = PrepaidProduct::with('package:id,name,speed_download,speed_upload,speed_limit')
            ->withCount(['periods as sold_count' => fn ($q) => $q->where('source', '!=', 'admin')])
            ->orderBy('sort')->orderBy('days')->orderBy('id')->get();

        $filter = (string) $request->input('filter', 'all');
        $q = $this->customersQuery($request);
        $customers = $q->orderByRaw('pp.expires_at IS NULL')->orderBy('pp.expires_at')->paginate(25)->withQueryString();

        $log = PrepaidPeriod::with(['customer:id,name,customer_id', 'creator:id,name'])->latest('id')->limit(20)->get();

        $monthStart = now()->startOfMonth();
        $summary = [
            'prepaid'       => Customer::where('billing_type', 'prepaid')->count(),
            'active'        => PrepaidPeriod::where('status', 'active')->where('expires_at', '>', now())->distinct()->count('customer_id'),
            'sold_month'    => PrepaidPeriod::where('source', '!=', 'admin')->where('created_at', '>=', $monthStart)->count(),
            'revenue_month' => (float) PrepaidPeriod::where('source', '!=', 'admin')->where('created_at', '>=', $monthStart)->sum('price'),
        ];
        $settings = [
            'prepaid_enabled'   => Prepaid::enabled(),
            'prepaid_notify_wa' => (string) setting('prepaid_notify_wa', '1') === '1',
        ];
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'speed_download', 'speed_upload', 'speed_limit']);
        $canManage = $this->canManage();

        return view('features.prepaid.admin.index', compact('products', 'customers', 'log', 'summary', 'settings', 'packages', 'canManage', 'filter'));
    }

    /** Pelanggan prabayar + masa berlaku terakhir sesuai filter halaman (search, filter) — dipakai index & ekspor. */
    private function customersQuery(Request $request)
    {
        // Masa berlaku terakhir per pelanggan prabayar (subquery max expires_at periode aktif).
        $expiry = PrepaidPeriod::query()->select('customer_id', DB::raw('MAX(expires_at) as expires_at'))
            ->where('status', 'active')->groupBy('customer_id');
        $q = Customer::query()
            ->leftJoinSub($expiry, 'pp', 'pp.customer_id', '=', 'customers.id')
            ->where('customers.billing_type', 'prepaid')
            ->select('customers.id', 'customers.customer_id', 'customers.name', 'customers.whatsapp', 'customers.status',
                'customers.service_status', 'customers.package_id', 'pp.expires_at as prepaid_expires_at')
            ->with('package:id,name,speed_download,speed_upload,speed_limit');
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('customers.name', 'like', "%{$s}%")
                ->orWhere('customers.customer_id', 'like', "%{$s}%")->orWhere('customers.whatsapp', 'like', "%{$s}%"));
        }
        $filter = (string) $request->input('filter', 'all');
        if ($filter === 'active')  $q->where('pp.expires_at', '>', now());
        if ($filter === 'expired') $q->where(fn ($w) => $w->whereNull('pp.expires_at')->orWhere('pp.expires_at', '<=', now()));
        if ($filter === 'soon')    $q->whereBetween('pp.expires_at', [now(), now()->addDays(3)]);
        return $q;
    }

    /** Ekspor Excel pelanggan prabayar + masa aktif (filter sama dengan halaman). */
    public function export(Request $request)
    {
        if (!Prepaid::ready()) return $this->notReady();
        @set_time_limit(300);

        $rows = $this->customersQuery($request)->orderByRaw('pp.expires_at IS NULL')->orderBy('pp.expires_at')
            ->limit(self::EXPORT_MAX)->get()
            ->map(function (Customer $c) {
                $exp = $c->prepaid_expires_at ? \Carbon\Carbon::parse($c->prepaid_expires_at) : null;
                $live = $exp && $exp->isFuture();
                return [
                    $c->customer_id, $c->name, $c->whatsapp, $c->package?->name, $c->status,
                    $c->service_status === 'isolir' ? 'Isolir' : 'Aktif',
                    $exp, $live ? Prepaid::daysLeft($exp) : 0,
                    $exp ? ($live ? 'Masih aktif' : 'Sudah habis') : 'Belum ada masa aktif',
                ];
            })->all();
        $headings = ['ID Pelanggan', 'Nama', 'WhatsApp', 'Paket', 'Status Pelanggan', 'Layanan', 'Aktif Sampai', 'Sisa Hari', 'Status Masa Aktif'];

        return Excel::download(new RowsExport('Pelanggan Prabayar', $headings, $rows), 'pelanggan-prabayar-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Ekspor Excel riwayat pembelian / pemberian masa aktif (rentang tanggal dibuat, opsional sumber). */
    public function exportHistory(Request $request)
    {
        if (!Prepaid::ready()) return $this->notReady();
        @set_time_limit(300);

        try {
            $from = $request->filled('from') ? \Carbon\Carbon::parse((string) $request->input('from'))->startOfDay() : now()->startOfMonth();
            $to = $request->filled('to') ? \Carbon\Carbon::parse((string) $request->input('to'))->endOfDay() : now()->endOfDay();
        } catch (\Throwable) {
            [$from, $to] = [now()->startOfMonth(), now()->endOfDay()];
        }
        if ($from->gt($to)) [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];

        $q = PrepaidPeriod::with(['customer:id,name,customer_id', 'creator:id,name'])->whereBetween('created_at', [$from, $to]);
        $source = (string) $request->input('source', '');
        if (array_key_exists($source, PrepaidPeriod::SOURCES)) $q->where('source', $source);

        $rows = $q->orderBy('created_at')->orderBy('id')->limit(self::EXPORT_MAX)->get()
            ->map(fn (PrepaidPeriod $p) => [
                $p->created_at, $p->customer?->customer_id, $p->customer?->name ?? ('#' . $p->customer_id), $p->product_name, $p->days,
                $p->started_at, $p->expires_at, (float) $p->price, $p->sourceLabel(), $p->creator?->name, $p->statusLabel(), $p->note,
            ])->all();
        $headings = ['Waktu', 'ID Pelanggan', 'Pelanggan', 'Produk', 'Hari', 'Mulai', 'Berakhir', 'Harga', 'Sumber', 'Oleh', 'Status', 'Catatan'];

        return Excel::download(new RowsExport('Riwayat Prabayar', $headings, $rows),
            'riwayat-prabayar-' . $from->format('Ymd') . '-' . $to->format('Ymd') . '-' . now()->format('His') . '.xlsx');
    }

    /** Cari pelanggan (AJAX) untuk form tipe tagihan / tambah masa aktif. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2 || !Prepaid::ready()) return response()->json([]);
        $rows = Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")
                ->orWhere('whatsapp', 'like', "%{$s}%"))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'customer_id', 'status', 'service_status', 'billing_type']);
        return response()->json($rows->map(fn ($c) => [
            'id'      => $c->id,
            'prepaid' => $c->billing_type === 'prepaid',
            'label'   => "{$c->name} ({$c->customer_id})" . ($c->billing_type === 'prepaid' ? ' — PRABAYAR' : '')
                . ($c->service_status === 'isolir' ? ' — ISOLIR' : ''),
        ]));
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        Setting::set('prepaid_enabled', $request->boolean('prepaid_enabled') ? '1' : '0', 'Paket Prabayar aktif', 'boolean', 'prepaid');
        Setting::set('prepaid_notify_wa', $request->boolean('prepaid_notify_wa') ? '1' : '0', 'Notifikasi WA Paket Prabayar', 'boolean', 'prepaid');
        return back()->with('success', 'Pengaturan Paket Prabayar disimpan.');
    }

    /** Ubah tipe tagihan pelanggan (prabayar ↔ pascabayar), opsional langsung beri masa aktif awal. */
    public function billingType(Request $request)
    {
        $this->authorizeManage();
        if (!Prepaid::ready()) return $this->notReady();
        $data = $request->validate([
            'customer_id'  => 'required|integer',
            'billing_type' => 'required|in:prepaid,postpaid',
            'initial_days' => 'nullable|integer|min:1|max:3660',
        ]);
        $c = Customer::find($data['customer_id']);
        if (!$c) return back()->with('error', 'Pelanggan tidak ditemukan.');

        Prepaid::setBillingType($c, $data['billing_type']);
        Log::info('[Prepaid] user=' . auth()->id() . " ubah billing_type cust={$c->id} → {$data['billing_type']}");
        $msg = "{$c->name} kini pelanggan " . ($data['billing_type'] === 'prepaid' ? 'PRABAYAR' : 'PASCABAYAR') . '.';

        if ($data['billing_type'] === 'postpaid') {
            // Masa aktif yang tersisa ditutup (tidak lagi dipakai untuk penagihan bulanan).
            PrepaidPeriod::where('customer_id', $c->id)->where('status', 'active')->update(['status' => 'cancelled']);
            $msg .= ' Pastikan tagihan bulanan pelanggan sudah sesuai.';
        } else {
            if (!empty($data['initial_days'])) {
                try {
                    $p = Prepaid::grant($c, (int) $data['initial_days'], auth()->id(), 'Masa aktif awal (ubah ke prabayar)');
                    $msg .= ' Masa aktif sampai ' . $p->expires_at?->format('d/m/Y H:i') . '.';
                } catch (PrepaidException $e) {
                    $msg .= ' Masa aktif awal gagal: ' . $e->getMessage();
                }
            }
            $out = Prepaid::outstandingInvoices($c);
            if ($out['count'] > 0) {
                $msg .= " Catatan: masih ada {$out['count']} invoice pascabayar belum lunas (" . Prepaid::rp($out['amount'])
                    . '). Selama masa aktif berjalan pelanggan tidak diisolir karena invoice itu; tagih atau batalkan invoice tersebut dari menu Invoice.';
            }
        }
        return back()->with('success', $msg);
    }

    /** Tambah masa aktif manual oleh admin (gratis, tercatat sumber=admin + nama admin + catatan). */
    public function grant(Request $request)
    {
        $this->authorizeManage();
        if (!Prepaid::ready()) return $this->notReady();
        $data = $request->validate([
            'customer_id' => 'required|integer',
            'days'        => 'required|integer|min:1|max:3660',
            'note'        => 'required|string|max:200',
        ], ['note.required' => 'Isi alasan penambahan masa aktif (tercatat di riwayat).']);
        $c = Customer::find($data['customer_id']);
        if (!$c) return back()->with('error', 'Pelanggan tidak ditemukan.');

        try {
            $p = Prepaid::grant($c, (int) $data['days'], auth()->id(), trim($data['note']));
        } catch (PrepaidException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return back()->with('success', "Masa aktif {$c->name} ditambah {$data['days']} hari — sampai " . $p->expires_at?->format('d/m/Y H:i') . '.');
    }

    // ── Produk ───────────────────────────────────────────────────────────────

    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!Prepaid::ready()) return $this->notReady();
        PrepaidProduct::create($this->validated($request));
        return redirect()->route('prepaid.index')->with('success', 'Produk Paket Prabayar dibuat.');
    }

    public function edit(int $product)
    {
        $this->authorizeManage();
        if (!Prepaid::ready()) return $this->notReady();
        $product = PrepaidProduct::findOrFail($product);
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'speed_download', 'speed_upload', 'speed_limit']);
        return view('features.prepaid.admin.product-form', compact('product', 'packages'));
    }

    public function update(Request $request, int $product)
    {
        $this->authorizeManage();
        if (!Prepaid::ready()) return $this->notReady();
        PrepaidProduct::findOrFail($product)->update($this->validated($request));
        return redirect()->route('prepaid.index')->with('success', 'Produk Paket Prabayar diperbarui.');
    }

    public function destroy(int $product)
    {
        $this->authorizeManage();
        if (!Prepaid::ready()) return $this->notReady();
        $p = PrepaidProduct::findOrFail($product);
        if ($p->periods()->exists()) {
            $p->update(['is_active' => false]);
            return back()->with('success', "Produk {$p->name} sudah pernah dibeli — dinonaktifkan (riwayat tetap tersimpan).");
        }
        $p->delete();
        return back()->with('success', 'Produk Paket Prabayar dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'        => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'package_id'  => 'nullable|integer|exists:packages,id',
            'days'        => 'required|integer|min:1|max:3660',
            'price'       => 'required|numeric|min:0|max:100000000',
            'sort'        => 'nullable|integer|min:0|max:9999',
        ]);
        return [
            'name'        => trim($data['name']),
            'description' => $data['description'] ?? null,
            'package_id'  => !empty($data['package_id']) ? (int) $data['package_id'] : null,
            'days'        => (int) $data['days'],
            'price'       => round((float) $data['price'], 2),
            'is_active'   => $request->boolean('is_active'),
            'sort'        => (int) ($data['sort'] ?? 0),
        ];
    }
}

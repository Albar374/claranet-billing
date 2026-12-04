<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Setting;
use App\Services\CompanyContext;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\CustomerGroups;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: AKUN INDUK (corporate / multi-lokasi). Permission customer-groups.index (lihat, via menu.access);
 * semua aksi tulis wajib customer-groups.index.edit (dicek di sini). Konteks perusahaan = koneksi default.
 */
class CustomerGroupController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'customer-groups.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda hanya memiliki akses lihat pada Akun Induk.');
    }

    private function guardReady()
    {
        if (!CustomerGroups::ready()) {
            return redirect()->route('dashboard')->with('error', 'Tabel Akun Induk belum ada. Jalankan php artisan migrate.');
        }
        return null;
    }

    private function rules(): array
    {
        return [
            'name'           => 'required|string|max:150',
            'pic_name'       => 'nullable|string|max:150',
            'pic_phone'      => 'nullable|string|max:30',
            'pic_email'      => 'nullable|email|max:150',
            'address'        => 'nullable|string|max:1000',
            'npwp'           => 'nullable|string|max:30',
            'billing_mode'   => 'required|in:consolidated,separate',
            'notes'          => 'nullable|string|max:1000',
        ];
    }

    public function index(Request $request)
    {
        if ($r = $this->guardReady()) return $r;
        $q = trim((string) $request->query('q', ''));
        $groups = CustomerGroup::query()
            ->withCount('members')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")
                ->orWhere('pic_name', 'like', "%{$q}%")->orWhere('pic_phone', 'like', "%{$q}%")))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('features.customer-groups.index', [
            'groups'    => $groups,
            'q'         => $q,
            'enabled'   => CustomerGroups::enabled(),
            'canManage' => $this->canManage(),
        ]);
    }

    /** Ekspor Excel daftar akun induk + anggotanya (filter pencarian sama dengan halaman). Maks. 50.000 baris. */
    public function export(Request $request)
    {
        if ($r = $this->guardReady()) return $r;
        @set_time_limit(300);
        $q = trim((string) $request->query('q', ''));
        $statusLabels = ['active' => 'Aktif', 'inactive' => 'Nonaktif', 'suspended' => 'Ditangguhkan',
                         'disconnected' => 'Putus', 'pending' => 'Pending', 'isolir' => 'Isolir'];
        $rows = [];
        $max = 50000;
        CustomerGroup::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")
                ->orWhere('pic_name', 'like', "%{$q}%")->orWhere('pic_phone', 'like', "%{$q}%")))
            ->with(['members' => fn ($m) => $m->orderBy('customers.name'), 'members.package:id,name'])
            ->orderBy('name')->orderBy('id')
            ->chunk(100, function ($groups) use (&$rows, $max, $statusLabels) {
                foreach ($groups as $g) {
                    $members = $g->members->isEmpty() ? [null] : $g->members->all();
                    foreach ($members as $m) {
                        $rows[] = [
                            $g->name, $g->modeLabel(), (bool) $g->notify_members, $g->pic_name, $g->pic_phone, $g->pic_email,
                            $g->npwp, $g->members->count(),
                            $m?->customer_id, $m?->name, $m?->address, $m?->package?->name,
                            $m ? ($statusLabels[$m->status] ?? $m->status) : null,
                            $m?->pivot?->created_at,
                        ];
                        if (count($rows) >= $max) return false;
                    }
                }
            });

        $headings = ['Akun Induk', 'Mode Tagihan', 'Kirim WA ke Anggota', 'Nama PIC', 'Telepon PIC', 'Email PIC', 'NPWP',
                     'Jumlah Anggota', 'ID Pelanggan', 'Nama Pelanggan', 'Alamat', 'Paket', 'Status Pelanggan', 'Anggota Sejak'];
        return Excel::download(new RowsExport('Anggota Akun Induk', $headings, $rows),
            'akun-induk-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Ekspor Excel rincian tagihan gabungan satu akun induk untuk periode (isi sama dengan kartu di halaman detail). */
    public function exportStatement(Request $request, CustomerGroup $group)
    {
        if ($r = $this->guardReady()) return $r;
        $period = CustomerGroups::normalizePeriod($request->query('period'));
        $st = CustomerGroups::statement($group, $period);
        $statusLabels = ['paid' => 'Lunas', 'unpaid' => 'Belum bayar', 'partial' => 'Sebagian', 'overdue' => 'Jatuh tempo'];
        $rows = [];
        foreach ($st['rows'] as $row) {
            $c = $row['customer'];
            $inv = $row['invoice'];
            $rows[] = [
                $c->customer_id, $c->name, $c->package?->name,
                $inv?->invoice_number ?? 'Belum ada invoice periode ini',
                $inv ? $inv->periodLabel() : null, $inv?->due_date,
                $inv ? ($statusLabels[$inv->status] ?? $inv->status) : null,
                $row['total'], $row['paid'], $row['remaining'],
            ];
        }
        $t = $st['totals'];
        $rows[] = ['TOTAL', $t['members'] . ' anggota', null, $t['invoices'] . ' invoice', null, null,
                   $t['paid_count'] . ' lunas / ' . $t['unpaid_count'] . ' belum', $t['total'], $t['paid'], $t['remaining']];

        $headings = ['ID Pelanggan', 'Nama Pelanggan', 'Paket', 'No. Invoice', 'Periode', 'Jatuh Tempo', 'Status',
                     'Total', 'Dibayar', 'Sisa'];
        $slug = Str::limit(Str::slug((string) $group->name), 60, '') ?: ('akun-' . $group->id);
        return Excel::download(new RowsExport('Tagihan ' . $st['period'], $headings, $rows),
            'tagihan-gabungan-' . $slug . '-' . $st['period'] . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        if ($r = $this->guardReady()) return $r;
        $data = $request->validate($this->rules());
        $data['notify_members'] = $request->boolean('notify_members');
        $u = auth()->user();
        $data['created_by'] = $u instanceof \App\Models\User ? $u->id : null;
        $g = CustomerGroup::create($data);
        return redirect()->route('customer-groups.show', $g)->with('success', 'Akun induk dibuat. Tambahkan pelanggan anggotanya.');
    }

    public function show(Request $request, CustomerGroup $group)
    {
        if ($r = $this->guardReady()) return $r;
        $period = CustomerGroups::normalizePeriod($request->query('period'));
        return view('features.customer-groups.show', [
            'group'     => $group,
            'members'   => $group->members()->with('package')->orderBy('customers.name')->get(),
            'statement' => CustomerGroups::statement($group, $period),
            'period'    => $period,
            'canManage' => $this->canManage(),
        ]);
    }

    public function update(Request $request, CustomerGroup $group)
    {
        $this->authorizeManage();
        $data = $request->validate($this->rules());
        $data['notify_members'] = $request->boolean('notify_members');
        $group->update($data);
        return back()->with('success', 'Akun induk diperbarui.');
    }

    public function destroy(CustomerGroup $group)
    {
        $this->authorizeManage();
        DB::connection($group->getConnectionName())->transaction(function () use ($group) {
            DB::connection($group->getConnectionName())->table('customer_group_members')->where('group_id', $group->id)->delete();
            $group->delete();
        });
        return redirect()->route('customer-groups.index')->with('success', 'Akun induk dihapus (invoice pelanggan tidak berubah).');
    }

    public function storeMembers(Request $request, CustomerGroup $group)
    {
        $this->authorizeManage();
        $data = $request->validate(['customer_ids' => 'required|array|min:1', 'customer_ids.*' => 'integer']);
        $res = CustomerGroups::addMembers($group, $data['customer_ids']);
        $msg = $res['added'] . ' pelanggan ditambahkan.';
        if ($res['skipped']) {
            $msg .= ' Dilewati (sudah anggota akun induk lain): ' . implode(', ', array_slice($res['skipped'], 0, 5)) . '.';
        }
        return back()->with($res['added'] > 0 ? 'success' : 'error', $msg);
    }

    public function destroyMember(CustomerGroup $group, int $customer)
    {
        $this->authorizeManage();
        CustomerGroups::removeMember($group, $customer);
        return back()->with('success', 'Pelanggan dikeluarkan dari akun induk.');
    }

    /** JSON pencarian pelanggan untuk ditambahkan (nama / ID pelanggan / WA). */
    public function searchCustomers(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) return response()->json(['data' => []]);
        $rows = Customer::query()
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")
                ->orWhere('whatsapp', 'like', "%{$q}%"))
            ->orderBy('name')->limit(20)->get(['id', 'customer_id', 'name', 'address', 'status']);
        $taken = CustomerGroups::ready()
            ? DB::table('customer_group_members as m')->join('customer_groups as g', 'g.id', '=', 'm.group_id')
                ->whereIn('m.customer_id', $rows->pluck('id'))->pluck('g.name', 'm.customer_id')
            : collect();
        return response()->json(['data' => $rows->map(fn ($c) => [
            'id' => $c->id, 'customer_id' => $c->customer_id, 'name' => $c->name,
            'address' => \Illuminate\Support\Str::limit((string) $c->address, 60), 'status' => $c->status,
            'group' => $taken[$c->id] ?? null,
        ])->values()]);
    }

    public function print(Request $request, CustomerGroup $group)
    {
        $period = CustomerGroups::normalizePeriod($request->query('period'));
        return view('features.customer-groups.print', [
            'group' => $group, 'statement' => CustomerGroups::statement($group, $period),
            'banks' => CustomerGroups::bankAccounts(), 'public' => false,
        ]);
    }

    private function publicUrl(CustomerGroup $group, string $period): string
    {
        $c = DB::getDefaultConnection() === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        return URL::temporarySignedRoute('customer-groups.public', now()->addDays(30),
            ['group' => $group->id, 'period' => $period, 'c' => $c]);
    }

    public function send(Request $request, CustomerGroup $group)
    {
        $this->authorizeManage();
        $period = CustomerGroups::normalizePeriod($request->input('period'));
        try {
            $ok = CustomerGroups::sendStatement($group, $period, $this->publicUrl($group, $period));
        } catch (\Throwable $e) {
            return back()->with('error', 'Tagihan gabungan gagal dikirim: ' . $e->getMessage());
        }
        return back()->with($ok ? 'success' : 'error', $ok
            ? 'Tagihan gabungan ' . CustomerGroups::periodLabel($period) . ' dikirim ke WA PIC.'
            : 'Tagihan gabungan gagal dikirim. Cek gateway WhatsApp / Log WhatsApp.');
    }

    public function pay(Request $request, CustomerGroup $group)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'period'  => 'required|string',
            'method'  => 'required|in:cash,transfer',
            'notes'   => 'nullable|string|max:255',
            'paid_at' => 'nullable|date',
        ]);
        $period = CustomerGroups::normalizePeriod($data['period']);
        try {
            $res = CustomerGroups::payPeriod($group, $period, $data['method'], (string) ($data['notes'] ?? ''),
                !empty($data['paid_at']) ? \Carbon\Carbon::parse($data['paid_at']) : null);
        } catch (\Throwable $e) {
            Log::error("[CustomerGroups] bayar gabungan #{$group->id} gagal: " . $e->getMessage());
            return back()->with('error', 'Pembayaran gabungan gagal (tidak ada yang dicatat): ' . $e->getMessage());
        }
        if ($res['paid'] === 0) return back()->with('error', 'Tidak ada invoice anggota yang perlu dibayar pada periode ini.');
        return back()->with('success', "Pembayaran gabungan dicatat: {$res['paid']} invoice, total Rp "
            . number_format($res['amount'], 0, ',', '.') . '.');
    }

    /** Rincian tagihan gabungan publik (link bertanda tangan di pesan WA PIC). ?c = perusahaan. */
    public function publicStatement(Request $request, string $group)
    {
        $companyId = (int) $request->query('c', CompanyContext::COMPANY_A);
        $conn = CompanyContext::singleCompany()
            ? CompanyContext::CONNECTION_A
            : (CompanyContext::connectionFor($companyId) ?? CompanyContext::CONNECTION_A);
        abort_unless(CustomerGroups::ready($conn), 404);
        DB::setDefaultConnection($conn);
        $g = CustomerGroup::on($conn)->findOrFail((int) $group);
        $period = CustomerGroups::normalizePeriod($request->query('period'));
        return view('features.customer-groups.print', [
            'group' => $g, 'statement' => CustomerGroups::statement($g, $period),
            'banks' => CustomerGroups::bankAccounts($conn), 'public' => true,
        ]);
    }

    public function settings(Request $request)
    {
        $this->authorizeManage();
        Setting::set(CustomerGroups::SETTING, $request->boolean('enabled') ? '1' : '0',
            'Akun Induk (tagihan gabungan) aktif', 'boolean', 'customer_groups');
        return back()->with('success', 'Pengaturan Akun Induk disimpan.');
    }
}

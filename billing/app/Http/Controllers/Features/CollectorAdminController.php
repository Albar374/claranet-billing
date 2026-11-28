<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorAssignment;
use App\Support\Features\Collector\CollectorDeposit;
use App\Support\Features\Collector\CollectorException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Admin / kasir: Kolektor Lapangan — rekap per kolektor, penugasan area/pelanggan, setoran (terima dengan
 * jumlah aktual → selisih tercatat, atau tolak), pengaturan.
 * Permission: collector.index (lihat); aksi tulis wajib collector.index.edit (menu.access + dicek ulang di sini).
 */
class CollectorAdminController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'collector.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Kolektor Lapangan.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Kolektor Lapangan belum ada. Jalankan php artisan migrate.');
    }

    private static function dateOr(?string $v, Carbon $fallback): Carbon
    {
        try {
            return $v ? Carbon::parse($v) : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function index(Request $request)
    {
        if (!Collector::ready()) return $this->notReady();

        $from = self::dateOr($request->input('from'), now()->startOfMonth())->startOfDay();
        $to = self::dateOr($request->input('to'), now())->endOfDay();
        if ($from->gt($to)) [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];

        $recap = Collector::recap($from, $to);
        $assignments = CollectorAssignment::with(['zone:id,name', 'customer:id,name,customer_id'])
            ->orderBy('user_id')->orderBy('zone_id')->orderBy('id')->get()->groupBy('user_id');
        $assignedUsers = User::whereIn('id', $assignments->keys())->get(['id', 'name'])->keyBy('id');
        $collectors = Collector::collectorUsers();
        $zones = Zone::orderBy('name')->get(['id', 'name']);
        $pendingCount = CollectorDeposit::where('status', 'pending')->count();
        $settings = [
            'collector_enabled'       => (string) setting('collector_enabled', '0') === '1',
            'collector_wa_receipt'    => Collector::waReceipt(),
            'collector_allow_partial' => Collector::allowPartial(),
            'collector_only_due'      => Collector::onlyDue(),
        ];
        $canManage = $this->canManage();

        return view('features.collector.admin.index', compact('recap', 'assignments', 'assignedUsers', 'collectors', 'zones',
            'pendingCount', 'settings', 'canManage', 'from', 'to'));
    }

    /** Cari pelanggan (AJAX) untuk penugasan per pelanggan. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2) return response()->json([]);
        $like = '%' . addcslashes($s, '%_\\') . '%';
        $rows = Customer::with('zone:id,name')->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('customer_id', 'like', $like)->orWhere('whatsapp', 'like', $like))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'customer_id', 'zone_id']);
        return response()->json($rows->map(fn ($c) => [
            'id'    => $c->id,
            'label' => "{$c->name} ({$c->customer_id})" . ($c->zone ? ' — ' . $c->zone->name : ''),
        ]));
    }

    public function storeAssignment(Request $request)
    {
        $this->authorizeManage();
        if (!Collector::ready()) return $this->notReady();
        $data = $request->validate([
            'user_id'     => 'required|integer',
            'zone_ids'    => 'nullable|array',
            'zone_ids.*'  => 'integer',
            'customer_id' => 'nullable|integer',
        ]);
        $user = User::find($data['user_id']);
        if (!$user) return back()->with('error', 'Staf kolektor tidak ditemukan.');
        $zoneIds = Zone::whereIn('id', $data['zone_ids'] ?? [])->pluck('id')->all();
        $customer = !empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;
        if (!$zoneIds && !$customer) return back()->with('error', 'Pilih minimal satu area atau satu pelanggan.');

        $added = 0;
        foreach ($zoneIds as $zid) {
            $a = CollectorAssignment::firstOrCreate(['user_id' => $user->id, 'zone_id' => $zid, 'customer_id' => null], ['created_by' => auth()->id()]);
            if ($a->wasRecentlyCreated) $added++;
        }
        if ($customer) {
            $a = CollectorAssignment::firstOrCreate(['user_id' => $user->id, 'zone_id' => null, 'customer_id' => $customer->id], ['created_by' => auth()->id()]);
            if ($a->wasRecentlyCreated) $added++;
        }
        Log::info('[Collector] user=' . auth()->id() . " tambah penugasan kolektor={$user->id} zona=" . implode(',', $zoneIds) . ' pelanggan=' . ($customer?->id ?? '-'));

        return back()->with('success', $added > 0 ? "{$added} penugasan ditambahkan untuk {$user->name}." : 'Penugasan sudah ada sebelumnya.');
    }

    public function destroyAssignment(int $assignment)
    {
        $this->authorizeManage();
        if (!Collector::ready()) return $this->notReady();
        $a = CollectorAssignment::find($assignment);
        if (!$a) return back()->with('error', 'Penugasan tidak ditemukan.');
        $a->delete();
        Log::info('[Collector] user=' . auth()->id() . " hapus penugasan #{$assignment}");
        return back()->with('success', 'Penugasan dihapus.');
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        foreach ([
            'collector_enabled'       => 'Kolektor Lapangan aktif',
            'collector_wa_receipt'    => 'Kwitansi WA pembayaran kolektor',
            'collector_allow_partial' => 'Kolektor boleh menerima pembayaran sebagian',
            'collector_only_due'      => 'Kolektor hanya melihat tagihan yang sudah jatuh tempo',
        ] as $key => $label) {
            Setting::set($key, $request->boolean($key) ? '1' : '0', $label, 'boolean', 'collector');
        }
        return back()->with('success', 'Pengaturan Kolektor Lapangan disimpan.');
    }

    // ── Setoran ──────────────────────────────────────────────────────────────
    public function deposits(Request $request)
    {
        if (!Collector::ready()) return $this->notReady();
        $status = (string) $request->input('status', 'pending');
        $q = CollectorDeposit::with(['user:id,name', 'reviewer:id,name']);
        if (array_key_exists($status, CollectorDeposit::STATUSES)) $q->where('status', $status);
        if ($uid = (int) $request->input('user_id')) $q->where('user_id', $uid);
        if ($request->filled('from')) $q->whereDate('deposit_date', '>=', self::dateOr($request->input('from'), now())->toDateString());
        if ($request->filled('to')) $q->whereDate('deposit_date', '<=', self::dateOr($request->input('to'), now())->toDateString());
        $totals = (clone $q)->setEagerLoads([])->selectRaw('COALESCE(SUM(expected_amount),0) as expected, COALESCE(SUM(declared_amount),0) as declared,
            COALESCE(SUM(received_amount),0) as received, COALESCE(SUM(variance),0) as variance')->toBase()->first();
        $deposits = $q->orderByRaw("status = 'pending' DESC")->latest('deposit_date')->latest('id')->paginate(25)->withQueryString();
        $userIds = CollectorDeposit::query()->distinct()->pluck('user_id');
        $users = User::whereIn('id', $userIds)->orderBy('name')->get(['id', 'name']);
        $canManage = $this->canManage();

        return view('features.collector.admin.deposits', compact('deposits', 'totals', 'users', 'status', 'canManage'));
    }

    public function showDeposit(int $deposit)
    {
        if (!Collector::ready()) return $this->notReady();
        $d = CollectorDeposit::with(['user:id,name', 'reviewer:id,name', 'visits.customer:id,name,customer_id', 'visits.invoice:id,invoice_number', 'visits.payment:id,payment_number'])
            ->find($deposit);
        if (!$d) return redirect()->route('collector.deposits')->with('error', 'Setoran tidak ditemukan.');
        $canManage = $this->canManage();
        return view('features.collector.admin.deposit-show', compact('d', 'canManage'));
    }

    public function approveDeposit(Request $request, int $deposit)
    {
        $this->authorizeManage();
        if (!Collector::ready()) return $this->notReady();
        $data = $request->validate([
            'received_amount' => 'required|numeric|min:0',
            'review_note'     => 'nullable|string|max:255',
        ]);
        $d = CollectorDeposit::find($deposit);
        if (!$d) return back()->with('error', 'Setoran tidak ditemukan.');

        try {
            $d = Collector::approveDeposit($d, (float) $data['received_amount'], auth()->user(), (string) ($data['review_note'] ?? ''));
        } catch (CollectorException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Collector] user=' . auth()->id() . " terima setoran {$d->number} received={$d->received_amount} variance={$d->variance}");

        $var = (float) $d->variance;
        return back()->with('success', "Setoran {$d->number} diterima " . Collector::rp($d->received_amount)
            . ($var == 0.0 ? ' — sesuai.' : ($var < 0 ? ' — KURANG ' . Collector::rp(abs($var)) . '.' : ' — lebih ' . Collector::rp($var) . '.')));
    }

    public function rejectDeposit(Request $request, int $deposit)
    {
        $this->authorizeManage();
        if (!Collector::ready()) return $this->notReady();
        $data = $request->validate(['review_note' => 'required|string|max:255'], ['review_note.required' => 'Alasan penolakan wajib diisi.']);
        $d = CollectorDeposit::find($deposit);
        if (!$d) return back()->with('error', 'Setoran tidak ditemukan.');

        try {
            $d = Collector::rejectDeposit($d, auth()->user(), (string) $data['review_note']);
        } catch (CollectorException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Collector] user=' . auth()->id() . " tolak setoran {$d->number}");
        return back()->with('success', "Setoran {$d->number} ditolak. Tagihan tunai dikembalikan ke kolektor untuk disetor ulang.");
    }
}

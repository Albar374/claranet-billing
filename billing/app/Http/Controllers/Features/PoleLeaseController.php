<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\PoleLeasePayment;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Admin: kontrak sewa tiang — daftar (badge lewat/segera jatuh tempo), CRUD, detail + riwayat pembayaran,
 * catat pembayaran (bukti ke disk private, opsional pengeluaran Transaksi Kas), hapus pembayaran terakhir.
 * Permission poles.index (lihat) / poles.index.edit (tulis; dicek ulang di sini).
 */
class PoleLeaseController extends Controller
{
    public function index(Request $request)
    {
        if (!Poles::ready()) return PoleAdminController::notReady();
        $q = PoleLease::query()->withCount('poles')->withSum('payments as paid_total', 'amount');
        $status = (string) $request->input('status', '');
        $today = now()->toDateString();
        $limit = now()->addDays(Poles::remindDays())->toDateString();
        match ($status) {
            'overdue'  => $q->where('status', 'active')->whereDate('next_due_date', '<', $today),
            'due_soon' => $q->where('status', 'active')->whereDate('next_due_date', '>=', $today)->whereDate('next_due_date', '<=', $limit),
            'active', 'ended', 'cancelled' => $q->where('status', $status),
            default    => null,
        };
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('lessor_name', 'like', $like)->orWhere('contract_number', 'like', $like));
        }
        $leases = $q->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('next_due_date')->orderBy('id')
            ->paginate(30)->withQueryString();
        $canManage = PoleAdminController::canManage();
        return view('features.poles.admin.leases', compact('leases', 'status', 'canManage'));
    }

    public function create()
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        return $this->form(new PoleLease([
            'lessor_type' => 'pln', 'billing_period' => 'monthly', 'status' => 'active',
            'start_date' => now()->startOfMonth()->toDateString(), 'pole_count' => 0, 'price_per_pole' => 0,
        ]));
    }

    public function edit(int $lease)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $l = PoleLease::with('poles')->find($lease);
        if (!$l) return redirect()->route('poles.leases')->with('error', 'Kontrak tidak ditemukan.');
        return $this->form($l);
    }

    private function form(PoleLease $lease)
    {
        return view('features.poles.admin.lease-form', [
            'lease'      => $lease,
            'poleOpts'   => Poles::poleOptions(),
            'selected'   => $lease->exists ? $lease->poles->pluck('id')->map(fn ($v) => (int) $v)->all() : [],
            'accounts'   => $this->accounts(),
            'categories' => $this->categories(),
        ]);
    }

    private function accounts()
    {
        try {
            return Schema::hasTable('finance_accounts') ? FinanceAccount::active()->orderBy('name')->get(['id', 'name']) : collect();
        } catch (\Throwable) {
            return collect();
        }
    }

    private function categories()
    {
        try {
            return Schema::hasTable('finance_categories') ? FinanceCategory::active()->expense()->orderBy('name')->get(['id', 'name']) : collect();
        } catch (\Throwable) {
            return collect();
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'                => 'required|string|max:150',
            'lessor_type'         => 'required|in:' . implode(',', array_keys(Poles::OWNER_TYPES)),
            'lessor_name'         => 'required|string|max:150',
            'lessor_contact'      => 'nullable|string|max:150',
            'contract_number'     => 'nullable|string|max:100',
            'pole_count'          => 'nullable|integer|min:0|max:1000000',
            'price_per_pole'      => 'required|numeric|min:0|max:999999999999',
            'billing_period'      => 'required|in:' . implode(',', array_keys(Poles::PERIODS)),
            'start_date'          => 'required|date',
            'end_date'            => 'nullable|date',
            'next_due_date'       => 'nullable|date',
            'status'              => 'nullable|in:' . implode(',', array_keys(Poles::LEASE_STATUSES)),
            'finance_account_id'  => 'nullable|integer',
            'finance_category_id' => 'nullable|integer',
            'notes'               => 'nullable|string|max:2000',
            'pole_ids'            => 'nullable|array|max:5000',
            'pole_ids.*'          => 'integer',
        ]);
    }

    public function store(Request $request)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        try {
            $l = Poles::saveLease($this->validated($request), null, auth()->user());
        } catch (PolesException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " buat kontrak sewa #{$l->id} {$l->name}");
        return redirect()->route('poles.leases.show', $l->id)->with('success', "Kontrak \"{$l->name}\" disimpan. Jatuh tempo pertama "
            . ($l->next_due_date?->format('d/m/Y') ?? '-') . '.');
    }

    public function update(Request $request, int $lease)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $l = PoleLease::find($lease);
        if (!$l) return redirect()->route('poles.leases')->with('error', 'Kontrak tidak ditemukan.');
        try {
            Poles::saveLease($this->validated($request), $l, auth()->user());
        } catch (PolesException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " ubah kontrak sewa #{$l->id}");
        return redirect()->route('poles.leases.show', $l->id)->with('success', "Kontrak \"{$l->name}\" diperbarui.");
    }

    public function destroy(int $lease)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $l = PoleLease::find($lease);
        if (!$l) return back()->with('error', 'Kontrak tidak ditemukan.');
        if (PoleLeasePayment::where('lease_id', $l->id)->exists()) {
            $l->forceFill(['status' => 'cancelled'])->save();
            return redirect()->route('poles.leases')->with('success', "Kontrak \"{$l->name}\" punya riwayat pembayaran — ditandai Dibatalkan (riwayat tetap tersimpan).");
        }
        Poles::deleteLease($l);
        Log::info('[Poles] user=' . auth()->id() . " hapus kontrak sewa #{$lease}");
        return redirect()->route('poles.leases')->with('success', "Kontrak \"{$l->name}\" dihapus.");
    }

    public function show(int $lease)
    {
        if (!Poles::ready()) return PoleAdminController::notReady();
        $l = PoleLease::with(['poles' => fn ($q) => $q->orderBy('code'), 'creator:id,name'])->withCount('poles')->find($lease);
        if (!$l) return redirect()->route('poles.leases')->with('error', 'Kontrak tidak ditemukan.');
        $payments = PoleLeasePayment::with('creator:id,name')->where('lease_id', $l->id)
            ->orderByDesc('period_start')->orderByDesc('id')->paginate(24);
        $latestId = (int) PoleLeasePayment::where('lease_id', $l->id)->orderByDesc('period_start')->orderByDesc('id')->value('id');
        $canManage = PoleAdminController::canManage();
        return view('features.poles.admin.lease-show', [
            'lease'      => $l,
            'payments'   => $payments,
            'latestId'   => $latestId,
            'canManage'  => $canManage,
            'accounts'   => $canManage ? $this->accounts() : collect(),
            'categories' => $canManage ? $this->categories() : collect(),
        ]);
    }

    public function storePayment(Request $request, int $lease)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $l = PoleLease::withCount('poles')->find($lease);
        if (!$l) return back()->with('error', 'Kontrak tidak ditemukan.');
        $data = $request->validate([
            'paid_at'             => 'required|date',
            'amount'              => 'nullable|numeric|min:0|max:999999999999',
            'method'              => 'nullable|in:' . implode(',', array_keys(Poles::PAYMENT_METHODS)),
            'reference'           => 'nullable|string|max:120',
            'notes'               => 'nullable|string|max:2000',
            'finance_account_id'  => 'nullable|integer',
            'finance_category_id' => 'nullable|integer',
            'proof'               => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ]);
        try {
            $p = Poles::recordPayment($l, collect($data)->except('proof')->all(), $request->file('proof'), auth()->id());
        } catch (PolesException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " catat bayar sewa #{$l->id} pembayaran #{$p->id} " . $p->amount);
        return redirect()->route('poles.leases.show', $l->id)->with('success', 'Pembayaran ' . Poles::rp($p->amount) . ' periode '
            . $p->periodLabel() . ' dicatat' . ($p->finance_transaction_id ? ' (juga di Transaksi Kas)' : '') . '.');
    }

    public function destroyPayment(int $payment)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $p = PoleLeasePayment::find($payment);
        if (!$p) return back()->with('error', 'Pembayaran tidak ditemukan.');
        try {
            $hadTrx = Poles::deletePayment($p);
        } catch (PolesException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " hapus pembayaran sewa #{$payment}");
        return redirect()->route('poles.leases.show', $p->lease_id)->with('success', 'Pembayaran dihapus, jatuh tempo kembali ke '
            . $p->period_start->format('d/m/Y') . '.' . ($hadTrx ? ' Transaksi Kas terkait tidak ikut dihapus — hapus manual di Keuangan bila perlu.' : ''));
    }
}

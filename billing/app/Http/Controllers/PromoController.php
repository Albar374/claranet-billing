<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\PromoCoupon;
use App\Models\PromoCredit;
use App\Models\PromoRedemption;
use App\Models\PromoReferral;
use App\Models\PromoSignup;
use App\Models\Setting;
use App\Support\Features\Promo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin: Kode Promo (kupon), pemakaian, referral & pengaturannya. Permission: promo.index (+ .edit). */
class PromoController extends Controller
{
    private const MENU = 'promo.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
    }

    private function ensureReady()
    {
        abort_unless(Promo::ready(), 503, 'Tabel promo belum ada. Jalankan php artisan migrate.');
    }

    // ── Kupon ───────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $this->ensureReady();
        $q = PromoCoupon::query()->latest('id');
        if ($s = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('code', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%"));
        }
        $coupons = $q->paginate(20)->withQueryString();
        $stats = [
            'active'   => PromoCoupon::where('is_active', true)->count(),
            'used'     => PromoRedemption::where('status', 'applied')->where('kind', 'coupon')->count(),
            'discount' => (float) PromoRedemption::where('status', 'applied')->where('method', 'invoice')->sum('amount'),
            'referral' => PromoReferral::count(),
            'pending_signups' => PromoSignup::where('status', 'pending')->count(),
        ];
        $packages = Package::orderBy('name')->get(['id', 'name', 'price'])->keyBy('id');
        $canEdit = $this->canEdit();
        return view('promo.index', compact('coupons', 'stats', 'packages', 'canEdit'));
    }

    public function create()
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $coupon = new PromoCoupon(['type' => 'percent', 'quota_per_customer' => 1, 'months' => 1, 'is_active' => true]);
        $packages = Package::orderBy('name')->get(['id', 'name', 'price']);
        return view('promo.form', compact('coupon', 'packages'));
    }

    public function edit(PromoCoupon $coupon)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $packages = Package::orderBy('name')->get(['id', 'name', 'price']);
        return view('promo.form', compact('coupon', 'packages'));
    }

    private function validated(Request $request, ?PromoCoupon $coupon = null): array
    {
        $request->merge(['code' => Promo::normalize($request->input('code'))]);
        $data = $request->validate([
            'code'               => ['required', 'string', 'min:3', 'max:40', Rule::unique('mysql.promo_coupons', 'code')->ignore($coupon?->id)],
            'name'               => 'required|string|max:150',
            'description'        => 'nullable|string|max:1000',
            'type'               => 'required|in:percent,nominal',
            'value'              => 'required|numeric|min:0.01' . ($request->input('type') === 'percent' ? '|max:100' : ''),
            'max_discount'       => 'nullable|numeric|min:0',
            'valid_from'         => 'nullable|date',
            'valid_until'        => 'nullable|date|after_or_equal:valid_from',
            'quota_total'        => 'nullable|integer|min:1',
            'quota_per_customer' => 'required|integer|min:1|max:100',
            'package_ids'        => 'nullable|array',
            'package_ids.*'      => 'integer',
            'new_customer_only'  => 'nullable|boolean',
            'months'             => 'required|integer|min:1|max:36',
            'is_active'          => 'nullable|boolean',
        ], [
            'code.unique' => 'Kode promo sudah dipakai.',
        ]);
        if (\App\Models\PromoReferralCode::where('code', $data['code'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['code' => 'Kode bentrok dengan kode referal pelanggan.']);
        }
        $data['new_customer_only'] = $request->boolean('new_customer_only');
        $data['is_active'] = $request->boolean('is_active');
        $data['package_ids'] = array_values(array_filter(array_map('intval', (array) ($data['package_ids'] ?? [])))) ?: null;
        if ($data['type'] !== 'percent') $data['max_discount'] = null;
        return $data;
    }

    public function store(Request $request)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();
        PromoCoupon::create($data);
        return redirect()->route('promo.index')->with('success', 'Kode promo ' . $data['code'] . ' dibuat.');
    }

    public function update(Request $request, PromoCoupon $coupon)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $coupon->update($this->validated($request, $coupon));
        return redirect()->route('promo.index')->with('success', 'Kode promo ' . $coupon->code . ' diperbarui.');
    }

    public function destroy(PromoCoupon $coupon)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        if ($coupon->used_count > 0 || $coupon->redemptions()->exists()) {
            $coupon->update(['is_active' => false]);
            return back()->with('success', 'Kode promo sudah pernah dipakai — dinonaktifkan (riwayat tetap tersimpan).');
        }
        $coupon->delete();
        return back()->with('success', 'Kode promo dihapus.');
    }

    // ── Terapkan kupon (admin) ──────────────────────────────────────────────

    private function findCustomer(string $key): ?Customer
    {
        $key = trim($key);
        if ($key === '') return null;
        return Customer::where('customer_id', $key)
            ->orWhere(fn ($q) => ctype_digit($key) ? $q->where('id', (int) $key) : $q->whereRaw('1=0'))
            ->first();
    }

    public function applyStore(Request $request)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $data = $request->validate([
            'code'   => 'required|string|max:40',
            'target' => 'required|in:invoice,customer',
            'ref'    => 'required|string|max:60',
            'force'  => 'nullable|boolean',
        ], [], ['ref' => $request->input('target') === 'invoice' ? 'No. invoice' : 'ID pelanggan']);

        $coupon = Promo::findCoupon($data['code']);
        if (!$coupon) return back()->withInput()->with('error', 'Kode promo tidak ditemukan.');

        try {
            if ($data['target'] === 'invoice') {
                $ref = trim($data['ref']);
                $inv = Invoice::where('invoice_number', $ref)
                    ->orWhere(fn ($q) => ctype_digit($ref) ? $q->where('id', (int) $ref) : $q->whereRaw('1=0'))
                    ->first();
                if (!$inv) return back()->withInput()->with('error', 'Invoice tidak ditemukan.');
                $r = Promo::applyCouponToInvoice($coupon, $inv, auth()->id());
                $msg = "Kupon {$coupon->code} diterapkan ke invoice {$inv->invoice_number}: potongan " . Promo::rupiah((float) $r->amount) . '.';
            } else {
                $cust = $this->findCustomer($data['ref']);
                if (!$cust) return back()->withInput()->with('error', 'Pelanggan tidak ditemukan.');
                $r = Promo::applyCouponToCustomer($coupon, $cust, auth()->id(), null, $request->boolean('force'));
                $msg = "Kupon {$coupon->code} dipasang ke {$cust->name}: {$r->note}.";
            }
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return back()->with('success', $msg);
    }

    public function redemptionDestroy(PromoRedemption $redemption)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        if ($redemption->status !== 'applied') return back()->with('error', 'Pemakaian sudah dibatalkan.');

        DB::connection(Promo::DB)->transaction(function () use ($redemption) {
            if ($redemption->method === 'invoice' && ($inv = $redemption->invoiceModel())
                && in_array($inv->status, ['unpaid', 'overdue', 'partial'], true)) {
                $amt = (float) $redemption->amount;
                $inv->discount_amount = max(0, (float) $inv->discount_amount - $amt);
                $inv->total_amount    = (float) $inv->total_amount + $amt;
                $inv->discount_note   = trim(str_replace(['; Promo ' . $redemption->code, 'Promo ' . $redemption->code], '', (string) $inv->discount_note), '; ') ?: null;
                $inv->save();
            } elseif ($redemption->method === 'customer_discount' && ($c = $redemption->customerModel())
                && str_contains((string) $c->discount_note, (string) $redemption->code)) {
                $c->forceFill(['discount_type' => null, 'discount_value' => null, 'discount_period_from' => null, 'discount_period_to' => null, 'discount_note' => null])->saveQuietly();
            }
            if ($redemption->coupon_id) PromoCoupon::whereKey($redemption->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
            $redemption->update(['status' => 'cancelled', 'note' => trim($redemption->note . ' | dibatalkan oleh ' . (auth()->user()->name ?? 'admin'))]);
        });
        return back()->with('success', 'Pemakaian promo dibatalkan.');
    }

    // ── Pemakaian & pendaftaran ber-kode ────────────────────────────────────

    public function usages(Request $request)
    {
        $this->ensureReady();
        $q = PromoRedemption::with('coupon')->latest('id');
        if ($k = $request->input('kind')) $q->where('kind', $k);
        if ($c = $request->input('coupon')) $q->where('coupon_id', (int) $c);
        $redemptions = $q->paginate(25, ['*'], 'page')->withQueryString();

        $custIds = [];
        foreach ($redemptions as $r) $custIds[$r->conn][] = $r->customer_id;
        $customers = $this->customersByConn($custIds);
        $invIds = [];
        foreach ($redemptions as $r) if ($r->invoice_id) $invIds[$r->conn][] = $r->invoice_id;
        $invoices = [];
        foreach ($invIds as $conn => $ids) {
            try {
                foreach (Invoice::on($conn)->whereIn('id', array_unique($ids))->get(['id', 'invoice_number']) as $i) $invoices[$conn . ':' . $i->id] = $i;
            } catch (\Throwable) {}
        }

        $signups = PromoSignup::latest('id')->when($request->input('signup') !== 'all', fn ($q) => $q->where('status', 'pending'))
            ->paginate(15, ['*'], 'sp')->withQueryString();
        $coupons = PromoCoupon::orderBy('code')->get(['id', 'code']);
        $canEdit = $this->canEdit();
        return view('promo.usages', compact('redemptions', 'customers', 'invoices', 'signups', 'coupons', 'canEdit'));
    }

    public function signupUpdate(Request $request, PromoSignup $signup)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $data = $request->validate(['customer' => 'required|string|max:60', 'force' => 'nullable|boolean']);
        if ($signup->status !== 'pending') return back()->with('error', 'Pendaftaran sudah diproses.');
        $cust = $this->findCustomer($data['customer']);
        if (!$cust) return back()->with('error', 'Pelanggan tidak ditemukan (pakai ID pelanggan).');
        $msgs = Promo::linkSignup($signup, $cust, auth()->id(), $request->boolean('force'));
        return back()->with('success', "Ditautkan ke {$cust->name}. " . implode(' ', $msgs));
    }

    public function signupDestroy(PromoSignup $signup)
    {
        $this->ensureReady();
        $this->authorizeEdit();
        $signup->update(['status' => 'cancelled']);
        return back()->with('success', 'Pendaftaran ber-kode diabaikan.');
    }

    // ── Referral ────────────────────────────────────────────────────────────

    public function referrals(Request $request)
    {
        $this->ensureReady();
        $board = PromoReferral::select('conn', 'referrer_customer_id',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status='rewarded' THEN 1 ELSE 0 END) as rewarded"),
                DB::raw("SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending"))
            ->where('status', '!=', 'cancelled')
            ->groupBy('conn', 'referrer_customer_id')
            ->orderByDesc('rewarded')->orderByDesc('total')
            ->limit(20)->get();
        $list = PromoReferral::latest('id')->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->paginate(25)->withQueryString();

        $ids = [];
        foreach ($board as $b) $ids[$b->conn][] = $b->referrer_customer_id;
        foreach ($list as $r) { $ids[$r->conn][] = $r->referrer_customer_id; $ids[$r->conn][] = $r->referee_customer_id; }
        $customers = $this->customersByConn($ids);

        $settings = [];
        foreach (Promo::DEFAULTS as $k => $v) $settings[$k] = Promo::setting($k);
        $walletAvailable = class_exists(\App\Support\Features\Wallet::class);
        $pendingCredits = (float) PromoCredit::where('status', 'pending')->sum('amount');
        $canEdit = $this->canEdit();
        return view('promo.referrals', compact('board', 'list', 'customers', 'settings', 'walletAvailable', 'pendingCredits', 'canEdit'));
    }

    public function settingsUpdate(Request $request)
    {
        $this->authorizeEdit();
        $data = $request->validate([
            'promo_referral_enabled'        => 'nullable|boolean',
            'promo_referral_reward_type'    => 'required|in:points,discount,wallet',
            'promo_referral_reward_points'  => 'required|integer|min:0|max:1000000',
            'promo_referral_reward_amount'  => 'required|numeric|min:0',
            'promo_referral_trigger'        => 'required|in:first_paid,installed',
            'promo_referee_discount_type'   => 'required|in:none,percent,nominal',
            'promo_referee_discount_value'  => 'required|numeric|min:0',
            'promo_referee_discount_months' => 'required|integer|min:1|max:12',
            'promo_referral_wa'             => 'nullable|boolean',
        ]);
        if ($data['promo_referee_discount_type'] === 'percent' && $data['promo_referee_discount_value'] > 100) {
            return back()->withInput()->with('error', 'Diskon persen maksimal 100.');
        }
        $data['promo_referral_enabled'] = $request->boolean('promo_referral_enabled') ? '1' : '0';
        $data['promo_referral_wa'] = $request->boolean('promo_referral_wa') ? '1' : '0';
        foreach ($data as $k => $v) Setting::set($k, (string) $v, $k, 'text', 'promo');
        return back()->with('success', 'Pengaturan referral disimpan.');
    }

    /** @param array<string, int[]> $idsByConn */
    private function customersByConn(array $idsByConn): array
    {
        $out = [];
        foreach ($idsByConn as $conn => $ids) {
            $ids = array_values(array_unique(array_filter($ids)));
            if (!$ids) continue;
            try {
                foreach (Customer::on($conn)->whereIn('id', $ids)->get(['id', 'customer_id', 'name', 'whatsapp']) as $c) {
                    $out[$conn . ':' . $c->id] = $c;
                }
            } catch (\Throwable) {}
        }
        return $out;
    }
}

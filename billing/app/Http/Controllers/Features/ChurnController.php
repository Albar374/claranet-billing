<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\ChurnFollowup;
use App\Models\Customer;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Churn\ChurnRisk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Admin: Pelanggan Berisiko (churn alert). Permission churn.index (lihat);
 * aksi (hubungi WA, tandai dihubungi, tiket cek jaringan, hitung ulang, pengaturan) wajib churn.index.edit.
 */
class ChurnController extends Controller
{
    private const PER_PAGE = 25;
    private const SORTS = ['score' => 's.score', 'name' => 'c.name', 'zone' => 'zone_name', 'followup' => 'f.last_at', 'computed' => 's.computed_at'];

    private function canEdit(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'churn.index.edit');
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
    }

    private function zoneIds(): ?array
    {
        try {
            $z = function_exists('safe_zone_ids') ? safe_zone_ids() : null;
            return $z === null ? null : array_values(array_map('intval', $z));
        } catch (\Throwable) {
            return null;
        }
    }

    public function index(Request $request)
    {
        $conn = DB::getDefaultConnection();
        if (!ChurnRisk::ready($conn)) {
            return view('features.churn.index', ['notReady' => true, 'canEdit' => false, 'enabled' => ChurnRisk::enabled()]);
        }
        $db = DB::connection($conn);

        $level = in_array($request->input('level'), ['tinggi', 'sedang', 'rendah', 'semua'], true) ? $request->input('level') : 'berisiko';
        $zone  = $request->filled('zone') ? (int) $request->input('zone') : null;
        $scope = in_array($request->input('scope'), ['isp', 'reseller', 'all'], true) ? $request->input('scope') : 'isp';
        $q     = trim((string) $request->input('q', ''));
        $sort  = array_key_exists((string) $request->input('sort'), self::SORTS) ? $request->input('sort') : 'score';
        $dir   = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $zones = $this->zoneIds();
        $hasZones = \Illuminate\Support\Facades\Schema::connection($conn)->hasTable('zones');

        $base = function () use ($db, $zone, $scope, $q, $zones) {
            $b = $db->table('churn_scores as s')->join('customers as c', 'c.id', '=', 's.customer_id')
                ->where('c.status', 'active');
            if ($scope === 'isp') $b->whereNull('c.reseller_id');
            elseif ($scope === 'reseller') $b->whereNotNull('c.reseller_id');
            if ($zones !== null) $b->whereIn('c.zone_id', $zones ?: [0]);
            if ($zone) $b->where('c.zone_id', $zone);
            if ($q !== '') {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
                $b->where(fn ($w) => $w->where('c.name', 'like', $like)->orWhere('c.customer_id', 'like', $like)->orWhere('c.whatsapp', 'like', $like));
            }
            return $b;
        };

        $counts = ['tinggi' => 0, 'sedang' => 0, 'rendah' => 0];
        foreach ($base()->selectRaw('s.level, COUNT(*) AS n')->groupBy('s.level')->get() as $r) {
            if (isset($counts[$r->level])) $counts[$r->level] = (int) $r->n;
        }

        $last = $db->table('churn_followups')->selectRaw('customer_id, MAX(created_at) AS last_at')->groupBy('customer_id');
        $rowsQ = $base()
            ->leftJoinSub($last, 'f', 'f.customer_id', '=', 's.customer_id')
            ->leftJoin('packages as p', 'p.id', '=', 'c.package_id')
            ->select(['s.customer_id', 's.score', 's.level', 's.reasons', 's.computed_at', 'f.last_at',
                      'c.customer_id as code', 'c.name', 'c.whatsapp', 'c.service_status', 'c.zone_id', 'p.name as package_name']);
        if ($hasZones) {
            $rowsQ->leftJoin('zones as z', 'z.id', '=', 'c.zone_id')->addSelect('z.name as zone_name');
        } else {
            $rowsQ->addSelect(DB::raw('NULL as zone_name'));
        }
        if ($level === 'berisiko') $rowsQ->whereIn('s.level', ['tinggi', 'sedang']);
        elseif ($level !== 'semua') $rowsQ->where('s.level', $level);

        $rows = $rowsQ->orderBy(self::SORTS[$sort], $dir)->orderByDesc('s.score')->orderBy('c.name')
            ->paginate(self::PER_PAGE)->withQueryString();

        // Tindak lanjut terakhir (1 query untuk baris di halaman).
        $ids = collect($rows->items())->pluck('customer_id')->all();
        $lastFollow = collect();
        if ($ids) {
            $lastFollow = ChurnFollowup::on($conn)->whereIn('customer_id', $ids)->with('user:id,name')
                ->orderByDesc('created_at')->orderByDesc('id')->get()->unique('customer_id')->keyBy('customer_id');
        }

        $zoneList = collect();
        if ($hasZones) {
            try {
                $zoneList = $db->table('zones')->when($zones !== null, fn ($w) => $w->whereIn('id', $zones ?: [0]))->orderBy('name')->get(['id', 'name']);
            } catch (\Throwable) {}
        }

        return view('features.churn.index', [
            'notReady'     => false,
            'enabled'      => ChurnRisk::enabled(),
            'canEdit'      => $this->canEdit(),
            'rows'         => $rows,
            'counts'       => $counts,
            'lastFollow'   => $lastFollow,
            'zoneList'     => $zoneList,
            'filters'      => compact('level', 'zone', 'scope', 'q', 'sort', 'dir'),
            'computedAt'   => $db->table('churn_scores')->max('computed_at'),
            'settings'     => ChurnRisk::settings(),
            'promoEnabled' => Route::has('promo.apply.store'),
        ]);
    }

    public function recompute()
    {
        $this->authorizeEdit();
        $conn = DB::getDefaultConnection();
        if (!ChurnRisk::ready($conn)) return back()->with('error', 'Tabel Pelanggan Berisiko belum ada. Jalankan migrasi.');
        @set_time_limit(300);
        $s = ChurnRisk::snapshot($conn);
        return back()->with('success', "Skor dihitung ulang: {$s['total']} pelanggan aktif — {$s['tinggi']} risiko tinggi, {$s['sedang']} sedang.");
    }

    public function followup(Request $request, Customer $customer)
    {
        $this->authorizeEdit();
        $data = $request->validate([
            'action' => 'required|in:' . implode(',', array_keys(ChurnFollowup::ACTIONS)),
            'note'   => 'nullable|string|max:500',
        ]);
        ChurnRisk::logFollowup($customer->id, auth()->id(), $data['action'], $data['note'] ?? null);
        return back()->with('success', "Tindak lanjut untuk {$customer->name} dicatat.");
    }

    /** Catat "hubungi via WA" lalu buka wa.me dengan pesan template. */
    public function whatsapp(Customer $customer)
    {
        $this->authorizeEdit();
        $customer->loadMissing('package');
        $url = ChurnRisk::waUrl($customer);
        if (!$url) return back()->with('error', "Nomor WhatsApp {$customer->name} belum diisi.");
        ChurnRisk::logFollowup($customer->id, auth()->id(), 'wa', 'Membuka chat WhatsApp');
        return redirect()->away($url);
    }

    public function ticket(Request $request, Customer $customer)
    {
        $this->authorizeEdit();
        $note = $request->validate(['note' => 'nullable|string|max:500'])['note'] ?? null;
        try {
            $ticket = ChurnRisk::createCheckTicket($customer, auth()->id(), $note);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        ChurnRisk::logFollowup($customer->id, auth()->id(), 'ticket', "Tiket {$ticket->ticket_number} dibuat");
        return back()->with('success', "Tiket cek jaringan {$ticket->ticket_number} dibuat untuk {$customer->name}.");
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeEdit();
        $rules = ['churn_enabled' => 'nullable', 'churn_wa_template' => 'nullable|string|max:2000'];
        foreach (array_keys(ChurnRisk::SETTINGS) as $k) {
            if (!isset($rules[$k])) $rules[$k] = 'nullable|integer|min:0|max:' . ($k === 'churn_ticket_days' ? 365 : 100);
        }
        $data = $request->validate($rules);
        if ((int) ($data['churn_level_medium'] ?? 30) >= (int) ($data['churn_level_high'] ?? 60)) {
            return back()->withInput()->with('error', 'Ambang level sedang harus lebih kecil dari ambang level tinggi.');
        }
        ChurnRisk::saveSettings($data);
        return back()->with('success', 'Pengaturan Pelanggan Berisiko disimpan. Klik "Hitung ulang" agar skor memakai bobot baru.');
    }
}

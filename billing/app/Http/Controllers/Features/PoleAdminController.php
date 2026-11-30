<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\PoleLeasePayment;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Admin: Sewa Tiang & Izin Jaringan — ringkasan (sewa jatuh tempo, izin habis, pengaturan), registri tiang (CRUD,
 * impor CSV, peta Leaflet) dan penyajian berkas private (foto tiang, bukti bayar, dokumen izin).
 * Permission: poles.index (lihat); aksi tulis wajib poles.index.edit (menu.access untuk route
 * *.create/store/edit/update/destroy + dicek ulang di sini).
 */
class PoleAdminController extends Controller
{
    public static function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, Poles::PERMISSION_EDIT);
    }

    public static function authorizeManage(): void
    {
        abort_unless(self::canManage(), 403, 'Anda tidak memiliki akses mengelola Sewa Tiang & Izin.');
    }

    public static function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Sewa Tiang & Izin belum ada. Jalankan php artisan migrate.');
    }

    // ── Ringkasan ────────────────────────────────────────────────────────────
    public function index()
    {
        if (!Poles::ready()) return self::notReady();
        $summary = Poles::summary();
        $days = Poles::remindDays();
        $limit = now()->addDays($days)->toDateString();
        $dueLeases = PoleLease::query()->where('status', 'active')->whereNotNull('next_due_date')
            ->whereDate('next_due_date', '<=', $limit)->withCount('poles')->orderBy('next_due_date')->limit(30)->get();
        $expiringPermits = PolePermit::query()->where('status', 'active')->whereNotNull('valid_until')
            ->whereDate('valid_until', '<=', $limit)->orderBy('valid_until')->limit(30)->get();
        $settings = Poles::settings();
        $canManage = self::canManage();
        return view('features.poles.admin.index', compact('summary', 'days', 'dueLeases', 'expiringPermits', 'settings', 'canManage'));
    }

    public function updateSettings(Request $request)
    {
        self::authorizeManage();
        $data = $request->validate([
            'poles_remind_days' => 'nullable|integer|min:1|max:180',
            'poles_wa_numbers'  => 'nullable|string|max:500',
        ]);
        Poles::saveSettings($data + ['poles_enabled' => $request->boolean('poles_enabled')]);
        Log::info('[Poles] user=' . auth()->id() . ' ubah pengaturan');
        return back()->with('success', 'Pengaturan Sewa Tiang & Izin disimpan.');
    }

    // ── Tiang ────────────────────────────────────────────────────────────────
    public function poles(Request $request)
    {
        if (!Poles::ready()) return self::notReady();
        $q = Pole::query()->with(['zone:id,name'])->withCount(['leases', 'permits']);
        $status = (string) $request->input('status', '');
        $owner = (string) $request->input('owner_type', '');
        $zoneId = (int) $request->input('zone_id');
        if (array_key_exists($status, Poles::POLE_STATUSES)) $q->where('status', $status);
        if (array_key_exists($owner, Poles::OWNER_TYPES)) $q->where('owner_type', $owner);
        if ($zoneId) $q->where('zone_id', $zoneId);
        if ($request->input('gps') === 'none') $q->where(fn ($w) => $w->whereNull('latitude')->orWhereNull('longitude'));
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('address', 'like', $like)->orWhere('owner_name', 'like', $like));
        }
        $poles = $q->orderBy('code')->paginate(30)->withQueryString();
        $zones = Poles::zoneOptions();
        $canManage = self::canManage();
        return view('features.poles.admin.poles', compact('poles', 'status', 'owner', 'zoneId', 'zones', 'canManage'));
    }

    public function createPole()
    {
        self::authorizeManage();
        if (!Poles::ready()) return self::notReady();
        return $this->poleForm(new Pole(['owner_type' => 'pln', 'status' => 'active']));
    }

    public function showPole(int $pole)
    {
        if (!Poles::ready()) return self::notReady();
        $p = Pole::with(['leases', 'permits', 'creator:id,name', 'updater:id,name'])->find($pole);
        if (!$p) return redirect()->route('poles.poles')->with('error', 'Tiang tidak ditemukan.');
        return $this->poleForm($p);
    }

    private function poleForm(Pole $pole)
    {
        return view('features.poles.admin.pole-form', [
            'pole'      => $pole,
            'zones'     => Poles::zoneOptions(),
            'regionals' => Poles::regionalOptions(),
            'odps'      => Poles::odpOptions(),
            'odcs'      => Poles::odcOptions(),
            'canManage' => self::canManage(),
        ]);
    }

    public static function poleRules(): array
    {
        return [
            'code'         => 'required|string|max:60',
            'owner_type'   => 'required|in:' . implode(',', array_keys(Poles::OWNER_TYPES)),
            'owner_name'   => 'nullable|string|max:150',
            'latitude'     => 'nullable|numeric|between:-90,90',
            'longitude'    => 'nullable|numeric|between:-180,180',
            'address'      => 'nullable|string|max:255',
            'zone_id'      => 'nullable|integer',
            'regional_id'  => 'nullable|integer',
            'odp_id'       => 'nullable|integer',
            'odc_id'       => 'nullable|integer',
            'status'       => 'required|in:' . implode(',', array_keys(Poles::POLE_STATUSES)),
            'notes'        => 'nullable|string|max:2000',
            'photo'        => 'nullable|image|max:5120',
            'remove_photo' => 'nullable|boolean',
        ];
    }

    public function storePole(Request $request)
    {
        self::authorizeManage();
        if (!Poles::ready()) return self::notReady();
        $data = $request->validate(self::poleRules());
        $photo = $request->hasFile('photo') ? Poles::storeFile($request->file('photo'), 'foto') : null;
        try {
            $p = Poles::savePole(collect($data)->except(['photo', 'remove_photo'])->all(), null, auth()->user(), $photo);
        } catch (PolesException $e) {
            Poles::deleteFiles([$photo]);
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " tambah tiang #{$p->id} {$p->code}");
        return redirect()->route('poles.poles.show', $p->id)->with('success', "Tiang {$p->code} disimpan.");
    }

    public function updatePole(Request $request, int $pole)
    {
        self::authorizeManage();
        if (!Poles::ready()) return self::notReady();
        $p = Pole::find($pole);
        if (!$p) return redirect()->route('poles.poles')->with('error', 'Tiang tidak ditemukan.');
        $data = $request->validate(self::poleRules());
        $photo = $request->hasFile('photo') ? Poles::storeFile($request->file('photo'), 'foto') : null;
        try {
            Poles::savePole(collect($data)->except(['photo', 'remove_photo'])->all(), $p, auth()->user(), $photo, $request->boolean('remove_photo'));
        } catch (PolesException $e) {
            Poles::deleteFiles([$photo]);
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " ubah tiang #{$p->id}");
        return redirect()->route('poles.poles.show', $p->id)->with('success', "Tiang {$p->code} diperbarui.");
    }

    public function destroyPole(int $pole)
    {
        self::authorizeManage();
        if (!Poles::ready()) return self::notReady();
        $p = Pole::find($pole);
        if (!$p) return back()->with('error', 'Tiang tidak ditemukan.');
        Poles::deletePole($p);
        Log::info('[Poles] user=' . auth()->id() . " hapus tiang #{$pole} {$p->code}");
        return redirect()->route('poles.poles')->with('success', "Tiang {$p->code} dihapus (dilepas dari kontrak sewa & izin).");
    }

    public function importStore(Request $request)
    {
        self::authorizeManage();
        if (!Poles::ready()) return self::notReady();
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120'], ['file.required' => 'Pilih berkas CSV.']);
        try {
            $r = Poles::importCsv($request->file('file')->getRealPath(), auth()->user());
        } catch (PolesException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " impor CSV: baru {$r['created']}, ubah {$r['updated']}, lewati {$r['skipped']}");
        return redirect()->route('poles.poles')
            ->with('success', "Impor selesai: {$r['created']} tiang baru, {$r['updated']} diperbarui, {$r['skipped']} dilewati.")
            ->with('import_errors', $r['errors']);
    }

    public function importTemplate()
    {
        $rows = [
            Poles::CSV_COLUMNS,
            ['TG-0001', 'pln', 'PLN ULP Kota', '-6.2000000', '106.8166667', 'Jl. Merdeka No. 1', 'Zona Pusat', 'active', 'Tiang beton 9 m'],
            ['TG-0002', 'sendiri', '', '-6.2010000', '106.8170000', 'Gg. Melati', '', 'planned', ''],
        ];
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) fputcsv($out, $r);
            fclose($out);
        }, 'templat-impor-tiang.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function map(Request $request)
    {
        if (!Poles::ready()) return self::notReady();
        $filters = $request->only(['status', 'owner_type', 'zone_id']);
        $points = Poles::mapPoints($filters);
        $zones = Poles::zoneOptions();
        return view('features.poles.admin.map', compact('points', 'filters', 'zones'));
    }

    // ── Berkas private ───────────────────────────────────────────────────────
    /** Sajikan foto tiang / bukti bayar / dokumen izin dari disk private (butuh poles.index). */
    public function file(string $kind, int $id)
    {
        if (!Poles::ready()) abort(404);
        $path = match ($kind) {
            'tiang'   => Pole::query()->whereKey($id)->value('photo'),
            'bukti'   => PoleLeasePayment::query()->whereKey($id)->value('proof_path'),
            'dokumen' => PolePermit::query()->whereKey($id)->value('document_path'),
            default   => null,
        };
        return self::serve($path);
    }

    public static function serve(?string $path)
    {
        $disk = Storage::disk(Poles::DISK);
        abort_unless($path && str_starts_with($path, 'poles/') && $disk->exists($path), 404);
        return $disk->response($path, basename($path), ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store']);
    }
}

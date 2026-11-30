<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Admin: izin jaringan — daftar (badge habis / segera habis), CRUD, dokumen ke disk private (diunduh lewat
 * poles.files.show). Permission poles.index (lihat) / poles.index.edit (tulis; dicek ulang di sini).
 */
class PolePermitController extends Controller
{
    public function index(Request $request)
    {
        if (!Poles::ready()) return PoleAdminController::notReady();
        $q = PolePermit::query()->with(['zone:id,name', 'regional:id,name'])->withCount('poles');
        $state = (string) $request->input('state', '');
        $type = (string) $request->input('permit_type', '');
        $today = now()->toDateString();
        $limit = now()->addDays(Poles::remindDays())->toDateString();
        match ($state) {
            'expired'  => $q->where('status', 'active')->whereNotNull('valid_until')->whereDate('valid_until', '<', $today),
            'expiring' => $q->where('status', 'active')->whereNotNull('valid_until')->whereDate('valid_until', '>=', $today)->whereDate('valid_until', '<=', $limit),
            'valid'    => $q->where('status', 'active')->where(fn ($w) => $w->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today)),
            'revoked'  => $q->where('status', 'revoked'),
            default    => null,
        };
        if (array_key_exists($type, Poles::PERMIT_TYPES)) $q->where('permit_type', $type);
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('issuer', 'like', $like)->orWhere('permit_number', 'like', $like));
        }
        $permits = $q->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN valid_until IS NULL THEN 1 ELSE 0 END')->orderBy('valid_until')->orderBy('id')
            ->paginate(30)->withQueryString();
        $canManage = PoleAdminController::canManage();
        return view('features.poles.admin.permits', compact('permits', 'state', 'type', 'canManage'));
    }

    public function create()
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        return $this->form(new PolePermit(['permit_type' => 'tiang', 'scope_type' => 'all', 'status' => 'active']));
    }

    public function edit(int $permit)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $p = PolePermit::with('poles')->find($permit);
        if (!$p) return redirect()->route('poles.permits')->with('error', 'Izin tidak ditemukan.');
        return $this->form($p);
    }

    private function form(PolePermit $permit)
    {
        return view('features.poles.admin.permit-form', [
            'permit'    => $permit,
            'zones'     => Poles::zoneOptions(),
            'regionals' => Poles::regionalOptions(),
            'poleOpts'  => Poles::poleOptions(),
            'selected'  => $permit->exists ? $permit->poles->pluck('id')->map(fn ($v) => (int) $v)->all() : [],
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'permit_type'   => 'required|in:' . implode(',', array_keys(Poles::PERMIT_TYPES)),
            'title'         => 'required|string|max:150',
            'issuer'        => 'required|string|max:150',
            'permit_number' => 'nullable|string|max:120',
            'valid_from'    => 'nullable|date',
            'valid_until'   => 'nullable|date',
            'scope_type'    => 'required|in:' . implode(',', array_keys(Poles::PERMIT_SCOPES)),
            'zone_id'       => 'nullable|integer',
            'regional_id'   => 'nullable|integer',
            'scope_note'    => 'nullable|string|max:255',
            'status'        => 'nullable|in:active,revoked',
            'notes'         => 'nullable|string|max:2000',
            'pole_ids'      => 'nullable|array|max:5000',
            'pole_ids.*'    => 'integer',
            'document'      => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'remove_document' => 'nullable|boolean',
        ]);
    }

    public function store(Request $request)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $data = $this->validated($request);
        $doc = $request->hasFile('document') ? Poles::storeFile($request->file('document'), 'izin') : null;
        try {
            $p = Poles::savePermit(collect($data)->except(['document', 'remove_document'])->all(), null, auth()->user(), $doc);
        } catch (PolesException $e) {
            Poles::deleteFiles([$doc]);
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " buat izin #{$p->id} {$p->title}");
        return redirect()->route('poles.permits')->with('success', "Izin \"{$p->title}\" disimpan.");
    }

    public function update(Request $request, int $permit)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $p = PolePermit::find($permit);
        if (!$p) return redirect()->route('poles.permits')->with('error', 'Izin tidak ditemukan.');
        $data = $this->validated($request);
        $doc = $request->hasFile('document') ? Poles::storeFile($request->file('document'), 'izin') : null;
        try {
            Poles::savePermit(collect($data)->except(['document', 'remove_document'])->all(), $p, auth()->user(), $doc, $request->boolean('remove_document'));
        } catch (PolesException $e) {
            Poles::deleteFiles([$doc]);
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] user=' . auth()->id() . " ubah izin #{$p->id}");
        return redirect()->route('poles.permits')->with('success', "Izin \"{$p->title}\" diperbarui.");
    }

    public function destroy(int $permit)
    {
        PoleAdminController::authorizeManage();
        if (!Poles::ready()) return PoleAdminController::notReady();
        $p = PolePermit::find($permit);
        if (!$p) return back()->with('error', 'Izin tidak ditemukan.');
        Poles::deletePermit($p);
        Log::info('[Poles] user=' . auth()->id() . " hapus izin #{$permit}");
        return redirect()->route('poles.permits')->with('success', "Izin \"{$p->title}\" dihapus.");
    }
}

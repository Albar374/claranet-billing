<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Portal teknisi: "Data Tiang" — cari tiang, tambah tiang baru (kode, pemilik, titik GPS, foto) dan perbarui
 * kondisi tiang di lapangan (status, GPS, foto, alamat, catatan). Tidak bisa menghapus / mengubah kontrak & izin.
 * Middleware portal:teknisi; hanya saat poles_enabled aktif; teknisi mitra (reseller) tidak diberi akses.
 * Aksi tulis juga dipakai modul aplikasi staf (app/AppModules/Poles/TkPoleModule) lewat WebProxy.
 */
class PoleTeknisiController extends Controller
{
    private function unavailable()
    {
        $u = auth()->user();
        if (!Poles::ready()) return redirect()->route('teknisi.dashboard')->with('error', 'Tabel Sewa Tiang & Izin belum ada.');
        if (!Poles::enabled()) return redirect()->route('teknisi.dashboard')->with('error', 'Fitur Data Tiang sedang nonaktif.');
        if ($u && method_exists($u, 'isTeknisiMitra') && $u->isTeknisiMitra()) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Data Tiang hanya untuk teknisi ISP.');
        }
        return null;
    }

    public function index(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        $q = Pole::query()->with('zone:id,name');
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('address', 'like', $like));
        }
        $poles = $q->orderByDesc('updated_at')->orderByDesc('id')->paginate(30)->withQueryString();
        $zones = Poles::zoneOptions();
        return view('features.poles.teknisi.index', compact('poles', 'zones'));
    }

    public function edit(int $pole)
    {
        if ($r = $this->unavailable()) return $r;
        $p = Pole::with('zone:id,name')->find($pole);
        if (!$p) return redirect()->route('teknisi.poles.index')->with('error', 'Tiang tidak ditemukan.');
        return view('features.poles.teknisi.edit', ['pole' => $p]);
    }

    public function store(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        $data = $request->validate([
            'code'       => 'required|string|max:60',
            'owner_type' => 'required|in:' . implode(',', array_keys(Poles::OWNER_TYPES)),
            'owner_name' => 'nullable|string|max:150',
            'latitude'   => 'nullable|numeric|between:-90,90',
            'longitude'  => 'nullable|numeric|between:-180,180',
            'address'    => 'nullable|string|max:255',
            'zone_id'    => 'nullable|integer',
            'status'     => 'nullable|in:' . implode(',', array_keys(Poles::POLE_STATUSES)),
            'notes'      => 'nullable|string|max:2000',
            'photo'      => 'nullable|image|max:5120',
        ]);
        $data['status'] = $data['status'] ?? 'active';
        $data['regional_id'] = null;
        $photo = $request->hasFile('photo') ? Poles::storeFile($request->file('photo'), 'foto') : null;
        try {
            $p = Poles::savePole(collect($data)->except('photo')->all(), null, auth()->user(), $photo);
        } catch (PolesException $e) {
            Poles::deleteFiles([$photo]);
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] teknisi=' . auth()->id() . " tambah tiang #{$p->id} {$p->code}");
        return redirect()->route('teknisi.poles.edit', $p->id)->with('success', "Tiang {$p->code} ditambahkan.");
    }

    public function update(Request $request, int $pole)
    {
        if ($r = $this->unavailable()) return $r;
        $p = Pole::find($pole);
        if (!$p) return redirect()->route('teknisi.poles.index')->with('error', 'Tiang tidak ditemukan.');
        $data = $request->validate([
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'address'   => 'nullable|string|max:255',
            'status'    => 'nullable|in:' . implode(',', array_keys(Poles::POLE_STATUSES)),
            'notes'     => 'nullable|string|max:2000',
            'photo'     => 'nullable|image|max:5120',
        ]);
        // Hanya kolom yang dikirim yang diubah (status kosong = tidak diubah).
        $changes = collect($data)->except('photo')->filter(fn ($v, $k) => $request->has($k))->all();
        if (array_key_exists('status', $changes) && ($changes['status'] === null || $changes['status'] === '')) unset($changes['status']);
        if (array_key_exists('latitude', $changes) xor array_key_exists('longitude', $changes)) {
            return back()->withInput()->with('error', 'Isi latitude dan longitude bersamaan.');
        }
        $photo = $request->hasFile('photo') ? Poles::storeFile($request->file('photo'), 'foto') : null;
        try {
            Poles::savePole($changes, $p, auth()->user(), $photo);
        } catch (PolesException $e) {
            Poles::deleteFiles([$photo]);
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Poles] teknisi=' . auth()->id() . " perbarui tiang #{$p->id}");
        return redirect()->route('teknisi.poles.edit', $p->id)->with('success', "Tiang {$p->code} diperbarui.");
    }

    public function photo(int $pole)
    {
        if ($this->unavailable()) abort(404);
        return PoleAdminController::serve(Pole::query()->whereKey($pole)->value('photo'));
    }
}

<?php
namespace App\Http\Controllers;

use App\Models\Odp;
use App\Models\Odc;
use App\Models\Zone;
use App\Models\Reseller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Http\Controllers\Concerns\ParsesKmlPlacemarks;

class OdpController extends Controller
{
    use CompressesImageUpload;
    use ParsesKmlPlacemarks;

    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 10;

        $q = Odp::with(['odc', 'zone'])->withCount('customers')->orderBy('name');
        if ($s = trim((string) $request->search)) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        if ($request->status === 'aktif')    $q->where('is_active', true);
        if ($request->status === 'nonaktif') $q->where('is_active', false);
        if ($request->odc_id)                $q->where('odc_id', $request->odc_id);

        $odps      = $q->paginate($perPage)->withQueryString();
        $odcs      = Odc::orderBy('name')->get();
        $resellers = Reseller::safeMode()->orderBy('name')->get();
        return view('odps.index', compact('odps', 'odcs', 'resellers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'address'     => 'nullable|string',
            'latitude'    => 'nullable|numeric',
            'longitude'   => 'nullable|numeric',
            'capacity'    => 'nullable|integer|min:1',
            'odc_id'      => 'nullable|exists:odcs,id',
            'zone_id'     => 'nullable|exists:zones,id',
            'reseller_id' => 'nullable|exists:resellers,id',
            'notes'       => 'nullable|string',
            'photo'       => 'nullable|image|max:2048',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['capacity']  = $data['capacity'] ?? 8;

        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odp');
        } else {
            unset($data['photo']);
        }

        Odp::create($data);
        return redirect()->route('odps.index')->with('success', 'ODP berhasil ditambahkan.');
    }

    /**
     * Import ODP dari file KML/KMZ: nama & koordinat diambil langsung dari tiap placemark.
     * capacity default 8, master (odc_id) dikosongkan — diatur admin setelah import.
     * Placemark yang namanya sudah ada (case-insensitive) dilewati agar tak dobel saat re-import.
     */
    public function import(Request $request)
    {
        abort_unless(auth()->user()?->canEditMenu('odps.index'), 403, 'Anda hanya memiliki akses lihat.');

        $request->validate([
            'kml_file' => 'required|file|max:20480|mimes:kml,kmz,xml,zip',
        ]);

        $file = $request->file('kml_file');
        $ext  = strtolower($file->getClientOriginalExtension());

        try {
            $placemarks = $this->parseKmlPlacemarks($this->extractKmlContent($file->getRealPath(), $ext));
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca file: ' . $e->getMessage());
        }
        if (empty($placemarks)) {
            return back()->with('error', 'Tidak ada placemark/pin yang ditemukan dalam file.');
        }

        // Nama ODP yang sudah ada (lowercase) untuk cegah duplikat — HANYA dalam lingkup ISP
        // (reseller_id NULL). ODP milik reseller punya namespace nama sendiri; kalau ikut dicek,
        // ODP reseller yang namanya sama akan MEMBLOKIR/BENTROK dengan import ISP (placemark dilewati).
        $existing = Odp::whereNull('reseller_id')->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip();

        $imported = 0; $skipped = 0; $photos = 0;
        foreach ($placemarks as $pm) {
            $name = trim($pm['name']) !== '' ? trim($pm['name']) : 'ODP tanpa nama';
            $key  = mb_strtolower($name);
            if ($existing->has($key)) { $skipped++; continue; }

            // Ekstrak gambar (foto Google My Maps) & rapikan catatan dari description HTML.
            $imgUrl = $this->extractDescImageUrl($pm['desc'] ?? null);
            $photo  = $imgUrl ? $this->fetchRemoteImageToStorage($imgUrl, 'odp') : null;
            if ($photo) $photos++;
            $notes  = $this->cleanDescText($pm['desc'] ?? null);
            // Unduh gagal → simpan URL gambar di catatan agar tidak hilang.
            if ($imgUrl && !$photo) $notes = trim(($notes ? $notes . "\n" : '') . 'Foto: ' . $imgUrl);

            Odp::create([
                'name'        => $name,
                'latitude'    => $pm['lat'],
                'longitude'   => $pm['lng'],
                'notes'       => $notes ?: null,
                'photo'       => $photo,
                'capacity'    => 8,
                'is_active'   => true,
                'reseller_id' => null, // import via menu ISP = selalu ODP milik ISP
            ]);
            $existing->put($key, true);
            $imported++;
        }

        $msg = "{$imported} ODP berhasil diimpor dari file. Silakan atur jumlah port & master ODC tiap ODP.";
        if ($photos)  $msg .= " {$photos} foto diambil dari file.";
        if ($skipped) $msg .= " {$skipped} dilewati (nama sudah ada).";
        return redirect()->route('odps.index')->with('success', $msg);
    }

    public function update(Request $request, Odp $odp)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'address'     => 'nullable|string',
            'latitude'    => 'nullable|numeric',
            'longitude'   => 'nullable|numeric',
            'capacity'    => 'nullable|integer|min:1',
            'odc_id'      => 'nullable|exists:odcs,id',
            'zone_id'     => 'nullable|exists:zones,id',
            'reseller_id' => 'nullable|exists:resellers,id',
            'notes'       => 'nullable|string',
            'photo'       => 'nullable|image|max:2048',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('photo')) {
            if ($odp->photo) Storage::disk('public')->delete($odp->photo);
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odp');
        } elseif ($request->input('remove_photo') === '1') {
            if ($odp->photo) Storage::disk('public')->delete($odp->photo);
            $data['photo'] = null;
        } else {
            unset($data['photo']);
        }

        $odp->update($data);
        return redirect()->route('odps.index')->with('success', 'ODP berhasil diperbarui.');
    }

    public function destroy(Odp $odp)
    {
        if ($odp->customers()->exists()) {
            return back()->with('error', 'ODP tidak bisa dihapus karena masih memiliki pelanggan.');
        }
        if ($odp->photo) Storage::disk('public')->delete($odp->photo);
        $odp->delete();
        return redirect()->route('odps.index')->with('success', 'ODP dihapus.');
    }

    public function bulkAction(Request $request)
    {
        abort_unless(auth()->user()?->canEditMenu('odps.index'), 403, 'Anda hanya memiliki akses lihat.');

        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');

        switch ($action) {
            case 'delete':
                $skipped = 0;
                foreach (Odp::whereIn('id', $ids)->get() as $odp) {
                    if ($odp->customers()->exists()) { $skipped++; continue; }
                    if ($odp->photo) Storage::disk('public')->delete($odp->photo);
                    $odp->delete();
                }
                $deleted = count($ids) - $skipped;
                $msg = $deleted . ' ODP dihapus.';
                if ($skipped) $msg .= ' ' . $skipped . ' ODP dilewati (masih memiliki pelanggan).';
                return redirect()->route('odps.index')->with('success', $msg);

            case 'disable':
                Odp::whereIn('id', $ids)->update(['is_active' => false]);
                return redirect()->route('odps.index')->with('success', count($ids) . ' ODP dinonaktifkan.');

            case 'enable':
                Odp::whereIn('id', $ids)->update(['is_active' => true]);
                return redirect()->route('odps.index')->with('success', count($ids) . ' ODP diaktifkan.');
        }

        return back()->with('error', 'Aksi tidak valid.');
    }
}

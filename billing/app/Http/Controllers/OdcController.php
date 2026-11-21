<?php
namespace App\Http\Controllers;

use App\Models\Odc;
use App\Models\OltDevice;
use App\Models\Zone;
use App\Models\Reseller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Http\Controllers\Concerns\ParsesKmlPlacemarks;

class OdcController extends Controller
{
    use CompressesImageUpload;
    use ParsesKmlPlacemarks;

    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 10;

        $q = Odc::with(['zone', 'odps', 'oltDevice'])->orderBy('name');
        if ($s = trim((string) $request->search)) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        if ($request->status === 'aktif')    $q->where('is_active', true);
        if ($request->status === 'nonaktif') $q->where('is_active', false);

        $odcs      = $q->paginate($perPage)->withQueryString();
        $olts      = OltDevice::orderBy('name')->get();
        $resellers = Reseller::safeMode()->orderBy('name')->get();
        return view('odcs.index', compact('odcs', 'olts', 'resellers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'          => 'required|string|max:100',
            'address'       => 'nullable|string',
            'latitude'      => 'nullable|numeric',
            'longitude'     => 'nullable|numeric',
            'capacity'      => 'nullable|integer|min:1',
            'zone_id'       => 'nullable|exists:zones,id',
            'olt_device_id' => 'nullable|exists:olt_devices,id',
            'reseller_id'   => 'nullable|exists:resellers,id',
            'notes'         => 'nullable|string',
            'photo'         => 'nullable|image|max:2048',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['capacity']  = $data['capacity'] ?? 8;

        if ($request->hasFile('photo')) {
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odc');
        } else {
            unset($data['photo']);
        }

        Odc::create($data);
        return redirect()->route('odcs.index')->with('success', 'ODC berhasil ditambahkan.');
    }

    /**
     * Import ODC dari file KML/KMZ: nama & koordinat diambil langsung dari tiap placemark.
     * capacity default 8, master (olt_device_id) dikosongkan — diatur admin setelah import.
     * Placemark yang namanya sudah ada (case-insensitive) dilewati agar tak dobel saat re-import.
     */
    public function import(Request $request)
    {
        abort_unless(auth()->user()?->canEditMenu('odcs.index'), 403, 'Anda hanya memiliki akses lihat.');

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

        // Nama ODC yang sudah ada (lowercase) untuk cegah duplikat — HANYA dalam lingkup ISP
        // (reseller_id NULL). ODC milik reseller punya namespace nama sendiri; kalau ikut dicek,
        // ODC reseller yang namanya sama akan MEMBLOKIR/BENTROK dengan import ISP (placemark dilewati).
        $existing = Odc::whereNull('reseller_id')->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip();

        $imported = 0; $skipped = 0; $photos = 0;
        foreach ($placemarks as $pm) {
            $name = trim($pm['name']) !== '' ? trim($pm['name']) : 'ODC tanpa nama';
            $key  = mb_strtolower($name);
            if ($existing->has($key)) { $skipped++; continue; }

            // Ekstrak gambar (foto Google My Maps) & rapikan catatan dari description HTML.
            $imgUrl = $this->extractDescImageUrl($pm['desc'] ?? null);
            $photo  = $imgUrl ? $this->fetchRemoteImageToStorage($imgUrl, 'odc') : null;
            if ($photo) $photos++;
            $notes  = $this->cleanDescText($pm['desc'] ?? null);
            // Unduh gagal → simpan URL gambar di catatan agar tidak hilang.
            if ($imgUrl && !$photo) $notes = trim(($notes ? $notes . "\n" : '') . 'Foto: ' . $imgUrl);

            Odc::create([
                'name'        => $name,
                'latitude'    => $pm['lat'],
                'longitude'   => $pm['lng'],
                'notes'       => $notes ?: null,
                'photo'       => $photo,
                'capacity'    => 8,
                'is_active'   => true,
                'reseller_id' => null, // import via menu ISP = selalu ODC milik ISP
            ]);
            $existing->put($key, true);
            $imported++;
        }

        $msg = "{$imported} ODC berhasil diimpor dari file. Silakan atur jumlah port & master OLT tiap ODC.";
        if ($photos)  $msg .= " {$photos} foto diambil dari file.";
        if ($skipped) $msg .= " {$skipped} dilewati (nama sudah ada).";
        return redirect()->route('odcs.index')->with('success', $msg);
    }

    public function update(Request $request, Odc $odc)
    {
        $data = $request->validate([
            'name'          => 'required|string|max:100',
            'address'       => 'nullable|string',
            'latitude'      => 'nullable|numeric',
            'longitude'     => 'nullable|numeric',
            'capacity'      => 'nullable|integer|min:1',
            'zone_id'       => 'nullable|exists:zones,id',
            'olt_device_id' => 'nullable|exists:olt_devices,id',
            'reseller_id'   => 'nullable|exists:resellers,id',
            'notes'         => 'nullable|string',
            'photo'         => 'nullable|image|max:2048',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('photo')) {
            if ($odc->photo) Storage::disk('public')->delete($odc->photo);
            $data['photo'] = $this->storeUpload($request->file('photo'), 'odc');
        } elseif ($request->input('remove_photo') === '1') {
            if ($odc->photo) Storage::disk('public')->delete($odc->photo);
            $data['photo'] = null;
        } else {
            unset($data['photo']);
        }

        $odc->update($data);
        return redirect()->route('odcs.index')->with('success', 'ODC berhasil diperbarui.');
    }

    public function destroy(Odc $odc)
    {
        if ($odc->odps()->exists()) {
            return back()->with('error', 'ODC tidak bisa dihapus karena masih memiliki ODP.');
        }
        if ($odc->photo) Storage::disk('public')->delete($odc->photo);
        $odc->delete();
        return redirect()->route('odcs.index')->with('success', 'ODC dihapus.');
    }

    public function bulkAction(Request $request)
    {
        abort_unless(auth()->user()?->canEditMenu('odcs.index'), 403, 'Anda hanya memiliki akses lihat.');

        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');

        switch ($action) {
            case 'delete':
                $skipped = 0;
                foreach (Odc::whereIn('id', $ids)->get() as $odc) {
                    if ($odc->odps()->exists()) { $skipped++; continue; }
                    if ($odc->photo) Storage::disk('public')->delete($odc->photo);
                    $odc->delete();
                }
                $deleted = count($ids) - $skipped;
                $msg = $deleted . ' ODC dihapus.';
                if ($skipped) $msg .= ' ' . $skipped . ' ODC dilewati (masih memiliki ODP).';
                return redirect()->route('odcs.index')->with('success', $msg);

            case 'disable':
                Odc::whereIn('id', $ids)->update(['is_active' => false]);
                return redirect()->route('odcs.index')->with('success', count($ids) . ' ODC dinonaktifkan.');

            case 'enable':
                Odc::whereIn('id', $ids)->update(['is_active' => true]);
                return redirect()->route('odcs.index')->with('success', count($ids) . ' ODC diaktifkan.');
        }

        return back()->with('error', 'Aksi tidak valid.');
    }
}

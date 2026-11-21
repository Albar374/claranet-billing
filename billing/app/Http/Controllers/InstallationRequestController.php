<?php
namespace App\Http\Controllers;

use App\Models\InstallationRequest;
use App\Models\Odp;
use App\Models\Package;
use Illuminate\Http\Request;

class InstallationRequestController extends Controller
{
    /** Public: generate captcha baru dan simpan di session */
    public function captchaMath()
    {
        $a = rand(1, 20);
        $b = rand(1, 20);
        session(['req_captcha_a' => $a, 'req_captcha_b' => $b]);
        return response()->json(['a' => $a, 'b' => $b]);
    }

    /** Public: simpan request dari landing page */
    public function store(Request $request)
    {
        // Validasi math captcha
        $capA   = (int) session('req_captcha_a', 0);
        $capB   = (int) session('req_captcha_b', 0);
        $answer = (int) $request->input('captcha_answer', -1);

        // Selalu regenerasi setelah percobaan untuk mencegah reuse
        $newA = rand(1, 20); $newB = rand(1, 20);
        session(['req_captcha_a' => $newA, 'req_captcha_b' => $newB]);

        if (!$capA && !$capB) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi captcha tidak valid. Muat ulang halaman.',
                'captcha' => ['a' => $newA, 'b' => $newB],
            ], 422);
        }

        if ($answer !== $capA + $capB) {
            return response()->json([
                'success' => false,
                'message' => 'Jawaban verifikasi salah. Coba lagi.',
                'captcha' => ['a' => $newA, 'b' => $newB],
            ], 422);
        }

        $data = $request->validate([
            'name'          => 'required|string|max:150',
            'address'       => 'required|string|max:500',
            'whatsapp'      => 'required|string|max:20',
            'nik'           => 'required|string|max:20|regex:/^[0-9]{6,20}$/',
            'email'         => 'required|email|max:150',
            'maps_pin'      => 'nullable|string|max:500',
            'package_id'    => 'nullable|exists:packages,id',
            'notes'         => 'nullable|string|max:500',
            'id_card_photo' => 'nullable|image|max:5120',
            'house_photo'   => 'nullable|image|max:5120',
        ], [
            'nik.regex'              => 'NIK harus berupa angka, panjang 6–20 digit.',
        ]);

        if ($request->hasFile('id_card_photo')) {
            $data['id_card_photo'] = $request->file('id_card_photo')
                ->store('installation-requests/ktp', 'public');
        }
        if ($request->hasFile('house_photo')) {
            $data['house_photo'] = $request->file('house_photo')
                ->store('installation-requests/rumah', 'public');
        }

        InstallationRequest::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Request berhasil dikirim! Tim kami akan segera menghubungi Anda.',
            'captcha' => ['a' => $newA, 'b' => $newB],
        ]);
    }

    /**
     * Admin polling: request pemasangan PENDING terbaru + jumlah pending.
     * Dipakai poller di portal admin untuk memunculkan modal "request baru".
     */
    public function latestNotif()
    {
        $latest = InstallationRequest::where('status', 'pending')->latest('id')->first();
        if (!$latest) {
            return response()->json(['id' => null, 'pending_count' => 0]);
        }
        return response()->json([
            'id'            => $latest->id,
            'name'          => $latest->name,
            'address'       => $latest->address,
            'whatsapp'      => $latest->whatsapp,
            'created_human' => $latest->created_at->diffForHumans(),
            'url'           => route('installation-requests.show', $latest),
            'pending_count' => InstallationRequest::where('status', 'pending')->count(),
        ]);
    }

    /** Admin: detail satu request */
    public function show(InstallationRequest $installationRequest)
    {
        $installationRequest->load(['package', 'creator']);
        return view('installation-requests.show', compact('installationRequest'));
    }

    /** Admin: 5 ODP terdekat dari koordinat request (JSON) */
    public function nearestOdp(InstallationRequest $installationRequest)
    {
        if (!$installationRequest->maps_pin) {
            return response()->json(['error' => 'Koordinat tidak tersedia untuk request ini.'], 422);
        }
        [$lat, $lng] = array_pad(explode(',', $installationRequest->maps_pin, 2), 2, null);
        if (!is_numeric(trim((string) $lat)) || !is_numeric(trim((string) $lng))) {
            return response()->json(['error' => 'Koordinat tidak valid.'], 422);
        }
        $lat = (float) trim($lat);
        $lng = (float) trim($lng);

        $odps = Odp::selectRaw('
                odps.id, odps.name, odps.address, odps.capacity, odps.latitude, odps.longitude, odps.is_active,
                ROUND(6371 * acos(
                    cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) +
                    sin(radians(?)) * sin(radians(latitude))
                ), 2) as distance', [$lat, $lng, $lat])
            ->withCount('customers')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('is_active', true)
            ->orderBy('distance')
            ->limit(5)
            ->get();

        return response()->json($odps);
    }

    /** Admin: daftar semua request */
    public function index(Request $request)
    {
        $query = InstallationRequest::with(['package', 'creator'])->latest();

        if ($search = $request->search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                  ->orWhere('whatsapp', 'like', "%$search%")
                  ->orWhere('address', 'like', "%$search%");
            });
        }

        if ($status = $request->status) {
            $query->where('status', $status);
        } else {
            // Default: sembunyikan request yang sudah diproses/terpasang (status=processed).
            // Masih bisa dilihat bila admin memilih filter status "Diproses" secara eksplisit.
            $query->where('status', '!=', 'processed');
        }

        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 20;
        $requests = $query->paginate($perPage)->withQueryString();

        return view('installation-requests.index', compact('requests'));
    }

    /** Admin: update status */
    public function updateStatus(Request $request, InstallationRequest $installationRequest)
    {
        $request->validate(['status' => 'required|in:pending,processed,rejected']);
        $installationRequest->update(['status' => $request->status]);

        return back()->with('success', 'Status diperbarui.');
    }

    /** Admin: hapus */
    public function destroy(InstallationRequest $installationRequest)
    {
        $installationRequest->delete();
        return back()->with('success', 'Request dihapus.');
    }

    /** Admin: hapus massal request terpilih. */
    public function bulkDestroy(Request $request)
    {
        $ids = array_filter((array) $request->input('ids', []), 'is_numeric');
        if (empty($ids)) return back()->with('error', 'Tidak ada request dipilih.');

        $count = InstallationRequest::whereIn('id', $ids)->delete();
        return back()->with('success', "{$count} request pemasangan dihapus.");
    }

    /**
     * Admin: convert installation_request → prospect_customer dengan status='on_hold'.
     * Tombol "Pending" di tabel Request Pemasangan akan memindahkan data ke
     * tabel Pelanggan Pending untuk follow-up nanti.
     */
    public function toPending(Request $request, InstallationRequest $installationRequest)
    {
        $data = $request->validate([
            'notes'   => 'nullable|string|max:500',
            // Perusahaan tujuan calon pelanggan: 'a' (mysql) atau 'b' (mysql_b).
            'company' => 'required|in:a,b',
        ], [
            'company.required' => 'Pilih perusahaan tujuan (A atau B) terlebih dahulu.',
        ]);

        $company    = $data['company'];
        $targetConn = $company === 'b' ? 'mysql_b' : 'mysql';

        // Gabungkan catatan lama + catatan baru dari popup
        $notes = $installationRequest->notes ?? '';
        if ($request->filled('notes')) {
            $notes = $notes
                ? $notes . "\n\n[Admin] " . $request->input('notes')
                : '[Admin] ' . $request->input('notes');
        }

        // FK-safe: package_id & user id yang direferensikan harus ADA di DB tujuan
        // (paket & sebagian user berbeda antar-DB) — kalau tidak, kosongkan (nullOnDelete).
        $packageId = $installationRequest->package_id;
        if ($packageId && ! Package::on($targetConn)->whereKey($packageId)->exists()) {
            $packageId = null;
        }
        $salesId = $installationRequest->created_by;
        if ($salesId && ! \App\Models\User::on($targetConn)->whereKey($salesId)->exists()) {
            $salesId = null;
        }
        $createdBy = auth()->id();
        if ($createdBy && ! \App\Models\User::on($targetConn)->whereKey($createdBy)->exists()) {
            $createdBy = null;
        }

        // Buat prospect dari data installation_request DI DB perusahaan tujuan.
        $prospect = \App\Models\ProspectCustomer::on($targetConn)->create([
            'name'           => $installationRequest->name,
            'whatsapp'       => $installationRequest->whatsapp,
            'email'          => $installationRequest->email,
            'id_card'        => $installationRequest->nik,
            'id_card_photo'  => $installationRequest->id_card_photo,
            'house_photo'    => $installationRequest->house_photo,
            'address'        => $installationRequest->address,
            'package_id'     => $packageId,
            'notes'          => $notes ?: null,
            'status'         => 'on_hold',
            'sales_id'       => $salesId,
            'created_by'     => $createdBy,
        ]);

        // Parse maps_pin (CSV "lat,lng") → set latitude/longitude di prospect
        if ($installationRequest->maps_pin) {
            [$lat, $lng] = array_pad(explode(',', $installationRequest->maps_pin, 2), 2, null);
            if (is_numeric(trim((string) $lat)) && is_numeric(trim((string) $lng))) {
                $prospect->update([
                    'latitude'  => (float) trim($lat),
                    'longitude' => (float) trim($lng),
                ]);
            }
        }

        // Tandai installation_request sebagai sudah diproses + catat perusahaan tujuan
        // & id prospect (untuk menampilkan status proses nyata di portal sales).
        $installationRequest->update([
            'status'           => 'processed',
            'assigned_company' => $company,
            'prospect_id'      => $prospect->id,
        ]);

        $label = $company === 'b' ? 'Perusahaan B' : 'Perusahaan A';
        return redirect()->route('installation-requests.index')
            ->with('success', "Request {$installationRequest->name} dipindahkan ke Pelanggan Pending ({$label}).");
    }
}

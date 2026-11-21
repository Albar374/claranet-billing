<?php
namespace App\Http\Controllers;

use App\Models\SystemLog;
use Illuminate\Http\Request;

/**
 * Log Tracking — aktivitas & LOKASI per user (admin, reseller, pelanggan).
 *
 * Membaca tabel system_logs (diisi ActivityLogger: login/logout, perubahan data,
 * dll) yang kini menyertakan kolom `location` (geolokasi dari IP). Halaman ini
 * fokus "per user": ringkasan tiap user (login terakhir, lokasi, jumlah aktivitas)
 * + tabel log detail dengan filter.
 *
 * Catatan multi-company: system_logs ditulis ke DB aktif → halaman menampilkan
 * log perusahaan yang sedang aktif (lihat memori project-multi-company).
 */
class TrackingController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [25, 50, 100, 200]) ? (int) $request->per_page : 50;

        $search = trim((string) $request->input('q', ''));
        $role   = $request->input('role');
        $type   = $request->input('type');
        $from   = $request->input('from');
        $to     = $request->input('to');

        $applyFilters = function ($q) use ($search, $role, $type, $from, $to) {
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('user_name',  'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('location',  'like', "%{$search}%")
                      ->orWhere('ip_address', 'like', "%{$search}%");
                });
            }
            if ($role) $q->where('user_role', $role);
            if ($type) $q->where('type', $type);
            if ($from) $q->whereDate('created_at', '>=', $from);
            if ($to)   $q->whereDate('created_at', '<=', $to);
            return $q;
        };

        // --- Tabel log detail (paginated) ---
        $logs = $applyFilters(SystemLog::query())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();

        // --- Ringkasan per user (maks 100 user teraktif, hormati filter) ---
        $summary = $applyFilters(SystemLog::query())
            ->selectRaw("user_name, user_role,
                MAX(created_at) as last_activity,
                MAX(CASE WHEN type = 'login' THEN created_at END) as last_login,
                COUNT(*) as activity_count")
            ->groupBy('user_name', 'user_role')
            ->orderByDesc('last_activity')
            ->limit(100)
            ->get();

        // Lokasi/IP login terakhir tiap user (MAX(id) = baris login terbaru) — 1 query.
        $latestLoginIds = SystemLog::where('type', 'login')
            ->selectRaw('MAX(id) as id')
            ->groupBy('user_name', 'user_role')
            ->pluck('id');
        $loginRows = SystemLog::whereIn('id', $latestLoginIds)
            ->get(['user_name', 'user_role', 'location', 'ip_address'])
            ->keyBy(fn ($r) => $r->user_name . '|' . $r->user_role);

        // Koordinat GPS terakhir tiap user (baris apa pun yang punya latitude).
        $latestGeoIds = SystemLog::whereNotNull('latitude')
            ->selectRaw('MAX(id) as id')
            ->groupBy('user_name', 'user_role')
            ->pluck('id');
        $geoRows = SystemLog::whereIn('id', $latestGeoIds)
            ->get(['user_name', 'user_role', 'location', 'latitude', 'longitude'])
            ->keyBy(fn ($r) => $r->user_name . '|' . $r->user_role);

        foreach ($summary as $row) {
            $key = $row->user_name . '|' . $row->user_role;
            $gps = $geoRows[$key] ?? null;
            // Utamakan lokasi GPS (presisi); fallback ke lokasi login (dari IP).
            $row->last_location = $gps?->location ?? ($loginRows[$key]->location ?? null);
            $row->last_ip       = $loginRows[$key]->ip_address ?? null;
            $row->last_lat      = $gps?->latitude;
            $row->last_lng      = $gps?->longitude;
        }

        // Dropdown filter role & type
        $roles = SystemLog::query()->whereNotNull('user_role')->select('user_role')->distinct()->orderBy('user_role')->pluck('user_role');
        $types = SystemLog::query()->select('type')->distinct()->orderBy('type')->pluck('type');

        $stats = [
            'logins_today' => SystemLog::where('type', 'login')->whereDate('created_at', today())->count(),
            'active_users' => SystemLog::whereDate('created_at', today())->distinct()->count('user_name'),
            'changes_today'=> SystemLog::where('type', 'model_changed')->whereDate('created_at', today())->count(),
            'total'        => SystemLog::count(),
        ];

        return view('tracking.index', compact('logs', 'summary', 'roles', 'types', 'stats', 'search', 'role', 'type', 'from', 'to', 'perPage'));
    }

    public function show(SystemLog $log)
    {
        return view('tracking.show', compact('log'));
    }

    /**
     * Terima koordinat GPS dari browser (navigator.geolocation) dan catat sebagai
     * log 'geo' untuk pelaku saat ini — admin/reseller/teknisi (Auth web) ATAU
     * pelanggan (session portal). Reverse-geocode → nama tempat (fail-safe).
     * Dipanggil 1×/sesi oleh partial geo-tracker. Tak butuh permission (self-report).
     */
    public function recordGeo(Request $request)
    {
        $data = $request->validate([
            'latitude'  => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);
        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];

        // Tentukan pelaku.
        $opts = [
            'latitude'  => $lat,
            'longitude' => $lng,
            'location'  => \App\Services\GeoLocationService::reverseLookup($lat, $lng),
        ];

        if ($user = \Illuminate\Support\Facades\Auth::user()) {
            $opts['subject_type'] = get_class($user);
            $opts['subject_id']   = $user->getKey();
            $opts['user_name']    = $user->name;
            // user_role & user_id diisi otomatis oleh ActivityLogger dari Auth.
        } elseif ($cid = session('customer_portal_id')) {
            $customer = \App\Models\Customer::find($cid);
            if (!$customer) return response()->json(['ok' => false], 204);
            $opts['subject_type'] = \App\Models\Customer::class;
            $opts['subject_id']   = $customer->id;
            $opts['user_name']    = $customer->name;
            $opts['user_role']    = 'Pelanggan';
        } else {
            return response()->json(['ok' => false], 204); // tak ada pelaku → abaikan
        }

        \App\Services\ActivityLogger::log('geo', 'location', 'Lokasi GPS diperbarui', $opts);

        return response()->json(['ok' => true, 'location' => $opts['location']]);
    }
}

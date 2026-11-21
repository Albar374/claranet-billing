<?php
namespace App\Http\Controllers;

use App\Models\CustomerFcmToken;
use Illuminate\Http\Request;

class CustomerAndroidController extends Controller
{
    public function index(Request $request)
    {
        $q = CustomerFcmToken::with('customer:id,name,customer_id,whatsapp')
            ->orderByDesc('last_used_at');

        if ($search = $request->search) {
            $q->whereHas('customer', fn($c) =>
                $c->where('name', 'like', "%$search%")
                  ->orWhere('customer_id', 'like', "%$search%")
                  ->orWhere('whatsapp', 'like', "%$search%")
            )->orWhere('ip_address', 'like', "%$search%")
             ->orWhere('device_name', 'like', "%$search%");
        }

        if ($version = $request->version) {
            $q->where('app_version', $version);
        }

        if ($platform = $request->platform) {
            $q->where('platform', $platform);
        }

        $devices = $q->paginate(25)->withQueryString();

        $stats = [
            'total'        => CustomerFcmToken::count(),
            'active_30d'   => CustomerFcmToken::where('last_used_at', '>=', now()->subDays(30))->count(),
            'with_location'=> CustomerFcmToken::whereNotNull('latitude')->count(),
            'versions'     => CustomerFcmToken::select('app_version')
                                ->whereNotNull('app_version')
                                ->groupBy('app_version')
                                ->orderByDesc('app_version')
                                ->pluck('app_version'),
        ];

        return view('customer-android.index', compact('devices', 'stats'));
    }
}

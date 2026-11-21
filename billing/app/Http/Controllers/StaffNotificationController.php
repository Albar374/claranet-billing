<?php
namespace App\Http\Controllers;

use App\Models\StaffNotification;

class StaffNotificationController extends Controller
{
    public function api()
    {
        $userId = auth()->id();
        $sr     = safe_reseller_ids();
        $items  = StaffNotification::where('user_id', $userId)
            ->when($sr !== null, fn($q) => $q->where(fn($q) =>
                $q->whereNull('reseller_id')->orWhereIn('reseller_id', $sr)
            ))
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id','type','title','body','url','read_at','created_at']);

        return response()->json([
            'unread' => $items->whereNull('read_at')->count(),
            'items'  => $items,
        ]);
    }

    public function read(int $id)
    {
        StaffNotification::where('id', $id)->where('user_id', auth()->id())
            ->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function readAll()
    {
        StaffNotification::where('user_id', auth()->id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    /**
     * Halaman riwayat notifikasi (semua, paginated).
     * Otomatis pilih layout berdasarkan role user.
     */
    public function history(\Illuminate\Http\Request $request)
    {
        $userId = auth()->id();
        $user   = auth()->user();

        $sr = safe_reseller_ids();
        $q = StaffNotification::where('user_id', $userId)
            ->when($sr !== null, fn($q) => $q->where(fn($q) =>
                $q->whereNull('reseller_id')->orWhereIn('reseller_id', $sr)
            ))
            ->latest();
        if ($filter = $request->input('filter')) {
            if ($filter === 'unread') $q->whereNull('read_at');
            if ($filter === 'read')   $q->whereNotNull('read_at');
        }
        if ($type = $request->input('type')) $q->where('type', $type);

        $notifications = $q->paginate(20)->withQueryString();
        $unreadCount   = StaffNotification::where('user_id', $userId)
            ->when($sr !== null, fn($q) => $q->where(fn($q) =>
                $q->whereNull('reseller_id')->orWhereIn('reseller_id', $sr)
            ))
            ->whereNull('read_at')->count();

        // Pilih layout: reseller / staff-portal / app (admin)
        $layout = 'layouts.app';
        $roleNames = $user->roles->pluck('name')->toArray();
        if (in_array('Reseller', $roleNames, true) && !array_intersect($roleNames, ['Developer', 'Administrator', 'super-admin', 'superadmin'])) {
            $layout = 'layouts.reseller-portal';
        } elseif ($user->hasRoleInsensitive(['Teknisi', 'Gudang']) && !array_intersect($roleNames, ['Developer', 'Administrator', 'super-admin', 'superadmin'])) {
            $layout = 'layouts.staff-portal';
        }

        return view('notifications.history', compact('notifications', 'unreadCount', 'layout'));
    }

    public function markReadAndRedirect(int $id)
    {
        $notif = StaffNotification::where('id', $id)->where('user_id', auth()->id())->first();
        if (!$notif) abort(404);
        $notif->update(['read_at' => now()]);
        return $notif->url ? redirect($notif->url) : back();
    }
}

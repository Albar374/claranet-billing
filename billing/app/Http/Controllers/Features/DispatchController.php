<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Ticket;
use App\Support\Features\Dispatch\SmartDispatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * SMART DISPATCH — aksi teknisi "Berangkat" / "Tiba di lokasi" (portal teknisi) dan pengaturan
 * dispatch (admin, permission tickets.index.edit via menu.access). Penugasan teknisi dari kotak
 * "Saran Teknisi" memakai route penugasan yang SUDAH ADA (tickets.update / installation-tickets.technicians).
 */
class DispatchController extends Controller
{
    /** Teknisi wajib ditugaskan; teknisi mitra hanya tiket reseller-nya (sama dgn TeknisiPortalController). */
    private function authorizeTech(Ticket $ticket): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        $assigned = SmartDispatch::assignedIds($ticket);
        abort_unless(in_array((int) $user->id, $assigned, true), 403);
        $rid = method_exists($user, 'resellerIdAsTeknisi') ? $user->resellerIdAsTeknisi() : null;
        if ($rid !== null) {
            abort_if((int) $ticket->reseller_id !== (int) $rid, 403, 'Tiket ini bukan milik mitra Anda.');
        }
    }

    private function guard(Ticket $ticket)
    {
        if (!SmartDispatch::enabled()) return back()->with('error', 'Fitur status perjalanan teknisi nonaktif.');
        if (!SmartDispatch::ready(SmartDispatch::connOf($ticket))) {
            return back()->with('error', 'Tabel status teknisi belum ada. Jalankan php artisan migrate.');
        }
        if (in_array($ticket->status, ['resolved', 'closed'], true) || $ticket->closed_at) {
            return back()->with('error', 'Tiket sudah selesai.');
        }
        return null;
    }

    private function coords(Request $request): array
    {
        $lat = $request->input('lat');
        $lng = $request->input('lng');
        return [is_numeric($lat) ? (float) $lat : null, is_numeric($lng) ? (float) $lng : null];
    }

    public function onTheWay(Request $request, Ticket $ticket)
    {
        $this->authorizeTech($ticket);
        if ($r = $this->guard($ticket)) return $r;
        $data = $request->validate([
            'eta_minutes' => 'nullable|integer|min:1|max:1440',
            'lat'         => 'nullable|numeric|between:-90,90',
            'lng'         => 'nullable|numeric|between:-180,180',
        ]);
        [$lat, $lng] = $this->coords($request);
        $row = SmartDispatch::record($ticket, Auth::user(), 'on_the_way',
            isset($data['eta_minutes']) ? (int) $data['eta_minutes'] : null, $lat, $lng);

        $msg = $row ? "Status: berangkat menuju lokasi (ETA ±{$row['eta_minutes']} menit)." : 'Gagal mencatat status.';
        if ($row && SmartDispatch::notifyCustomerEnabled()) $msg .= ' Pelanggan sudah diberi tahu.';
        return $request->expectsJson()
            ? response()->json(['success' => (bool) $row, 'message' => $msg, 'eta_minutes' => $row['eta_minutes'] ?? null])
            : back()->with($row ? 'success' : 'error', $msg);
    }

    public function arrived(Request $request, Ticket $ticket)
    {
        $this->authorizeTech($ticket);
        if ($r = $this->guard($ticket)) return $r;
        $request->validate([
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ]);
        [$lat, $lng] = $this->coords($request);
        $row = SmartDispatch::record($ticket, Auth::user(), 'arrived', null, $lat, $lng);

        $msg = $row ? 'Status: tiba di lokasi.' : 'Gagal mencatat status.';
        return $request->expectsJson()
            ? response()->json(['success' => (bool) $row, 'message' => $msg])
            : back()->with($row ? 'success' : 'error', $msg);
    }

    /** Pengaturan Smart Dispatch (admin, dari kotak Saran Teknisi). */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'dispatch_enabled'         => 'nullable|boolean',
            'dispatch_auto_assign'     => 'nullable|boolean',
            'dispatch_notify_customer' => 'nullable|boolean',
            'dispatch_speed_kmh'       => 'nullable|integer|min:5|max:120',
            'dispatch_load_weight_km'  => 'nullable|numeric|min:0|max:100',
        ]);
        foreach (['dispatch_enabled', 'dispatch_auto_assign', 'dispatch_notify_customer'] as $k) {
            Setting::set($k, $request->boolean($k) ? '1' : '0', '', 'boolean', 'dispatch');
        }
        if (isset($data['dispatch_speed_kmh'])) Setting::set('dispatch_speed_kmh', (string) (int) $data['dispatch_speed_kmh'], '', 'text', 'dispatch');
        if (isset($data['dispatch_load_weight_km'])) Setting::set('dispatch_load_weight_km', (string) (float) $data['dispatch_load_weight_km'], '', 'text', 'dispatch');
        return back()->with('success', 'Pengaturan Smart Dispatch disimpan.');
    }
}

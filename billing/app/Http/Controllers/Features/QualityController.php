<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\QualityAlert;
use App\Support\Features\Quality\ConnectionQuality;
use Illuminate\Http\Request;

/** Halaman admin "Kualitas Koneksi" (MONITORING). Permission: quality.index (+ .edit untuk aksi). */
class QualityController extends Controller
{
    private const MENU = 'quality.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        $ready = ConnectionQuality::ready();
        $status = in_array($request->input('status'), array_keys(QualityAlert::STATUSES), true) ? $request->input('status') : 'open';

        $alerts = null;
        $counts = [];
        if ($ready) {
            $alerts = QualityAlert::query()->where('status', $status)
                ->with(['customer:id,name,customer_id,pppoe_username', 'ticket:id,ticket_number,status'])
                ->latest('id')->paginate(20)->withQueryString();
            $counts = QualityAlert::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->all();
        }

        return view('features.quality.index', [
            'ready'     => $ready,
            'enabled'   => ConnectionQuality::enabled(),
            'available' => ConnectionQuality::source()->available(),
            'alerts'    => $alerts,
            'counts'    => $counts,
            'status'    => $status,
            'worst'     => ConnectionQuality::worst(15),
            'settings'  => ConnectionQuality::settings(),
            'canEdit'   => $this->canEdit(),
        ]);
    }

    public function ticket(QualityAlert $alert)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        if ($alert->ticket_id) {
            return back()->with('error', 'Tiket untuk peringatan ini sudah dibuat.');
        }
        try {
            $t = ConnectionQuality::createTicket($alert, auth()->id(), false);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Gagal membuat tiket: ' . $e->getMessage());
        }
        return back()->with('success', "Tiket gangguan {$t->ticket_number} berhasil dibuat.");
    }

    public function dismiss(QualityAlert $alert)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        ConnectionQuality::dismiss($alert, auth()->id());
        return back()->with('success', 'Peringatan diabaikan.');
    }

    public function scan()
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $r = ConnectionQuality::scan();
        if ($r['unavailable']) return back()->with('error', 'Sumber data RADIUS tidak tersedia.');
        return back()->with('success', sprintf('Pindai selesai: %d peringatan flapping, %d offline lama, %d tiket otomatis.',
            $r['flapping'], $r['long_offline'], $r['tickets']));
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'quality_enabled'            => 'nullable|boolean',
            'quality_flap_threshold'     => 'required|integer|min:2|max:100',
            'quality_flap_window_hours'  => 'required|integer|min:1|max:72',
            'quality_auto_ticket'        => 'nullable|boolean',
            'quality_notify_customer'    => 'nullable|boolean',
            'quality_long_offline_hours' => 'required|integer|min:0|max:720',
        ]);
        ConnectionQuality::saveSettings($data);
        return back()->with('success', 'Pengaturan Kualitas Koneksi disimpan.');
    }
}

<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\IotAlert;
use App\Models\IotRule;
use App\Support\Features\Iot\Rules\IotRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * MODUL PERANGKAT IoT — halaman "Peringatan" (/iot/peringatan): daftar + filter, tandai ditangani,
 * selesaikan manual, ekspor Excel (iot.alerts.export → GuardNominalExport, throttle). Permission iot.index;
 * tindakan tulis wajib iot.index.edit (dicek di sini). Data per perusahaan (koneksi aktif).
 */
class IotAlertController extends Controller
{
    public const EXPORT_CAP = 50000;

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(IotRules::PERMISSION);
    }

    private function filtered(Request $request): Builder
    {
        $q = IotAlert::query()->with('rule:id,name');
        $status = $request->input('status', 'active');
        if ($status === 'active') {
            $q->whereIn('status', ['open', 'acknowledged']);
        } elseif (array_key_exists((string) $status, IotRules::STATUSES)) {
            $q->where('status', $status);
        }
        if (array_key_exists((string) $request->input('severity'), IotRules::SEVERITIES)) $q->where('severity', $request->input('severity'));
        if ($request->filled('rule_id')) $q->where('rule_id', (int) $request->input('rule_id'));
        if ($request->filled('device_id')) $q->where('device_id', (int) $request->input('device_id'));
        if ($request->filled('from')) {
            try { $q->where('started_at', '>=', \Carbon\Carbon::parse($request->input('from'))->startOfDay()); } catch (\Throwable) {}
        }
        if ($request->filled('to')) {
            try { $q->where('started_at', '<=', \Carbon\Carbon::parse($request->input('to'))->endOfDay()); } catch (\Throwable) {}
        }
        if ($term = trim((string) $request->input('q'))) {
            $like = '%' . addcslashes($term, '%_\\') . '%';
            $ids = DB::table('iot_devices')->where('name', 'like', $like)->limit(500)->pluck('id');
            $q->where(fn ($w) => $w->whereIn('device_id', $ids)->orWhere('message', 'like', $like));
        }
        return $q->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'acknowledged' THEN 1 ELSE 2 END")->orderByDesc('started_at')->orderByDesc('id');
    }

    /** id => baris perangkat (nama, lokasi). */
    private function devices(iterable $alerts): array
    {
        $ids = collect($alerts)->pluck('device_id')->unique()->values()->all();
        if (!$ids) return [];
        return DB::table('iot_devices')->whereIn('id', $ids)->get()->keyBy('id')->all();
    }

    public function index(Request $request)
    {
        $ready = IotRules::ready();
        $alerts = $ready ? $this->filtered($request)->paginate(25)->withQueryString() : null;
        $summary = $ready ? [
            'open'         => IotAlert::where('status', 'open')->count(),
            'acknowledged' => IotAlert::where('status', 'acknowledged')->count(),
            'critical'     => IotAlert::whereIn('status', ['open', 'acknowledged'])->where('severity', 'critical')->count(),
            'today'        => IotAlert::where('started_at', '>=', now()->startOfDay())->count(),
        ] : [];
        return view('features.iot-rules.alerts', [
            'enabled' => IotRules::enabled(),
            'ready'   => $ready,
            'alerts'  => $alerts,
            'devices' => $alerts ? $this->devices($alerts->items()) : [],
            'rules'   => $ready ? IotRule::orderBy('name')->pluck('name', 'id') : collect(),
            'summary' => $summary,
            'canEdit' => $this->canEdit(),
            'filters' => $request->only(['status', 'severity', 'rule_id', 'device_id', 'from', 'to', 'q']) + ['status' => 'active'],
        ]);
    }

    public function acknowledge(int $alert)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $a = IotAlert::findOrFail($alert);
        if ($a->status === 'open') {
            $a->forceFill(['status' => 'acknowledged', 'acknowledged_by' => auth()->id(), 'acknowledged_at' => now()])->save();
        }
        return back()->with('success', 'Peringatan ditandai sedang ditangani.');
    }

    public function resolve(int $alert)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $a = IotAlert::findOrFail($alert);
        if ($a->status !== 'resolved') {
            // Selesai manual: tanpa pesan "pulih" (kondisi belum tentu normal).
            IotRules::resolve(DB::getDefaultConnection(), $a, now(), false);
        }
        return back()->with('success', 'Peringatan diselesaikan.');
    }

    public function export(Request $request)
    {
        abort_unless(IotRules::ready(), 404);
        @set_time_limit(300);
        $conn = DB::getDefaultConnection();
        $alerts = $this->filtered($request)->limit(self::EXPORT_CAP)->get();
        $devices = $this->devices($alerts);
        $users = DB::connection('mysql')->table('users')->whereIn('id', $alerts->pluck('acknowledged_by')->filter()->unique())->pluck('name', 'id');
        $tickets = $alerts->pluck('ticket_id')->filter()->unique();
        $ticketNos = $tickets->isNotEmpty() ? DB::table('tickets')->whereIn('id', $tickets)->pluck('ticket_number', 'id') : collect();
        $locCache = [];
        $fmt = fn ($d) => $d ? $d->format('Y-m-d H:i') : null;

        $rows = $alerts->map(function (IotAlert $a) use ($devices, $users, $ticketNos, $conn, &$locCache, $fmt) {
            $d = $devices[$a->device_id] ?? null;
            $lk = $d ? ($d->location_type . ':' . $d->location_id) : '';
            if ($d && !isset($locCache[$lk])) {
                $locCache[$lk] = IotRules::locationLabel($conn, $d->location_type, $d->location_id ? (int) $d->location_id : null);
            }
            $mins = $a->started_at ? (int) round((($a->resolved_at ?? now())->getTimestamp() - $a->started_at->getTimestamp()) / 60) : null;
            return [
                $a->id, IotRules::STATUSES[$a->status]['label'] ?? $a->status, IotRules::SEVERITIES[$a->severity]['label'] ?? $a->severity,
                $a->rule?->name ?? ('#' . $a->rule_id), $d?->name ?? ('#' . $a->device_id), $d ? ($locCache[$lk] ?? '-') : '-',
                $a->message, $a->last_value, $fmt($a->started_at), $fmt($a->resolved_at), $mins,
                $a->acknowledged_by ? ($users[$a->acknowledged_by] ?? '#' . $a->acknowledged_by) : null, $fmt($a->acknowledged_at),
                $fmt($a->notified_at), $a->ticket_id ? ($ticketNos[$a->ticket_id] ?? '#' . $a->ticket_id) : null,
                $a->incident_id ? '#' . $a->incident_id : null,
            ];
        });

        return Excel::download(new RowsExport('Peringatan IoT', [
            'ID', 'Status', 'Tingkat', 'Aturan', 'Perangkat', 'Lokasi', 'Kondisi', 'Nilai Terakhir', 'Mulai', 'Selesai',
            'Durasi (menit)', 'Ditangani Oleh', 'Ditangani Pada', 'Diberitahukan', 'Tiket', 'Insiden',
        ], $rows), 'peringatan-iot-' . now()->format('Ymd-His') . '.xlsx');
    }
}

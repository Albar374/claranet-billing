<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\Zone;
use App\Support\Features\Incidents\IncidentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Halaman publik /status: status layanan internet per area (zona) + uptime & riwayat 90 hari.
 * Uptime = 100% − durasi insiden tingkat mayor/kritis yang mengenai zona (global = semua zona).
 * Insiden minor & pemeliharaan ditampilkan di bar harian tetapi tidak mengurangi uptime.
 */
class StatusPageController extends Controller
{
    private const DAYS = 90;
    private const RANK = ['maintenance' => 1, 'minor' => 2, 'major' => 3, 'critical' => 4];

    public function index()
    {
        if (!IncidentService::ready()) abort(404);

        $data = Cache::remember('status_page:' . DB::getDefaultConnection(), 60, fn () => $this->build());

        return view('incidents.public.index', $data + [
            'company' => setting('company_name', config('app.name')),
        ]);
    }

    public function show(Incident $incident)
    {
        abort_unless($incident->is_public, 404);
        $incident->load(['areas', 'updates']);
        return view('incidents.public.show', [
            'incident' => $incident,
            'duration' => app(IncidentService::class)->humanDuration($incident),
            'company'  => setting('company_name', config('app.name')),
        ]);
    }

    private function build(): array
    {
        $from  = now()->subDays(self::DAYS - 1)->startOfDay();

        $incidents = Incident::public()->with('areas')
            ->where(fn ($w) => $w->whereNull('resolved_at')->orWhere('resolved_at', '>=', $from))
            ->where(fn ($w) => $w->whereNull('started_at')->orWhere('started_at', '<=', now()))
            ->orderByDesc('started_at')->get();

        $active = $incidents->filter->isActive()->values();

        // Komponen = zona aktif yang punya pelanggan aktif.
        $zones = Zone::where('is_active', true)
            ->whereIn('id', DB::table('customers')->whereIn('status', IncidentService::CUSTOMER_STATUSES)->whereNotNull('zone_id')->select('zone_id'))
            ->orderBy('name')->limit(60)->get(['id', 'name']);

        $hits = fn (Incident $i, int $zoneId) => $i->is_global || in_array($zoneId, array_map('intval', (array) ($i->zone_ids ?? [])), true);

        $components = [];
        foreach ($zones as $z) {
            $mine = $incidents->filter(fn ($i) => $hits($i, (int) $z->id));
            $days = [];
            $down = 0;
            for ($d = 0; $d < self::DAYS; $d++) {
                $dayStart = $from->copy()->addDays($d);
                $dayEnd   = $dayStart->copy()->endOfDay();
                if ($dayEnd->greaterThan(now())) $dayEnd = now();
                $worst = null; $titles = [];
                foreach ($mine as $i) {
                    $m = $i->minutesWithin($dayStart, $dayEnd);
                    if ($m <= 0) continue;
                    $titles[] = $i->title;
                    if (in_array($i->severity, ['major', 'critical'], true)) $down += $m;
                    if (!$worst || (self::RANK[$i->severity] ?? 0) > (self::RANK[$worst] ?? 0)) $worst = $i->severity;
                }
                $days[] = ['date' => $dayStart->isoFormat('D MMM YYYY'), 'level' => $worst, 'titles' => array_slice(array_unique($titles), 0, 3)];
            }
            $totalMin = max(1, (int) $from->diffInMinutes(now()));
            $current  = $active->filter(fn ($i) => $hits($i, (int) $z->id))
                ->sortByDesc(fn ($i) => self::RANK[$i->severity] ?? 0)->first();
            $components[] = [
                'name'    => $z->name,
                'uptime'  => max(0, round(100 - ($down / $totalMin * 100), 2)),
                'days'    => $days,
                'current' => $current?->severity,
            ];
        }

        $worstActive = $active->sortByDesc(fn ($i) => self::RANK[$i->severity] ?? 0)->first()?->severity;
        $overall = match ($worstActive) {
            'critical'    => ['Gangguan Besar', 'bg-red-600', 'fa-circle-xmark'],
            'major'       => ['Gangguan Sebagian', 'bg-orange-500', 'fa-triangle-exclamation'],
            'minor'       => ['Kinerja Menurun', 'bg-yellow-500', 'fa-circle-exclamation'],
            'maintenance' => ['Pemeliharaan Terjadwal', 'bg-blue-600', 'fa-screwdriver-wrench'],
            default       => ['Semua Layanan Normal', 'bg-green-600', 'fa-circle-check'],
        };

        // Riwayat per tanggal (insiden yang sudah selesai), 90 hari.
        $history = $incidents->reject->isActive()
            ->groupBy(fn ($i) => Carbon::parse($i->started_at ?? $i->created_at)->toDateString())
            ->sortKeysDesc();

        return [
            'overall'    => $overall,
            'active'     => $active,
            'components' => $components,
            'history'    => $history,
            'generated'  => now(),
            'days'       => self::DAYS,
        ];
    }
}

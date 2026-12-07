<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Iot\Energy\Energy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/**
 * ENERGI & BIAYA LISTRIK PER POP (/iot/energi) — modul Perangkat IoT.
 * Permission: iot.index (lihat & ekspor; ekspor diblokir GuardNominalExport untuk user bersensor nominal);
 * pengaturan, tarif lokasi, kecualikan perangkat, hitung ulang & posting ke Laba = iot.index.edit (dicek ulang di sini).
 */
class IotEnergyController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, Energy::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Energi IoT.');
    }

    private function hidesMoney(): bool
    {
        $u = auth()->user();
        return $u && method_exists($u, 'hidesNominal') && $u->hidesNominal();
    }

    /** [period, type, location type, location id] dari query string. loc = "type:id" | "none:0". */
    private function filters(Request $request): array
    {
        $period = Energy::normalizePeriod($request->query('period'));
        $type = Energy::normalizeLocationType($request->query('type'));
        $locType = null;
        $locId = null;
        if (preg_match('/^([a-z]+):(\d+)$/', (string) $request->query('loc'), $m)) {
            if ($m[1] === 'none') {
                $locType = 'none';
            } elseif (Energy::normalizeLocationType($m[1])) {
                $locType = $m[1];
                $locId = (int) $m[2] ?: null;
            }
        }
        return [$period, $type, $locType, $locId];
    }

    public function index(Request $request)
    {
        @set_time_limit(120);
        $ready = Energy::ready();
        [$period, $type, $locType, $locId] = $this->filters($request);
        $report = $ready ? Energy::report($period, $type) : ['period' => $period, 'rows' => [], 'totals' => ['kwh' => 0, 'cost' => 0, 'devices' => 0]];
        $locName = null;
        if ($locType) {
            $locName = $locType === 'none' ? Energy::NO_LOCATION : Energy::locationLabel($locType, $locId);
        }
        $hide = $this->hidesMoney();
        $trend = $ready ? Energy::trend($period, $locType ?? $type, $locId) : null;
        if ($trend && $hide) unset($trend['cost']);

        return view('features.iot-energy.index', [
            'ready'       => $ready,
            'enabled'     => Energy::enabled(),
            'canManage'   => $this->canManage(),
            'hideMoney'   => $hide,
            'period'      => $period,
            'type'        => $type,
            'locType'     => $locType,
            'locId'       => $locId,
            'locName'     => $locName,
            'periods'     => Energy::periodOptions(),
            'report'      => $report,
            'devices'     => $ready ? Energy::deviceRows($period, $locType ?? $type, $locId) : [],
            'trend'       => $trend,
            'tariff'      => Energy::defaultTariff(),
            'postProfit'  => Energy::postProfitEnabled(),
            'profitReady' => Energy::profitAvailable(),
            'tariffs'     => $ready ? Energy::tariffList() : [],
            'locOptions'  => $this->canManage() ? $this->locationOptions() : [],
        ]);
    }

    /** Pilihan lokasi untuk form tarif (POP, ODC, kantor — ODP/pelanggan terlalu banyak untuk select). */
    private function locationOptions(): array
    {
        $out = [];
        foreach (['pop', 'odc', 'office'] as $t) {
            $names = Energy::locationNames($t);
            if ($names) $out[$t] = $names;
        }
        return $out;
    }

    /** Ekspor Excel: Per Lokasi + Per Perangkat (bulan terpilih) + Tren 12 bulan. */
    public function export(Request $request)
    {
        @set_time_limit(300);
        abort_unless(Energy::ready(), 404);
        [$period, $type, $locType, $locId] = $this->filters($request);
        $hide = $this->hidesMoney();
        $money = fn ($v) => $hide ? null : $v;

        $report = Energy::report($period, $type);
        $rows = array_map(fn ($r) => [$r['name'], Energy::LOCATION_TYPES[$r['type']] ?? '-', $r['devices'], $r['days'], $r['kwh'], $money($r['tariff']), $money($r['cost'])], $report['rows']);
        $rows[] = ['Total', '', $report['totals']['devices'], '', $report['totals']['kwh'], '', $money($report['totals']['cost'])];
        $sheets = [new RowsExport('Per Lokasi', ['Lokasi', 'Jenis', 'Perangkat', 'Hari Ber-data', 'kWh', 'Tarif (Rp/kWh)', 'Biaya (Rp)'], $rows)];

        $sheets[] = new RowsExport('Per Perangkat', ['Perangkat', 'Tipe', 'Lokasi', 'Hari Ber-data', 'Metode', 'kWh', 'Biaya (Rp)', 'Dikecualikan'],
            array_map(fn ($d) => [$d['name'], $d['type'], $d['location'], $d['days'], Energy::METHOD_LABELS[$d['method']] ?? $d['method'],
                $d['kwh'], $money($d['cost']), $d['excluded']], Energy::deviceRows($period, $locType ?? $type, $locId)));

        $trend = Energy::trend($period, $locType ?? $type, $locId);
        $trendRows = [];
        foreach ($trend['periods'] as $i => $p) $trendRows[] = [$p, $trend['labels'][$i], $trend['kwh'][$i], $money($trend['cost'][$i])];
        $sheets[] = new RowsExport('Tren ' . Energy::TREND_MONTHS . ' Bulan', ['Periode', 'Bulan', 'kWh', 'Biaya (Rp)'], $trendRows);

        $file = 'energi-iot-' . $period . ($type ? '-' . $type : '') . ($locType ? '-' . $locType . ($locId ?: '') : '') . '-' . now()->format('Ymd-His') . '.xlsx';
        return Excel::download(new class($sheets) implements WithMultipleSheets {
            public function __construct(private array $sheets) {}
            public function sheets(): array { return $this->sheets; }
        }, $file);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate(['iot_energy_tariff' => 'required|numeric|min:0|max:1000000']);
        $g = 'iot';
        Setting::set('iot_energy_tariff', (string) round((float) $request->input('iot_energy_tariff'), 2), 'Energi IoT: tarif listrik umum (Rp/kWh)', 'number', $g);
        Setting::set('iot_energy_post_profit', $request->boolean('iot_energy_post_profit') ? '1' : '0', 'Energi IoT: posting biaya listrik ke Laba per POP', 'boolean', $g);
        Energy::flush();
        return back()->with('success', 'Pengaturan energi disimpan. Tarif baru berlaku untuk perhitungan berikutnya (gunakan "Hitung ulang" untuk bulan berjalan).');
    }

    public function tariffStore(Request $request)
    {
        $this->authorizeManage();
        abort_unless(Energy::ready(), 404);
        $data = $request->validate([
            'location'    => ['required', 'string', 'regex:/^(pop|odc|odp|office|customer|other):\d+$/'],
            'tariff'      => 'required|numeric|min:0|max:1000000',
            'notes'       => 'nullable|string|max:191',
        ]);
        [$t, $id] = explode(':', $data['location']);
        if ((int) $id <= 0) return back()->with('error', 'Lokasi wajib dipilih.');
        Energy::setTariff($t, (int) $id, (float) $data['tariff'], $data['notes'] ?? null);
        return back()->with('success', 'Tarif lokasi disimpan.');
    }

    public function tariffDestroy(int $tariff)
    {
        $this->authorizeManage();
        abort_unless(Energy::ready(), 404);
        DB::table('iot_energy_tariffs')->where('id', $tariff)->delete();
        Energy::flush();
        return back()->with('success', 'Tarif lokasi dihapus — lokasi kembali memakai tarif umum.');
    }

    public function deviceUpdate(Request $request, int $device)
    {
        $this->authorizeManage();
        abort_unless(Energy::ready(), 404);
        $exclude = $request->boolean('exclude');
        if (!Energy::setExcluded($device, $exclude)) return back()->with('error', 'Perangkat tidak ditemukan.');
        return back()->with('success', $exclude ? 'Perangkat dikecualikan dari laporan energi.' : 'Perangkat kembali dihitung di laporan energi.');
    }

    /** Hitung ulang satu bulan (s.d. hari ini) untuk perusahaan aktif. */
    public function recalculate(Request $request)
    {
        $this->authorizeManage();
        abort_unless(Energy::ready(), 404);
        $request->validate(['period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        @set_time_limit(300);
        [$s, $e] = Energy::periodRange($request->input('period'));
        if ($s->gt(now())) return back()->with('error', 'Periode di masa depan.');
        $r = Energy::computeRange($s, $e->gt(now()) ? now() : $e);
        $msg = "Hitung ulang " . Energy::periodLabel($request->input('period')) . ": {$r['saved']} baris · " . Energy::kwh($r['kwh']);
        if (Energy::postProfitEnabled() && Energy::profitAvailable()) {
            $msg .= ' · Laba per POP — ' . Energy::postToProfit($request->input('period'))['message'];
        }
        return back()->with('success', $msg);
    }

    /** Posting manual biaya listrik bulan terpilih ke Laba per POP. */
    public function post(Request $request)
    {
        $this->authorizeManage();
        abort_unless(Energy::ready(), 404);
        $request->validate(['period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $r = Energy::postToProfit($request->input('period'));
        return back()->with($r['ok'] ? 'success' : 'error', 'Laba per POP — ' . $r['message']);
    }
}

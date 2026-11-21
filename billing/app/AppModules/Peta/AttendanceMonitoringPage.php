<?php

namespace App\AppModules\Peta;

use App\AppModules\Field;
use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrOfficeLocation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Absensi → Monitoring Lokasi (AbsensiController::monitoring). Titik check-in/out pada tanggal terpilih
 * (default hari ini, tidak boleh masa depan), lokasi kantor aktif + radius (poligon lingkaran),
 * karyawan aktif 10 menit terakhir. Web tidak live (muat ulang manual) → refresh() null.
 */
class AttendanceMonitoringPage extends PetaPage
{
    public const TONES = ['PRESENT' => 'success', 'LATE' => 'warning', 'EARLY_LEAVE' => 'warning', 'ABSENT' => 'danger', 'PENDING' => 'neutral', 'REJECTED' => 'danger'];

    public function key(): string { return 'absensi-monitoring'; }
    public function menuRoutes(): array { return ['absensi.monitoring']; }
    public function title(): string { return 'Monitoring Lokasi'; }
    public function icon(): string { return 'fa-map-location-dot'; }

    public function filters(): array
    {
        return [
            Field::make('date', 'Tanggal')->type('date')->max(today()->toDateString()),
        ];
    }

    private function date(): Carbon
    {
        $v = $this->filterValue('date');
        try {
            $d = $v ? Carbon::parse((string) $v)->startOfDay() : today();
        } catch (\Throwable) {
            $d = today();
        }
        return $d->gt(today()) ? today() : $d;
    }

    public function blocks(User $user, Request $request): array
    {
        $date = $this->date();

        $locations = HrOfficeLocation::active()->get(['id', 'name', 'latitude', 'longitude', 'radius_meters', 'branch_code']);
        $records = HrAttendanceRecord::with(['employee:id,full_name,employee_code', 'officeLocation:id,name'])
            ->whereBetween('captured_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->orderByDesc('captured_at')->get();
        $online = HrEmployee::with('officeLocation')->where('last_active_at', '>=', now()->subMinutes(10))->orderByDesc('last_active_at')->get();

        $markers = []; $lines = [];
        foreach ($locations as $o) {
            if (!($c = self::coord($o->latitude, $o->longitude))) continue;
            $markers[] = self::marker($c, $o->name, trim(($o->branch_code ? $o->branch_code . ' · ' : '') . 'radius ' . (int) $o->radius_meters . ' m'),
                'primary', 'fa-building', ['module' => 'absensi-locations', 'id' => (string) $o->id]);
            if ((float) $o->radius_meters > 0) {
                $lines[] = ['points' => self::circle($c, (float) $o->radius_meters), 'tone' => 'success', 'label' => 'Radius ' . $o->name];
            }
        }

        $in = 0; $out = 0; $noCoord = 0;
        $items = [];
        foreach ($records as $r) {
            $isIn = $r->attendance_type === 'CHECK_IN';
            $isIn ? $in++ : $out++;
            $name = $r->employee?->full_name ?? '-';
            $meta = $r->captured_at->format('H:i') . ' · ' . $r->type_label . ' · ' . round((float) $r->distance_meters) . ' m dari ' . ($r->officeLocation?->name ?? '-');
            $link = ['module' => 'absensi-records', 'id' => (string) $r->id];
            if ($c = self::coord($r->latitude, $r->longitude)) {
                $markers[] = self::marker($c, $name . ($r->employee?->employee_code ? ' (' . $r->employee->employee_code . ')' : ''),
                    $meta . ' · ' . $r->status_label . ' · ± ' . round((float) $r->accuracy) . ' m',
                    $isIn ? 'info' : 'neutral', $isIn ? 'fa-right-to-bracket' : 'fa-right-from-bracket', $link);
            } else {
                $noCoord++;
            }
            $items[] = ['title' => $name, 'subtitle' => $meta, 'badge' => ['label' => $r->status_label, 'tone' => self::TONES[$r->status] ?? 'neutral'],
                'icon' => $isIn ? 'fa-right-to-bracket' : 'fa-right-from-bracket', 'link' => $link];
        }

        // Kartu → Data Absensi pada tanggal peta (filter from/to = tanggal terpilih).
        $day = ['from' => $date->toDateString(), 'to' => $date->toDateString()];
        $recLink = fn (array $f = []) => ['module' => 'absensi-records', 'f' => $f + $day];

        return [
            ['type' => 'stats', 'items' => array_values(array_filter([
                self::stat('Titik absensi', $records->count(), 'fa-location-dot', 'primary', $date->translatedFormat('d M Y'), $recLink()),
                self::stat('Check-in', $in, 'fa-right-to-bracket', 'info', null, $recLink(['type' => 'CHECK_IN'])),
                self::stat('Check-out', $out, 'fa-right-from-bracket', 'neutral', null, $recLink(['type' => 'CHECK_OUT'])),
                self::stat('Aktif 10 menit', $online->count(), 'fa-signal', 'success'),
                self::stat('Lokasi kantor', $locations->count(), 'fa-building', 'primary', null, ['module' => 'absensi-locations']),
                $noCoord ? self::stat('Tanpa koordinat', $noCoord, 'fa-location-crosshairs', 'warning') : null,
            ]))],
            ['type' => 'map', 'title' => 'Titik absensi · ' . $date->translatedFormat('l, d F Y'), 'height' => 460, 'fit' => true,
                'center' => ['lat' => -6.2, 'lng' => 106.816], 'zoom' => 11, 'markers' => $markers, 'lines' => $lines],
            ['type' => 'kv', 'title' => 'Legenda', 'items' => [
                ['label' => 'Check-in', 'display' => 'Biru', 'tone' => 'info'],
                ['label' => 'Check-out', 'display' => 'Abu-abu', 'tone' => 'neutral'],
                ['label' => 'Kantor & radius', 'display' => 'Hijau', 'tone' => 'success'],
            ]],
            ['type' => 'list', 'title' => 'Aktif 10 Menit Terakhir (' . $online->count() . ')', 'empty' => 'Tidak ada karyawan aktif.',
                'items' => $online->map(fn ($e) => array_filter([
                    'title' => $e->full_name,
                    'subtitle' => $e->last_active_at?->diffForHumans(),
                    'meta' => $e->officeLocation?->name,
                    'icon' => 'fa-circle', 'badge' => ['label' => 'Online', 'tone' => 'success'],
                    'link' => ['module' => 'absensi-employees', 'id' => (string) $e->id],
                ], fn ($v) => $v !== null))->all()],
            ['type' => 'list', 'title' => 'Titik Absensi (' . $records->count() . ')', 'empty' => 'Belum ada absensi.', 'items' => $items],
        ];
    }
}

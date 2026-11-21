<?php

namespace App\AppModules\Dashboard;

use App\Http\Controllers\AbsensiController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Dashboard Absensi (AbsensiController::index): ringkasan hari ini, live feed (auto-refresh seperti
 * polling web), izin menunggu, tren 7 hari, belum check-in, check-in per lokasi.
 */
class AbsensiDashboardPage extends DashPage
{
    public function key(): string { return 'absensi-dashboard'; }
    public function menuRoutes(): array { return ['absensi.index']; }
    public function title(): string { return 'Dashboard Absensi'; }
    public function icon(): string { return 'fa-user-clock'; }

    /** Web memperbarui live feed tiap 15 detik. */
    public function refresh(): ?int { return 30; }

    public function blocks(User $user, Request $request): array
    {
        $d = $this->callWeb(AbsensiController::class, 'index')['data'];
        $s = $d['summary'] ?? [];

        // Semua kartu = hari ini (AbsensiService::todaySummary): rentang from/to absensi-records, on_date izin.
        $today = now()->toDateString();
        $day = ['from' => $today, 'to' => $today];

        $blocks = [];
        $blocks[] = ['type' => 'stats', 'title' => 'Hari ini · ' . now()->locale('id')->isoFormat('dddd, D MMMM YYYY'), 'items' => [
            self::stat('Karyawan Aktif', $s['total'] ?? 0, null, 'fa-users', 'primary', null, $this->link('absensi-employees', null, ['status' => 'active'])),
            self::stat('Hadir', $s['present'] ?? 0, null, 'fa-circle-check', 'success', null, $this->link('absensi-records', null, ['type' => 'CHECK_IN'] + $day)),
            self::stat('Terlambat', $s['late'] ?? 0, null, 'fa-clock', 'warning', null, $this->link('absensi-records', null, ['type' => 'CHECK_IN', 'status' => 'LATE'] + $day)),
            self::stat('Izin / Cuti', $s['on_leave'] ?? 0, null, 'fa-calendar-minus', 'info', null, $this->link('absensi-leaves', null, ['status' => 'APPROVED', 'on_date' => $today])),
            self::stat('Belum Absen', $s['absent'] ?? 0, null, 'fa-user-xmark', 'danger', null, $this->link('absensi-employees', null, ['today' => 'absent'])),
            self::stat('Sudah Pulang', $s['checked_out'] ?? 0, null, 'fa-right-from-bracket', 'neutral', null, $this->link('absensi-records', null, ['type' => 'CHECK_OUT'] + $day)),
        ]];

        $live = [];
        foreach ($d['live'] ?? [] as $r) {
            $live[] = array_filter([
                'title'    => $r['name'],
                'subtitle' => trim(($r['code'] ? $r['code'] . ' · ' : '') . $r['type'] . ' · ' . ($r['office'] ?? '-') . ' · ' . $r['distance'] . ' m'),
                'meta'     => $r['time'],
                'icon'     => $r['is_in'] ? 'fa-right-to-bracket' : 'fa-right-from-bracket',
                'badge'    => ['label' => (string) $r['status'], 'tone' => self::statusTone((string) $r['status'])],
                'link'     => $this->link('absensi-records', (string) $r['id']),
            ], fn ($v) => $v !== null && $v !== '');
        }
        $blocks[] = ['type' => 'list', 'title' => 'Live Absensi Hari Ini · ' . now()->format('H:i:s'), 'empty' => 'Belum ada absensi hari ini.', 'items' => $live];

        $pending = [];
        foreach ($d['pendingLeaves'] ?? [] as $l) {
            $pending[] = array_filter([
                'title'    => $l->employee?->full_name ?? '-',
                'subtitle' => $l->date_start?->format('d/m') . ' – ' . $l->date_end?->format('d/m/Y') . ' · ' . $l->total_days . ' hari',
                'badge'    => ['label' => (string) $l->type_label, 'tone' => 'warning'],
                'link'     => $this->link('absensi-leaves', (string) $l->id),
            ]);
        }
        $blocks[] = ['type' => 'list', 'title' => 'Izin Menunggu Persetujuan (' . self::num($d['pendingCount'] ?? 0) . ')',
            'empty' => 'Tidak ada pengajuan menunggu.', 'items' => $pending];

        $trend = $d['trend'] ?? [];
        $blocks[] = ['type' => 'chart', 'title' => 'Kehadiran 7 Hari Terakhir', 'chart' => 'bar',
            'labels' => array_column($trend, 'label'),
            'series' => [
                ['name' => 'Hadir', 'data' => array_map(fn ($t) => (int) $t['present'], $trend), 'tone' => 'primary'],
                ['name' => 'Terlambat', 'data' => array_map(fn ($t) => (int) $t['late'], $trend), 'tone' => 'warning'],
            ]];

        $notYet = [];
        foreach ($d['notYet'] ?? [] as $e) {
            $notYet[] = array_filter([
                'title'    => $e->full_name,
                'subtitle' => $e->shift ? $e->shift->name . ' · mulai ' . $e->shift->start_time : 'Tanpa shift',
                'meta'     => $e->phone ?: null,
                'link'     => $this->link('absensi-employees', (string) $e->id),
            ]);
        }
        $blocks[] = ['type' => 'list', 'title' => 'Belum Check-in Hari Ini', 'empty' => 'Semua karyawan sudah check-in.', 'items' => $notYet];

        $rows = [];
        foreach ($d['byLocation'] ?? [] as $loc) {
            $rows[] = ['lokasi' => $loc->name . ($loc->branch_code ? ' (' . $loc->branch_code . ')' : ''), 'jumlah' => self::num($loc->today_count)];
        }
        $blocks[] = ['type' => 'table', 'title' => 'Check-in per Lokasi', 'empty' => 'Belum ada lokasi kantor.',
            'columns' => [['key' => 'lokasi', 'label' => 'Lokasi'], ['key' => 'jumlah', 'label' => 'Check-in', 'align' => 'end']], 'rows' => $rows];

        return $blocks;
    }

    private static function statusTone(string $label): string
    {
        $l = mb_strtolower($label);
        return match (true) {
            str_contains($l, 'terlambat'), str_contains($l, 'late') => 'warning',
            str_contains($l, 'tolak'), str_contains($l, 'luar'), str_contains($l, 'gagal') => 'danger',
            default => 'success',
        };
    }
}

<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\HrEmployee;
use App\Models\HrShift;
use App\Models\HrShiftPattern;
use App\Models\HrShiftSchedule;
use App\Models\User;
use App\Services\AbsensiService;
use App\Services\HrScheduleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Jadwal Shift (AbsensiScheduleController) dalam bentuk daftar per karyawan wajib absen:
 * pola mingguan permanen (berlaku terus sampai diubah) + pengecualian tanggal. Grid kalender
 * mingguan web diringkas di detail (pola & jadwal 7 hari ke depan).
 */
class AbsensiScheduleModule extends OperasionalModule
{
    private const OFF = 'off';
    private static ?Request $synced = null;

    public function key(): string { return 'absensi-schedules'; }
    public function menuRoutes(): array { return ['absensi.schedules.index']; }
    public function title(): string { return 'Jadwal Shift'; }
    public function icon(): string { return 'fa-calendar-week'; }

    public function query(User $user, Request $request): Builder
    {
        if (self::$synced !== $request && $request->route('id') === null) {
            self::$synced = $request;
            AbsensiService::syncProfiles();
        }
        return HrEmployee::attending()->with(['shift', 'user.roles'])->orderBy('full_name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['full_name' => 'Nama']; }
    public function searchable(): array { return ['full_name', 'employee_code']; }

    public function filters(): array
    {
        return [
            Field::make('role', 'Role')->type('select')
                ->options(fn () => array_combine(AbsensiService::effectiveRoles(), AbsensiService::effectiveRoles()) ?: [])
                ->apply(fn ($q, $v) => $q->whereHas('user', fn ($u) => $u->role($v))),
        ];
    }

    /** Ringkas pola: "Sen Pagi, Sel Pagi, ..., Min Libur" (kosong = ikut shift default). */
    private static function patternLabel(HrEmployee $e): ?string
    {
        $p = HrScheduleService::pattern($e);
        if (!$p) return null;
        $names = HrShift::whereIn('id', array_filter($p))->pluck('name', 'id');
        return collect(HrShift::DAYS)->map(fn ($d, $wd) => $d . ' ' . (($p[$wd] ?? null) ? ($names[$p[$wd]] ?? '?') : 'Libur'))->implode(', ');
    }

    public function row(Model $model): array
    {
        $pattern = self::patternLabel($model);
        return [
            'id'       => $model->id,
            'title'    => $model->full_name,
            'subtitle' => $pattern ?? ('Shift default: ' . ($model->shift?->name ?? 'bebas')),
            'badge'    => $pattern ? ['label' => 'Pola tetap', 'tone' => 'info'] : ['label' => 'Shift default', 'tone' => 'neutral'],
            'meta'     => $model->role_label,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('full_name', 'Karyawan'),
            Field::make('shift', 'Shift Default')->value(fn ($m) => $m->shift?->name),
            Field::make('pattern', 'Pola Mingguan')->value(fn ($m) => self::patternLabel($m)),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('full_name', 'Karyawan'),
            Field::make('employee_code', 'Kode'),
            Field::make('roles', 'Role')->value(fn ($m) => $m->role_label),
            Field::make('shift', 'Shift Default')->value(fn ($m) => $m->shift?->name),
            Field::make('pattern', 'Pola Mingguan')->value(fn ($m) => self::patternLabel($m) ?? 'Belum ada — ikut shift default'),
        ];
    }

    public function detail(Model $model): array
    {
        $upcoming = HrScheduleService::upcoming($model, 7);
        $overrides = HrShiftSchedule::with('shift')->where('employee_id', $model->id)
            ->whereDate('date', '>=', now()->startOfDay())->orderBy('date')->limit(60)->get();
        $src = ['date' => 'pengecualian', 'pattern' => 'pola tetap', 'default' => 'shift default', 'free' => 'bebas'];

        return parent::detail($model) + ['sections' => [
            ['title' => 'Jadwal 7 Hari ke Depan', 'fields' => collect($upcoming)->map(fn ($d) => self::line(
                $d['day'] . ', ' . \App\AppModules\Field::formatDate($d['date'], 'date'),
                ($d['shift'] ? $d['shift']['name'] . ' (' . $d['shift']['start_time'] . '–' . $d['shift']['end_time'] . ')' : ($d['off'] ? 'Libur' : 'Bebas'))
                    . ' · ' . ($src[$d['source']] ?? $d['source']) . ($d['note'] ? ' · ' . $d['note'] : '')
            ))->all()],
            ['title' => 'Pengecualian Tanggal', 'fields' => $overrides->map(fn ($o) => self::line(
                Field::formatDate($o->date, 'date'), ($o->shift?->name ?? 'Libur') . ($o->note ? ' · ' . $o->note : '')
            ))->values()->all()],
        ]];
    }

    private static function shiftOptions(): \Closure
    {
        return fn () => [self::OFF => 'Libur'] + HrShift::active()->orderBy('start_time')->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->name . ' (' . substr((string) $s->start_time, 0, 5) . '–' . substr((string) $s->end_time, 0, 5) . ')'])->all();
    }

    private static function shiftValue(mixed $v): string
    {
        return $v === null || $v === '' || $v === self::OFF ? '' : (string) (int) $v;
    }

    /** Form "Atur pola tetap" (days[1..7]) + "Pengecualian tanggal" di absensi/schedules.blade.php. */
    public function actions(): array
    {
        $ctx = $this->contextModel();
        $pattern = $ctx ? HrScheduleService::pattern($ctx) : [];
        $dayFields = [];
        foreach (HrShift::DAYS as $wd => $label) {
            $current = $ctx ? ($pattern ? ($pattern[$wd] ?? null) : $ctx->shift_id) : null;
            $dayFields[] = Field::make('day_' . $wd, $label)->type('select')->options(self::shiftOptions())
                ->default($ctx ? ($current ? (int) $current : self::OFF) : null);
        }

        return [
            Action::make('pattern', 'Atur Pola Tetap')->route('absensi.schedules.patterns.update')->icon('fa-calendar-week')
                ->params(fn () => [])
                ->fields($dayFields)
                ->input(function ($m, $data) {
                    $days = [];
                    foreach (array_keys(HrShift::DAYS) as $wd) {
                        $days[$wd] = self::shiftValue($data['day_' . $wd] ?? null);
                    }
                    return ['employee_ids' => [$m->id], 'days' => $days];
                }),
            Action::make('date', 'Pengecualian Tanggal')->route('absensi.schedules.dates.store')->icon('fa-calendar-day')->tone('neutral')
                ->params(fn () => [])
                ->fields([
                    Field::make('date_from', 'Dari Tanggal')->type('date')->required(),
                    Field::make('date_to', 'Sampai Tanggal')->type('date')->help('Kosongkan untuk satu hari; maks 2 bulan'),
                    Field::make('shift_id', 'Shift')->type('select')->required()->options(self::shiftOptions())->default(self::OFF),
                    Field::make('note', 'Catatan')->max(255),
                ])
                ->input(fn ($m, $data) => ['employee_id' => $m->id, 'shift_id' => self::shiftValue($data['shift_id'] ?? null)]),
            Action::make('clear-pattern', 'Hapus Pola Tetap')->route('absensi.schedules.patterns.destroy')->method('DELETE')->icon('fa-eraser')->tone('danger')
                ->visible(fn ($m) => !$m || HrShiftPattern::where('employee_id', $m->id)->exists())
                ->confirm('Hapus pola tetap? Karyawan kembali memakai shift default.'),
        ];
    }
}

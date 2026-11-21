<?php

namespace App\Services;

use App\Models\HrEmployee;
use App\Models\HrShift;
use App\Models\HrShiftPattern;
use App\Models\HrShiftSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu sumber jadwal shift karyawan per tanggal:
 *   1. pengecualian tanggal (hr_shift_schedules)
 *   2. pola mingguan permanen (hr_shift_patterns) — berlaku terus sampai diubah
 *   3. shift default karyawan (hr_employees.shift_id + hari kerja shift)
 *   4. tanpa shift → karyawan bebas memilih shift aktif (perilaku lama)
 * Libur dari (1)/(2) diatur admin secara eksplisit sehingga memblokir absen; libur dari
 * hari kerja shift default (3) tidak memblokir (sama seperti sebelum fitur jadwal ada).
 */
class HrScheduleService
{
    public function __construct(private HrNotifier $notifier)
    {
    }

    /**
     * @return array{shift: ?HrShift, off: bool, source: string, blocks: bool, note: ?string}
     */
    public static function forDate(HrEmployee $employee, Carbon|string $date): array
    {
        $date = Carbon::parse($date)->startOfDay();

        $override = HrShiftSchedule::with('shift')->where('employee_id', $employee->id)->whereDate('date', $date)->first();
        if ($override) {
            return self::plan($override->shift, 'date', $override->note);
        }

        $pattern = HrShiftPattern::with('shift')->where('employee_id', $employee->id)->where('weekday', $date->isoWeekday())->first();
        if ($pattern) {
            return self::plan($pattern->shift, 'pattern');
        }

        return self::defaultPlan($employee, $date);
    }

    private static function plan(?HrShift $shift, string $source, ?string $note = null): array
    {
        // Shift yang dinonaktifkan/dihapus dianggap libur agar tidak bisa dipakai absen.
        $shift = $shift && $shift->is_active ? $shift : null;
        return ['shift' => $shift, 'off' => $shift === null, 'source' => $source, 'blocks' => $shift === null, 'note' => $note];
    }

    private static function defaultPlan(HrEmployee $employee, Carbon $date): array
    {
        $shift = $employee->shift_id ? $employee->shift : null;
        if (!$shift) {
            return ['shift' => null, 'off' => false, 'source' => 'free', 'blocks' => false, 'note' => null];
        }
        $days = $shift->working_days ?? [];
        $off  = $days && !in_array($date->isoWeekday(), array_map('intval', $days), true);
        return ['shift' => $shift, 'off' => $off, 'source' => 'default', 'blocks' => false, 'note' => null];
    }

    /** Pola mingguan karyawan: [weekday => shift_id|null]; kosong = belum punya pola. */
    public static function pattern(HrEmployee $employee): array
    {
        return HrShiftPattern::where('employee_id', $employee->id)->orderBy('weekday')->pluck('shift_id', 'weekday')->all();
    }

    /**
     * Jadwal beberapa karyawan untuk rentang tanggal (sekali query per tabel).
     * @return array<int, array<string, array>> [employee_id][Y-m-d] => plan
     */
    public static function range(Collection $employees, Carbon $from, Carbon $to): array
    {
        $ids = $employees->pluck('id')->all();
        $shifts = HrShift::all()->keyBy('id');
        $patterns = HrShiftPattern::whereIn('employee_id', $ids)->get()->groupBy('employee_id');
        $overrides = HrShiftSchedule::whereIn('employee_id', $ids)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()->groupBy('employee_id');

        $out = [];
        foreach ($employees as $e) {
            $pat = $patterns->get($e->id, collect())->keyBy('weekday');
            $ovr = $overrides->get($e->id, collect())->keyBy(fn ($o) => $o->date->toDateString());
            for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
                $key = $d->toDateString();
                if ($o = $ovr->get($key)) {
                    $plan = self::plan($o->shift_id ? $shifts->get($o->shift_id) : null, 'date', $o->note);
                } elseif ($p = $pat->get($d->isoWeekday())) {
                    $plan = self::plan($p->shift_id ? $shifts->get($p->shift_id) : null, 'pattern');
                } else {
                    $plan = self::defaultPlan($e, $d);
                }
                $out[$e->id][$key] = $plan;
            }
        }
        return $out;
    }

    /**
     * Simpan pola mingguan permanen. $days = [1..7 => shift_id|null(libur)].
     * Shift default karyawan ikut diset ke shift yang paling sering dipakai pola
     * agar tampilan & laporan lain tetap menunjukkan shift yang relevan.
     */
    public function setPattern(HrEmployee $employee, array $days, User $by): void
    {
        DB::transaction(function () use ($employee, $days, $by) {
            foreach (range(1, 7) as $wd) {
                $shiftId = isset($days[$wd]) && $days[$wd] !== '' && $days[$wd] !== null ? (int) $days[$wd] : null;
                HrShiftPattern::updateOrCreate(['employee_id' => $employee->id, 'weekday' => $wd], ['shift_id' => $shiftId, 'updated_by' => $by->id]);
            }
            $main = collect($days)->filter()->countBy()->sortDesc()->keys()->first();
            if ($main) {
                $employee->forceFill(['shift_id' => (int) $main])->save();
            }
        });

        $summary = collect(range(1, 7))->map(function ($wd) use ($days) {
            $s = !empty($days[$wd]) ? HrShift::find($days[$wd]) : null;
            return HrShift::DAYS[$wd] . ' ' . ($s ? $s->name : 'Libur');
        })->implode(', ');
        $this->notifier->send($employee, 'schedule', 'Jadwal shift Anda diperbarui',
            "Jadwal shift tetap Anda diatur oleh {$by->name}: {$summary}. Berlaku setiap minggu sampai diubah lagi.", null, false);
    }

    /** Hapus pola → kembali ke shift default karyawan. */
    public function clearPattern(HrEmployee $employee): void
    {
        HrShiftPattern::where('employee_id', $employee->id)->delete();
    }

    /** Pengecualian satu tanggal. $shiftId null = libur. */
    public function setDate(HrEmployee $employee, Carbon|string $date, ?int $shiftId, ?string $note, User $by): HrShiftSchedule
    {
        $date = Carbon::parse($date)->startOfDay();
        $row = HrShiftSchedule::updateOrCreate(
            ['employee_id' => $employee->id, 'date' => $date->toDateString()],
            ['shift_id' => $shiftId, 'note' => $note, 'created_by' => $by->id],
        );
        $shift = $shiftId ? HrShift::find($shiftId) : null;
        $this->notifier->send($employee, 'schedule', 'Jadwal shift tanggal ' . $date->translatedFormat('d M Y'),
            'Jadwal Anda tanggal ' . $date->translatedFormat('l, d M Y') . ' diubah menjadi ' . ($shift ? "{$shift->name} ({$shift->start_time}–{$shift->end_time})" : 'LIBUR') . " oleh {$by->name}." . ($note ? "\nCatatan: {$note}" : ''), null, false);
        return $row;
    }

    /** Ringkasan untuk aplikasi: jadwal 7 hari mulai hari ini. */
    public static function upcoming(HrEmployee $employee, int $days = 7): array
    {
        $from = now()->startOfDay();
        $plans = self::range(collect([$employee]), $from, $from->copy()->addDays($days - 1))[$employee->id] ?? [];
        return collect($plans)->map(fn ($p, $date) => [
            'date'   => $date,
            'day'    => HrShift::DAYS[Carbon::parse($date)->isoWeekday()],
            'off'    => $p['off'],
            'source' => $p['source'],
            'note'   => $p['note'],
            'shift'  => $p['shift'] ? ['id' => $p['shift']->id, 'name' => $p['shift']->name, 'start_time' => substr((string) $p['shift']->start_time, 0, 5), 'end_time' => substr((string) $p['shift']->end_time, 0, 5)] : null,
        ])->values()->all();
    }
}

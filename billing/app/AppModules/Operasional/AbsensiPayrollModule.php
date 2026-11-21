<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\FinanceAccount;
use App\Models\HrPayrollPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Absensi → Penggajian (PayrollController): daftar periode gaji, detail + tabel slip, buat periode,
 * Hitung ulang / Setujui (kunci absensi periode) / Buka kembali. Semua tulis diteruskan ke route web
 * absensi.payroll.* lewat WebProxy (service, audit & notifikasi identik web).
 * Pembayaran (APPROVED → PAID) dilakukan Finance di modul finance-payroll.
 * Kontrak: docs/payroll-contract.md.
 */
class AbsensiPayrollModule extends OperasionalModule
{
    public const TONES = ['DRAFT' => 'warning', 'APPROVED' => 'info', 'PAID' => 'success'];
    /** Jenis periode (docs/hr-finance-v2-contract.md §3). */
    public const TYPES = ['REGULAR' => 'Gaji Reguler', 'THR' => 'THR Keagamaan', 'BONUS' => 'Bonus'];

    /** Judul periode: "Gaji November 2026" / label THR/Bonus bila diisi. */
    public static function titleOf(Model $m): string
    {
        $type = $m->type ?? 'REGULAR';
        if ($type === 'REGULAR' || !$type) return 'Gaji ' . self::periodLabel($m->period);
        return ($m->label ?: (self::TYPES[$type] ?? $type)) . ' · ' . self::periodLabel($m->period);
    }

    public function key(): string { return 'hr-payroll'; }
    public function menuRoutes(): array { return ['absensi.payroll.index']; }
    public function title(): string { return 'Penggajian'; }
    public function icon(): string { return 'fa-sack-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        return HrPayrollPeriod::query();
    }

    public function defaultSort(): array { return ['period', 'desc']; }
    public function sortable(): array { return ['period' => 'Periode', 'total_net' => 'Total Gaji Bersih']; }
    public function searchable(): array { return ['period', 'notes']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(HrPayrollPeriod::STATUSES),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('year', 'Tahun')->type('select')
                ->options(fn () => collect(range((int) now()->year + 1, (int) now()->year - 4))->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all())
                ->apply(fn ($q, $v) => $q->where('period', 'like', $v . '-%')),
        ];
    }

    /** "2026-11" → "November 2026". */
    public static function periodLabel(?string $period): string
    {
        if (!$period || !preg_match('/^\d{4}-\d{2}$/', $period)) return (string) $period;
        return Carbon::createFromFormat('Y-m-d', $period . '-01')->locale('id')->translatedFormat('F Y');
    }

    public static function statusBadgeOf(?string $status): ?array
    {
        return self::statusBadge($status, HrPayrollPeriod::STATUSES, self::TONES);
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => self::titleOf($model),
            'subtitle' => Field::formatDate($model->start_date, 'date') . ' — ' . Field::formatDate($model->end_date, 'date')
                . ' · ' . self::num($model->employee_count) . ' karyawan',
            'badge'    => self::statusBadgeOf($model->status),
            'meta'     => 'Bersih ' . self::rupiah($model->total_net),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('period', 'Periode')->display(fn ($v) => self::periodLabel($v)),
            Field::make('employee_count', 'Karyawan')->type('number'),
            Field::make('total_net', 'Total Bersih')->money(),
            Field::make('status', 'Status')->type('select')->options(HrPayrollPeriod::STATUSES)->badge(self::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('period', 'Periode')->display(fn ($v) => self::periodLabel($v)),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES)->value(fn ($m) => $m->type ?? 'REGULAR'),
            Field::make('label', 'Label')->value(fn ($m) => ($m->type ?? 'REGULAR') !== 'REGULAR' ? $m->label : null),
            Field::make('pay_date', 'Tanggal Acuan / Bayar')->type('date')->value(fn ($m) => $m->pay_date ?? null),
            Field::make('bonus_multiplier', 'Pengali Bonus')->type('number')->value(fn ($m) => ($m->type ?? null) === 'BONUS' ? $m->bonus_multiplier : null),
            Field::make('range', 'Rentang Tanggal')->value(fn ($m) => Field::formatDate($m->start_date, 'date') . ' — ' . Field::formatDate($m->end_date, 'date')),
            Field::make('status', 'Status')->type('select')->options(HrPayrollPeriod::STATUSES)->badge(self::TONES),
            Field::make('employee_count', 'Jumlah Karyawan')->type('number'),
            Field::make('total_gross', 'Total Bruto')->money(),
            Field::make('total_deductions', 'Total Potongan')->money(),
            Field::make('total_net', 'Total Gaji Bersih')->money(),
            Field::make('calculated_at', 'Dihitung')->type('datetime'),
            Field::make('approved_by', 'Disetujui oleh')->value(fn ($m) => $m->approved_by ? User::find($m->approved_by)?->name : null),
            Field::make('approved_at', 'Disetujui')->type('datetime'),
            Field::make('paid_by', 'Dibayar oleh')->value(fn ($m) => $m->paid_by ? User::find($m->paid_by)?->name : null),
            Field::make('paid_at', 'Dibayar')->type('datetime'),
            Field::make('finance_account', 'Akun Kas Pembayaran')->value(fn ($m) => $m->finance_account_id ? FinanceAccount::find($m->finance_account_id)?->name : null),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    /** Detail + section "Slip Gaji" (satu baris per karyawan, sama dengan tabel slip web). */
    public function detail(Model $model): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $model)];
        $slips = $model->payslips()->with('employee')->get()
            ->sortBy(fn ($s) => mb_strtolower((string) $s->employee?->full_name))
            ->map(function ($s) {
                $info = collect([
                    $s->employee?->full_name ?? '-',
                    'hadir ' . (int) $s->present_days . '/' . (int) $s->scheduled_days,
                    $s->late_count ? 'telat ' . (int) $s->late_count . 'x' : null,
                    $s->absent_days ? 'alpa ' . (int) $s->absent_days : null,
                    (float) $s->overtime_hours > 0 ? 'lembur ' . rtrim(rtrim(number_format((float) $s->overtime_hours, 2, ',', '.'), '0'), ',') . ' jam' : null,
                ])->filter()->implode(' · ');
                return ['label' => $info, 'value' => (float) $s->net, 'display' => self::rupiah($s->net)];
            })->values()->all();
        if ($slips) $out['sections'] = [['title' => 'Slip Gaji (gaji bersih)', 'fields' => $slips]];

        return $out;
    }

    /** Buat periode: field `period` (YYYY-MM) — web langsung menghitung slip DRAFT. */
    public function formFields(): array
    {
        return [
            Field::make('type', 'Jenis Periode')->type('select')->required()->options(self::TYPES)->default('REGULAR')
                ->help('THR / Bonus tidak mengunci absensi dan tanpa potongan absensi/BPJS/kasbon'),
            Field::make('period', 'Periode Gaji')->type('select')->required()
                ->options(fn () => self::periodOptions())
                ->default(now()->format('Y-m'))
                ->help('Slip DRAFT semua karyawan ber-profil gaji aktif langsung dihitung dari absensi'),
            Field::make('label', 'Label')->max(100)->showIf('type', '!=', 'REGULAR')
                ->placeholder('mis. THR Idul Fitri 2027'),
            Field::make('pay_date', 'Tanggal Acuan / Bayar')->type('date')->showIf('type', '!=', 'REGULAR')
                ->help('THR: masa kerja dihitung dari tanggal bergabung s/d tanggal ini'),
            Field::make('bonus_multiplier', 'Pengali Bonus (× gaji pokok)')->type('number')->min(0)->max(100)->default(1)
                ->showIf('type', '=', 'BONUS')->help('0 = isi nominal manual lewat penyesuaian slip'),
        ];
    }

    /** Bulan depan + 12 bulan terakhir. */
    private static function periodOptions(): array
    {
        $out = [];
        $d = now()->startOfMonth()->addMonth();
        for ($i = 0; $i < 14; $i++) {
            $out[$d->format('Y-m')] = $d->copy()->locale('id')->translatedFormat('F Y');
            $d->subMonth();
        }
        return $out;
    }

    public function formFieldsFor(string $mode): array
    {
        return $mode === 'create' ? $this->formFields() : [];
    }

    public function routes(): array
    {
        return ['store' => 'absensi.payroll.store', 'show' => 'absensi.payroll.show'];
    }

    public function actions(): array
    {
        $draft = fn ($m) => !$m || $m->status === 'DRAFT';

        return [
            Action::make('recalculate', 'Hitung Ulang')->route('absensi.payroll.recalculate.update')->icon('fa-clock-rotate-left')->tone('neutral')
                ->visible($draft)
                ->confirm('Hitung ulang semua slip periode ini dari data absensi terbaru? Penyesuaian manual tetap dipertahankan.'),
            Action::make('approve', 'Setujui')->route('absensi.payroll.approve.update')->icon('fa-circle-check')->tone('success')
                ->visible($draft)
                ->confirm('Setujui periode gaji ini? Absensi, izin & koreksi pada periode ini akan TERKUNCI dan slip terlihat oleh karyawan.'),
            Action::make('reopen', 'Buka Kembali')->route('absensi.payroll.reopen.update')->icon('fa-rotate-left')->tone('warning')
                ->visible(fn ($m) => !$m || $m->status === 'APPROVED')
                ->confirm('Buka kembali periode ini ke DRAFT? Kunci absensi dilepas dan slip disembunyikan dari karyawan.'),
        ];
    }
}

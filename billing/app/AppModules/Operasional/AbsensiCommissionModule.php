<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Operasional\Hr\Commission;
use App\AppModules\Operasional\Hr\CommissionRule;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Komisi, tab "Daftar Komisi": komisi sales (pelanggan baru) & teknisi (tiket selesai) per karyawan.
 * Komisi PENDING ikut slip gaji REGULAR berikutnya; Batalkan = absensi.commissions.cancel.update,
 * Sinkron periode = absensi.commissions.sync.update (CommissionService::sync). Tab "Aturan" = hr-commission-rules.
 * Kontrak: docs/hr-finance-v2-contract.md §5 & §11.
 */
class AbsensiCommissionModule extends OperasionalModule
{
    public function key(): string { return 'hr-commissions'; }
    public function menuRoutes(): array { return ['absensi.commissions.index']; }
    public function title(): string { return 'Komisi'; }
    public function tabLabel(): ?string { return 'Daftar Komisi'; }
    public function icon(): string { return 'fa-percent'; }

    public function query(User $user, Request $request): Builder
    {
        return Commission::with(['employee', 'rule']);
    }

    public function defaultSort(): array { return ['earned_date', 'desc']; }
    public function sortable(): array { return ['earned_date' => 'Tanggal', 'amount' => 'Nominal']; }
    public function searchable(): array { return ['description', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Commission::STATUSES),
            Field::make('month', 'Bulan')->type('select')->options(self::monthOptions())
                ->apply(fn ($q, $v) => $q->whereYear('earned_date', substr($v, 0, 4))->whereMonth('earned_date', substr($v, 5, 2))),
            Field::make('employee_id', 'Karyawan')->type('select')
                ->options(fn () => HrEmployee::whereIn('id', Commission::query()->select('employee_id'))->orderBy('full_name')->pluck('full_name', 'id')->all()),
            Field::make('rule_id', 'Aturan')->type('select')
                ->options(fn () => CommissionRule::orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        return [
            ['label' => 'Total (filter)', 'value' => (float) (clone $q)->where('status', '!=', 'CANCELLED')->sum('amount'), 'type' => 'money', 'tone' => 'info'],
            ['label' => 'Belum Dibayar', 'value' => (float) (clone $q)->where('status', 'PENDING')->sum('amount'), 'type' => 'money', 'tone' => 'warning'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->employee?->full_name ?? '-',
            'subtitle' => $m->description ?: ($m->rule?->name ?? '-'),
            'badge'    => self::statusBadge($m->status, Commission::STATUSES, Commission::TONES),
            'meta'     => self::rupiah($m->amount) . ' · ' . Field::formatDate($m->earned_date, 'date') . ($m->rule ? ' · ' . $m->rule->name : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('earned_date', 'Tanggal')->type('date'),
            Field::make('amount', 'Nominal')->money(),
            Field::make('status', 'Status')->type('select')->options(Commission::STATUSES)->badge(Commission::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('rule', 'Aturan')->value(fn ($m) => $m->rule?->name),
            Field::make('source', 'Sumber')->value(fn ($m) => CommissionRule::SOURCES[(string) $m->rule?->source] ?? ($m->source_type === 'ticket' ? 'Tiket' : 'Pelanggan')),
            Field::make('description', 'Keterangan'),
            Field::make('amount', 'Nominal')->money(),
            Field::make('earned_date', 'Tanggal')->type('date'),
            Field::make('status', 'Status')->type('select')->options(Commission::STATUSES)->badge(Commission::TONES),
            Field::make('payslip', 'Masuk Slip')->value(fn ($m) => $m->payslip_id ? \App\Models\HrPayslip::find($m->payslip_id)?->slip_number : null),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('sync', 'Sinkron Komisi')->route('absensi.commissions.sync.update')->icon('fa-rotate')->tone('neutral')->global()
                ->fields([Field::make('period', 'Periode')->type('select')->required()->options(fn () => self::monthOptions(12))->default(now()->format('Y-m'))])
                ->confirm('Hitung ulang komisi pelanggan baru & tiket selesai untuk periode ini?'),
            Action::make('cancel', 'Batalkan')->route('absensi.commissions.cancel.update')->icon('fa-ban')->tone('danger')
                ->visible(fn ($m) => !$m || $m->status === 'PENDING')
                ->confirm('Batalkan komisi ini? Tidak akan ikut slip gaji.'),
        ];
    }
}

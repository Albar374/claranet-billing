<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\AppModules\Operasional\Hr\Contract;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Kontrak Karyawan: kontrak PKWT/PKWTT/percobaan/magang (urut yang akan habis dulu).
 * Tambah = absensi.contracts.store (POST absensi/karyawan/{employee}/kontrak), ubah = absensi.contracts.update,
 * hapus = absensi.contracts.destroy — sinkron employment_status/contract_end_date & pengingat di web (B4).
 * Kontrak: docs/hr-finance-v2-contract.md §7.
 */
class AbsensiContractModule extends OperasionalModule
{
    public function key(): string { return 'hr-contracts'; }
    public function menuRoutes(): array { return ['absensi.contracts.index']; }
    public function title(): string { return 'Kontrak Karyawan'; }
    public function icon(): string { return 'fa-file-signature'; }

    public function query(User $user, Request $request): Builder
    {
        // ACTIVE dulu, lalu yang paling cepat berakhir (tanpa tanggal akhir di belakang).
        return Contract::with('employee')
            ->orderByRaw("status = 'ACTIVE' DESC")
            ->orderByRaw('end_date IS NULL')
            ->orderBy('end_date');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['end_date' => 'Tanggal berakhir', 'start_date' => 'Tanggal mulai']; }
    public function searchable(): array { return ['contract_number', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Contract::STATUSES),
            Field::make('contract_type', 'Jenis')->type('select')->options(Contract::TYPES),
            Field::make('expiring', 'Akan Berakhir')->type('select')
                ->options(['30' => '≤ 30 hari', '60' => '≤ 60 hari', '90' => '≤ 90 hari', 'expired' => 'Sudah lewat'])
                ->apply(fn ($q, $v) => $v === 'expired'
                    ? $q->where('status', 'ACTIVE')->whereNotNull('end_date')->whereDate('end_date', '<', now()->toDateString())
                    : $q->where('status', 'ACTIVE')->whereNotNull('end_date')
                        ->whereBetween('end_date', [now()->toDateString(), now()->addDays((int) $v)->toDateString()])),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $active = Contract::where('status', 'ACTIVE')->whereNotNull('end_date');
        return [
            ['label' => 'Berakhir ≤ 30 hari', 'value' => (clone $active)->whereBetween('end_date', [now()->toDateString(), now()->addDays(30)->toDateString()])->count(), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Sudah Lewat', 'value' => (clone $active)->whereDate('end_date', '<', now()->toDateString())->count(), 'type' => 'number', 'tone' => 'danger'],
        ];
    }

    private static function leftLabel(Model $m): ?string
    {
        $d = $m->daysLeft();
        if ($d === null) return 'Tanpa batas waktu';
        if ($d < 0) return 'Lewat ' . abs($d) . ' hari';
        return $d === 0 ? 'Berakhir hari ini' : 'Sisa ' . $d . ' hari';
    }

    public function row(Model $m): array
    {
        $d = $m->daysLeft();
        $badge = $m->status === 'ACTIVE' && $d !== null
            ? ['label' => self::leftLabel($m), 'tone' => $d < 0 ? 'danger' : ($d <= 30 ? 'warning' : 'success')]
            : self::statusBadge($m->status, Contract::STATUSES, Contract::TONES);

        return [
            'id'       => $m->id,
            'title'    => $m->employee?->full_name ?? '-',
            'subtitle' => (Contract::TYPES[$m->contract_type] ?? $m->contract_type) . ($m->contract_number ? ' · ' . $m->contract_number : ''),
            'badge'    => $badge,
            'meta'     => Field::formatDate($m->start_date, 'date') . ' — ' . ($m->end_date ? Field::formatDate($m->end_date, 'date') : 'seterusnya'),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('contract_type', 'Jenis')->type('select')->options(Contract::TYPES),
            Field::make('end_date', 'Berakhir')->type('date'),
            Field::make('status', 'Status')->type('select')->options(Contract::STATUSES)->badge(Contract::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('contract_type', 'Jenis Kontrak')->type('select')->options(Contract::TYPES),
            Field::make('contract_number', 'Nomor Kontrak'),
            Field::make('start_date', 'Mulai')->type('date'),
            Field::make('end_date', 'Berakhir')->type('date'),
            Field::make('days_left', 'Sisa Waktu')->value(fn ($m) => self::leftLabel($m)),
            Field::make('status', 'Status')->type('select')->options(Contract::STATUSES)->badge(Contract::TONES),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('reminded_at', 'Pengingat Terakhir')->type('date'),
            Field::make('created_by', 'Dibuat oleh')->value(fn ($m) => $m->created_by ? User::find($m->created_by)?->name : null),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function formFields(): array
    {
        return [
            Field::make('employee_id', 'Karyawan')->type('select')->required()->remote()->on('create')
                ->help('Kontrak aktif terbaru menyinkronkan status kepegawaian karyawan'),
            Field::make('contract_type', 'Jenis Kontrak')->type('select')->options(Contract::TYPES)->required()->default('PKWT'),
            Field::make('contract_number', 'Nomor Kontrak')->max(50),
            Field::make('start_date', 'Tanggal Mulai')->type('date')->required()->default(now()->toDateString()),
            Field::make('end_date', 'Tanggal Berakhir')->type('date')->showIf('contract_type', '!=', 'PKWTT')
                ->help('Kosongkan untuk kontrak tanpa batas waktu'),
            Field::make('status', 'Status')->type('select')->options(Contract::STATUSES)->default('ACTIVE')->on('edit'),
            Field::make('file', 'Dokumen Kontrak')->type('file')->help('pdf, jpg, png — opsional'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    public function options(string $field, string $q): array
    {
        if ($field !== 'employee_id') return [];
        return self::searchOptions(HrEmployee::where('is_active', true), $q, 'full_name', 50,
            fn ($e) => $e->full_name . ($e->employee_code ? ' (' . $e->employee_code . ')' : ''), ['employee_code']);
    }

    public function routes(): array
    {
        return [
            'store'   => ['absensi.contracts.store', fn (array $data) => [$data['employee_id'] ?? 0]],
            'update'  => 'absensi.contracts.update',
            'destroy' => 'absensi.contracts.destroy',
        ];
    }
}

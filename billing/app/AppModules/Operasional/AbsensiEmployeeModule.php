<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\HrAttendanceRecord;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrOfficeLocation;
use App\Models\HrPosition;
use App\Models\HrShift;
use App\Models\User;
use App\Services\AbsensiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Karyawan (AbsensiDataController::employees): data absensi user billing wajib absen.
 * Ubah = employees.update (nama & akun tetap di Manajemen User). Rekam wajah (kamera) tetap di
 * WebView; di sini hanya ambang & reset data wajah.
 */
class AbsensiEmployeeModule extends OperasionalModule
{
    private static ?Request $synced = null;

    public function key(): string { return 'absensi-employees'; }
    public function menuRoutes(): array { return ['absensi.employees.index']; }
    public function title(): string { return 'Karyawan'; }
    public function icon(): string { return 'fa-id-badge'; }

    public function query(User $user, Request $request): Builder
    {
        // Web menyinkronkan profil karyawan dari user billing tiap membuka daftar.
        if (self::$synced !== $request && $request->route('id') === null) {
            self::$synced = $request;
            AbsensiService::syncProfiles();
        }
        return HrEmployee::with(['user.roles', 'shift', 'officeLocation', 'faceProfile', 'department', 'position'])
            ->orderByDesc('is_active')->orderBy('full_name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['full_name' => 'Nama', 'last_active_at' => 'Terakhir aktif']; }
    public function searchable(): array { return ['full_name', 'employee_code', 'phone', 'user.username', 'user.email']; }

    public function filters(): array
    {
        return [
            Field::make('role', 'Role')->type('select')
                ->options(fn () => array_combine(AbsensiService::effectiveRoles(), AbsensiService::effectiveRoles()) ?: [])
                ->apply(fn ($q, $v) => $q->whereHas('user', fn ($u) => $u->role($v))),
            Field::make('shift_id', 'Shift')->type('select')
                ->options(fn () => ['none' => 'Tanpa shift'] + HrShift::orderBy('start_time')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $v === 'none' ? $q->whereNull('shift_id') : $q->where('shift_id', $v)),
            Field::make('office_location_id', 'Lokasi Kantor')->type('select')
                ->options(fn () => HrOfficeLocation::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('status', 'Status')->type('select')
                ->options(['active' => 'Wajib absen', 'inactive' => 'Dibebaskan', 'ineligible' => 'Role/akun tidak wajib'])
                ->apply(fn ($q, $v) => match ($v) {
                    'active'     => $q->attending(),
                    'inactive'   => $q->where('is_active', false),
                    'ineligible' => $q->where('is_active', true)->whereNotIn('id', HrEmployee::attending()->select('id')),
                    default      => null,
                }),
            // Kehadiran hari ini (AbsensiService::todaySummary) — tujuan kartu dashboard absensi.
            Field::make('today', 'Kehadiran hari ini')->type('select')
                ->options(['present' => 'Sudah check-in', 'absent' => 'Belum absen', 'checked_out' => 'Sudah pulang', 'on_leave' => 'Izin / cuti'])
                ->apply(function ($q, $v) {
                    $day = [now()->startOfDay(), now()->endOfDay()];
                    $rec = fn (string $type) => HrAttendanceRecord::where('attendance_type', $type)->whereBetween('captured_at', $day)->select('employee_id');
                    $leave = fn () => HrLeaveRequest::where('status', 'APPROVED')
                        ->whereDate('date_start', '<=', $day[0])->whereDate('date_end', '>=', $day[0])->select('employee_id');
                    match ($v) {
                        'present'     => $q->whereIn('id', $rec('CHECK_IN')),
                        'checked_out' => $q->whereIn('id', $rec('CHECK_OUT')),
                        'on_leave'    => $q->whereIn('id', $leave()),
                        'absent'      => $q->attending()->whereNotIn('id', $rec('CHECK_IN'))->whereNotIn('id', $leave()),
                        default       => null,
                    };
                }),
            Field::make('face', 'Wajah')->type('select')->options(['enrolled' => 'Sudah direkam', 'missing' => 'Belum direkam'])
                ->apply(fn ($q, $v) => $v === 'enrolled' ? $q->has('faceProfile') : ($v === 'missing' ? $q->doesntHave('faceProfile') : null)),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->full_name,
            'subtitle' => trim(($model->employee_code ? $model->employee_code . ' · ' : '') . $model->role_label),
            'badge'    => !$model->is_active ? ['label' => 'Dibebaskan', 'tone' => 'neutral']
                : ($model->faceProfile ? ['label' => 'Wajah OK', 'tone' => 'success'] : ['label' => 'Belum rekam wajah', 'tone' => 'warning']),
            'meta'     => ($model->shift?->name ?? 'Tanpa shift') . ' · ' . ($model->officeLocation?->name ?? 'Tanpa lokasi'),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('full_name', 'Nama'),
            Field::make('employee_code', 'Kode'),
            Field::make('shift', 'Shift')->value(fn ($m) => $m->shift?->name),
            Field::make('office', 'Lokasi')->value(fn ($m) => $m->officeLocation?->name),
            Field::make('is_active', 'Wajib Absen')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('full_name', 'Nama'),
            Field::make('employee_code', 'Kode Karyawan'),
            Field::make('roles', 'Role')->value(fn ($m) => $m->role_label),
            Field::make('phone', 'No. HP / WhatsApp')->type('phone'),
            Field::make('title', 'Jabatan'),
            Field::make('department', 'Departemen')->value(fn ($m) => $m->department?->name),
            Field::make('position', 'Jabatan (master)')->value(fn ($m) => $m->position?->name),
            Field::make('manager', 'Atasan Langsung')->value(fn ($m) => $m->manager?->full_name),
            Field::make('shift', 'Shift')->value(fn ($m) => $m->shift?->name),
            Field::make('office', 'Lokasi Kantor')->value(fn ($m) => $m->officeLocation?->name),
            Field::make('hr_group', 'Kelompok Persetujuan'),
            Field::make('coordinator_level', 'Koordinator')->type('select')->options(HrEmployee::COORDINATOR_LEVELS),
            Field::make('employment_status', 'Status Kerja')->type('select')->options(HrEmployee::EMPLOYMENT_STATUSES),
            Field::make('joined_at', 'Tanggal Masuk')->type('date'),
            Field::make('contract_end_date', 'Akhir Kontrak')->type('date'),
            Field::make('leave_balance', 'Jatah Cuti / Tahun')->type('number'),
            Field::make('face', 'Data Wajah')->value(fn ($m) => $m->faceProfile
                ? 'Terekam · ambang ' . $m->faceProfile->confidence_threshold : 'Belum direkam'),
            Field::make('is_active', 'Wajib Absen')->type('toggle'),
            Field::make('last_active_at', 'Terakhir Aktif')->type('datetime'),
        ];
    }

    /** Nama input = modal edit di absensi/employees/index.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('employee_code', 'Kode Karyawan')->max(50),
            Field::make('phone', 'No. HP / WhatsApp (notifikasi)')->type('phone')->max(30),
            Field::make('title', 'Jabatan')->max(191),
            Field::make('shift_id', 'Shift')->type('select')->options(fn () => HrShift::orderBy('start_time')->pluck('name', 'id')->all()),
            Field::make('office_location_id', 'Lokasi Kantor')->type('select')->options(fn () => HrOfficeLocation::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('department_id', 'Departemen')->type('select')->options(fn () => HrDepartment::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('position_id', 'Jabatan (master)')->type('select')->options(fn () => HrPosition::orderByDesc('level')->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('manager_id', 'Atasan Langsung')->type('select')->options(fn () => HrEmployee::orderBy('full_name')->pluck('full_name', 'id')->all()),
            Field::make('hr_group', 'Kelompok Persetujuan')->type('select')
                ->options(fn () => AbsensiService::availableRoles()->mapWithKeys(fn ($r) => [$r => $r])->all())
                ->help('Kosong = mengikuti role'),
            Field::make('coordinator_level', 'Koordinator')->type('select')->options(HrEmployee::COORDINATOR_LEVELS),
            Field::make('employment_status', 'Status Kerja')->type('select')->options(HrEmployee::EMPLOYMENT_STATUSES)->default('TETAP'),
            Field::make('joined_at', 'Tanggal Masuk')->type('date'),
            Field::make('contract_end_date', 'Akhir Kontrak')->type('date'),
            Field::make('leave_balance', 'Jatah Cuti / Tahun')->type('number')->min(0)->max(365),
            Field::make('is_active', 'Wajib Absen')->type('toggle')->help('Nonaktifkan untuk membebaskan user ini'),
        ];
    }

    public function formFieldsFor(string $mode): array
    {
        return $mode === 'edit' ? $this->formFields() : [];
    }

    public function routes(): array
    {
        return ['update' => 'absensi.employees.update'];
    }

    public function actions(): array
    {
        $ctx = $this->contextModel();
        $hasFace = fn ($m) => !$m || $m->faceProfile !== null;
        return [
            Action::make('face-threshold', 'Ambang Wajah')->route('absensi.employees.face.update')->method('PUT')->icon('fa-sliders')->tone('neutral')
                ->visible($hasFace)
                ->fields([Field::make('confidence_threshold', 'Ambang Verifikasi Wajah')->type('number')->required()->min(0.3)->max(0.9)
                    ->default($ctx?->faceProfile?->confidence_threshold !== null ? (float) $ctx->faceProfile->confidence_threshold : null)
                    ->help('0,3 – 0,9 (makin kecil makin ketat)')]),
            Action::make('face-reset', 'Hapus Data Wajah')->route('absensi.employees.face.destroy')->method('DELETE')->icon('fa-trash')->tone('danger')
                ->visible($hasFace)
                ->confirm('Hapus data wajah? Karyawan perlu rekam wajah ulang.'),
        ];
    }
}

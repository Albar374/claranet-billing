<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Operasional\Hr\Offboarding;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Offboarding: proses resign/PHK/kontrak habis — checklist, pengembalian aset, settlement
 * (gaji terakhir, kasbon, sisa cuti). Mulai = absensi.offboarding.store (POST absensi/karyawan/{employee}/offboarding),
 * perbarui checklist/aset = absensi.offboarding.update, Selesai / Batalkan = *.complete.update / *.cancel.update.
 * Logika (OffboardingService, B4) identik web. Kontrak: docs/hr-finance-v2-contract.md §7.
 */
class AbsensiOffboardingModule extends OperasionalModule
{
    public function key(): string { return 'hr-offboarding'; }
    public function menuRoutes(): array { return ['absensi.offboarding.index']; }
    public function title(): string { return 'Offboarding'; }
    public function icon(): string { return 'fa-person-walking-arrow-right'; }

    public function query(User $user, Request $request): Builder
    {
        return Offboarding::with('employee')
            ->orderByRaw("status = 'PROCESS' DESC")
            ->orderByDesc('last_working_date');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['last_working_date' => 'Hari kerja terakhir', 'created_at' => 'Dibuat']; }
    public function searchable(): array { return ['reason', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Offboarding::STATUSES),
            Field::make('type', 'Jenis')->type('select')->options(Offboarding::TYPES),
        ];
    }

    private static function progress(Model $m): string
    {
        $list = collect(is_array($m->checklist) ? $m->checklist : []);
        $assets = collect(is_array($m->assets) ? $m->assets : []);
        $out = 'Checklist ' . $list->where('done', true)->count() . '/' . $list->count();
        if ($assets->isNotEmpty()) $out .= ' · aset kembali ' . $assets->where('returned', true)->count() . '/' . $assets->count();
        return $out;
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->employee?->full_name ?? '-',
            'subtitle' => (Offboarding::TYPES[$m->type] ?? $m->type) . ' · hari terakhir ' . Field::formatDate($m->last_working_date, 'date'),
            'badge'    => self::statusBadge($m->status, Offboarding::STATUSES, Offboarding::TONES),
            'meta'     => self::progress($m),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('type', 'Jenis')->type('select')->options(Offboarding::TYPES),
            Field::make('last_working_date', 'Hari Terakhir')->type('date'),
            Field::make('status', 'Status')->type('select')->options(Offboarding::STATUSES)->badge(Offboarding::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('type', 'Jenis')->type('select')->options(Offboarding::TYPES),
            Field::make('status', 'Status')->type('select')->options(Offboarding::STATUSES)->badge(Offboarding::TONES),
            Field::make('notice_date', 'Tanggal Pemberitahuan')->type('date'),
            Field::make('last_working_date', 'Hari Kerja Terakhir')->type('date'),
            Field::make('reason', 'Alasan')->type('textarea'),
            Field::make('progress', 'Progres')->value(fn ($m) => self::progress($m)),
            Field::make('created_by', 'Dibuat oleh')->value(fn ($m) => $m->created_by ? User::find($m->created_by)?->name : null),
            Field::make('completed_by', 'Diselesaikan oleh')->value(fn ($m) => $m->completed_by ? User::find($m->completed_by)?->name : null),
            Field::make('completed_at', 'Selesai')->type('datetime'),
        ];
    }

    /** Settlement terkini dari service (B4) bila tersedia, fallback snapshot kolom settlement. */
    private static function settlement(Model $m): array
    {
        if ($m->status === 'PROCESS' && class_exists(\App\Services\OffboardingService::class)) {
            try {
                $real = \App\Models\HrOffboarding::class;
                $model = class_exists($real) ? $real::find($m->id) : null;
                if ($model) {
                    $s = app(\App\Services\OffboardingService::class)->settlement($model);
                    if (is_array($s)) return $s;
                }
            } catch (\Throwable) {
                // jatuh ke snapshot
            }
        }
        return is_array($m->settlement) ? $m->settlement : [];
    }

    public function detail(Model $m): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $m)];
        $sections = [];

        $chk = collect(is_array($m->checklist) ? $m->checklist : [])
            ->map(fn ($c) => self::line((string) ($c['label'] ?? $c['key'] ?? '-'), !empty($c['done']) ? '✓ Selesai' : 'Belum'))->values()->all();
        if ($chk) $sections[] = ['title' => 'Checklist', 'fields' => $chk];

        $assets = collect(is_array($m->assets) ? $m->assets : [])
            ->map(fn ($a) => self::line(($a['name'] ?? '-') . ' × ' . self::num($a['qty'] ?? 1), !empty($a['returned']) ? '✓ Dikembalikan' : 'Belum kembali'))->values()->all();
        if ($assets) $sections[] = ['title' => 'Aset Dipegang', 'fields' => $assets];

        $s = self::settlement($m);
        $rows = [];
        $last = $s['last_salary'] ?? null;
        if (is_array($last) && isset($last['net'])) $rows[] = ['label' => 'Perkiraan gaji terakhir (bersih)', 'value' => (float) $last['net'], 'display' => self::rupiah($last['net'])];
        elseif (is_numeric($last)) $rows[] = ['label' => 'Perkiraan gaji terakhir (bersih)', 'value' => (float) $last, 'display' => self::rupiah($last)];
        if (isset($s['loan_outstanding'])) $rows[] = ['label' => 'Sisa kasbon', 'value' => (float) $s['loan_outstanding'], 'display' => self::rupiah($s['loan_outstanding'])];
        if (isset($s['leave_remaining'])) $rows[] = self::line('Sisa cuti tahunan', self::num($s['leave_remaining']) . ' hari');
        if (isset($s['leave_compensation'])) $rows[] = ['label' => 'Kompensasi sisa cuti', 'value' => (float) $s['leave_compensation'], 'display' => self::rupiah($s['leave_compensation'])];
        if ($rows) $sections[] = ['title' => 'Penyelesaian (Settlement)', 'fields' => $rows];

        if ($sections) $out['sections'] = $sections;
        return $out;
    }

    /** Mulai offboarding (create): field form web absensi.offboarding.store. */
    public function formFields(): array
    {
        return [
            Field::make('employee_id', 'Karyawan')->type('select')->required()->remote(),
            Field::make('type', 'Jenis')->type('select')->options(Offboarding::TYPES)->required()->default('RESIGN'),
            Field::make('notice_date', 'Tanggal Pemberitahuan')->type('date')->required()->default(now()->toDateString()),
            Field::make('last_working_date', 'Hari Kerja Terakhir')->type('date')->required()
                ->help('Gaji terakhir otomatis diprorata sampai tanggal ini'),
            Field::make('reason', 'Alasan')->type('textarea'),
        ];
    }

    public function formFieldsFor(string $mode): array
    {
        return $mode === 'create' ? $this->formFields() : [];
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
            'store' => ['absensi.offboarding.store', fn (array $data) => [$data['employee_id'] ?? 0]],
            'show'  => 'absensi.offboarding.show',
        ];
    }

    /** Field toggle per item checklist & aset baris yang sedang dibuka. */
    private function progressFields(?Model $ctx): array
    {
        $fields = [];
        foreach (is_array($ctx?->checklist) ? $ctx->checklist : [] as $i => $c) {
            $fields[] = Field::make('chk_' . $i, (string) ($c['label'] ?? $c['key'] ?? 'Item ' . ($i + 1)))->type('toggle')->default(!empty($c['done']));
        }
        foreach (is_array($ctx?->assets) ? $ctx->assets : [] as $i => $a) {
            $fields[] = Field::make('asset_' . $i, 'Aset kembali: ' . ($a['name'] ?? '-') . ' × ' . self::num($a['qty'] ?? 1))->type('toggle')->default(!empty($a['returned']));
        }
        return $fields;
    }

    public function actions(): array
    {
        $ctx = $this->contextModel();
        $process = fn ($m) => !$m || $m->status === 'PROCESS';

        return [
            // Checklist & aset dikirim utuh (list {key,label,done} / {item_id,name,qty,returned}) seperti form web.
            Action::make('progress', 'Perbarui Checklist')->route('absensi.offboarding.update')->method('PUT')->icon('fa-list-check')->tone('primary')
                ->visible($process)
                ->fields($this->progressFields($ctx))
                ->fieldValues(function ($m) {
                    $v = [];
                    foreach (is_array($m->checklist) ? $m->checklist : [] as $i => $c) $v['chk_' . $i] = !empty($c['done']);
                    foreach (is_array($m->assets) ? $m->assets : [] as $i => $a) $v['asset_' . $i] = !empty($a['returned']);
                    return $v;
                })
                ->input(function ($m, array $data) {
                    $on = fn ($k, $old) => array_key_exists($k, $data) ? filter_var($data[$k], FILTER_VALIDATE_BOOLEAN) : (bool) $old;
                    $checklist = [];
                    foreach (is_array($m?->checklist) ? $m->checklist : [] as $i => $c) {
                        $checklist[] = array_merge($c, ['done' => $on('chk_' . $i, $c['done'] ?? false)]);
                    }
                    $assets = [];
                    foreach (is_array($m?->assets) ? $m->assets : [] as $i => $a) {
                        $assets[] = array_merge($a, ['returned' => $on('asset_' . $i, $a['returned'] ?? false)]);
                    }
                    // chk_*/asset_* mentah ikut terkirim tapi diabaikan web; yang dipakai checklist & assets.
                    return ['checklist' => $checklist, 'assets' => $assets];
                }),
            Action::make('complete', 'Selesaikan')->route('absensi.offboarding.complete.update')->icon('fa-flag-checkered')->tone('success')
                ->visible($process)
                ->confirm('Selesaikan offboarding? Karyawan dinonaktifkan. Semua checklist & aset harus sudah selesai.'),
            Action::make('cancel', 'Batalkan')->route('absensi.offboarding.cancel.update')->icon('fa-ban')->tone('danger')
                ->visible($process)
                ->confirm('Batalkan offboarding? Tanggal resign & akhir kontrak dikembalikan seperti sebelumnya.'),
        ];
    }
}

<?php

namespace App\Services;

use App\Models\HrEmployee;
use App\Models\HrEmployeeContract;
use App\Models\HrOffboarding;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Resign / offboarding karyawan (docs/hr-finance-v2-contract.md §7):
 * start → (checklist & pengembalian aset) → complete, atau cancel (data dikembalikan).
 * Gaji terakhir diprorata otomatis oleh PayrollCalculator lewat contract_end_date = hari kerja terakhir.
 */
class OffboardingService
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    public function start(HrEmployee $e, array $data, User $by): HrOffboarding
    {
        if (HrOffboarding::where('employee_id', $e->id)->where('status', 'PROCESS')->exists()) {
            throw ValidationException::withMessages(['type' => "Offboarding {$e->full_name} masih diproses — selesaikan atau batalkan dulu."]);
        }
        $notice = Carbon::parse($data['notice_date'] ?? today())->startOfDay();
        $last   = Carbon::parse($data['last_working_date'])->startOfDay();
        if ($last->lt($notice)) {
            throw ValidationException::withMessages(['last_working_date' => 'Hari kerja terakhir tidak boleh sebelum tanggal pemberitahuan.']);
        }

        $checklist = collect(HrOffboarding::DEFAULT_CHECKLIST)
            ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'done' => false])->values()->all();

        $o = DB::transaction(function () use ($e, $data, $by, $notice, $last, $checklist) {
            $o = HrOffboarding::create([
                'employee_id'       => $e->id,
                'type'              => $data['type'],
                'notice_date'       => $notice->toDateString(),
                'last_working_date' => $last->toDateString(),
                'reason'            => $data['reason'] ?? null,
                'status'            => 'PROCESS',
                'checklist'         => $checklist,
                'assets'            => self::assetSnapshot($e),
                'settlement'        => ['prev' => [
                    'resigned_at'       => $e->resigned_at?->toDateString(),
                    'contract_end_date' => $e->contract_end_date?->toDateString(),
                ]],
                'created_by'        => $by->id,
            ]);

            $e->forceFill([
                'resigned_at'       => $last->toDateString(),
                'contract_end_date' => $last->toDateString(),
            ])->save();

            return $o;
        });

        EmployeeDataService::history($e, 'RESIGN', null, HrOffboarding::TYPES[$o->type] ?? $o->type,
            'Hari kerja terakhir ' . $last->translatedFormat('d M Y') . ($o->reason ? ' — ' . $o->reason : ''), $last);
        $this->syncPayroll($e);
        $this->refreshSettlement($o);
        $this->log('START_OFFBOARDING', $o, "Mulai offboarding {$e->full_name} ({$o->type_label}), hari terakhir {$last->format('d/m/Y')}");

        return $o->fresh();
    }

    /** Snapshot aset inventaris yang dipegang user karyawan (qty > 0). */
    public static function assetSnapshot(HrEmployee $e): array
    {
        if (!$e->user_id) return [];
        try {
            return UserItemHolding::with('item')->where('user_id', $e->user_id)->where('qty', '>', 0)->get()
                ->map(fn ($h) => [
                    'item_id'  => (int) $h->inventory_item_id,
                    'name'     => $h->item?->name ?? ('Barang #' . $h->inventory_item_id),
                    'qty'      => (int) $h->qty,
                    'returned' => false,
                ])->values()->all();
        } catch (\Throwable $ex) {
            Log::warning('Offboarding: snapshot aset gagal: ' . $ex->getMessage());
            return [];
        }
    }

    /**
     * Perbarui status checklist / aset. Input: list {key|index, done} & {item_id|index, returned}
     * (nilai boolean atau "1"/"0"/"true"). Label & item tetap dari data tersimpan.
     */
    public function updateProgress(HrOffboarding $o, ?array $checklist, ?array $assets, User $by, ?string $reason = null): HrOffboarding
    {
        $this->assertProcess($o);
        $bool = fn ($v) => filter_var($v, FILTER_VALIDATE_BOOLEAN);

        $items = $o->checklist ?? [];
        if (is_array($checklist)) {
            $byKey = collect($checklist)->filter(fn ($c) => is_array($c) && isset($c['key']))->keyBy('key');
            foreach ($items as $i => $c) {
                $in = $byKey->get($c['key'] ?? '') ?? ($checklist[$i] ?? null);
                if (is_array($in) && array_key_exists('done', $in)) {
                    $items[$i]['done'] = $bool($in['done']);
                }
            }
        }

        $list = $o->assets ?? [];
        if (is_array($assets)) {
            $byItem = collect($assets)->filter(fn ($a) => is_array($a) && isset($a['item_id']))->keyBy(fn ($a) => (string) $a['item_id']);
            foreach ($list as $i => $a) {
                $in = $byItem->get((string) ($a['item_id'] ?? '')) ?? ($assets[$i] ?? null);
                if (is_array($in) && array_key_exists('returned', $in)) {
                    $list[$i]['returned'] = $bool($in['returned']);
                }
            }
        }

        $o->checklist = array_values($items);
        $o->assets = array_values($list);
        if ($reason !== null) {
            $o->reason = $reason;
        }
        $o->save();
        $this->log('UPDATE_OFFBOARDING', $o, "Checklist offboarding {$o->employee?->full_name} diperbarui ({$o->progress}%)");

        return $o;
    }

    /** Ringkasan settlement akhir; aman bila service gaji/kasbon belum tersedia. */
    public function settlement(HrOffboarding $o): array
    {
        $e = $o->employee;
        $last = $o->last_working_date ?? today();
        $out = [
            'last_salary'        => null,
            'loan_outstanding'   => 0.0,
            'leave_remaining'    => 0,
            'leave_compensation' => 0.0,
            'daily_wage'         => 0.0,
            'calculated_at'      => now()->toIso8601String(),
        ];
        if (!$e) return $out;

        // Gaji terakhir: periode REGULAR yang memuat hari kerja terakhir, dari awal periode s/d hari terakhir.
        try {
            if (method_exists(PayrollService::class, 'previewEmployee')) {
                $start = self::periodStartFor($last);
                $res = app(PayrollService::class)->previewEmployee($e, $start->toDateString(), $last->toDateString());
                if (is_array($res)) {
                    $out['last_salary'] = [
                        'start'            => $start->toDateString(),
                        'end'              => $last->toDateString(),
                        'scheduled_days'   => $res['scheduled_days'] ?? null,
                        'present_days'     => $res['present_days'] ?? null,
                        'gross'            => (float) ($res['gross'] ?? 0),
                        'total_deductions' => (float) ($res['total_deductions'] ?? 0),
                        'net'              => (float) ($res['net'] ?? 0),
                    ];
                }
            }
        } catch (\Throwable $ex) {
            Log::warning('Offboarding: preview gaji gagal: ' . $ex->getMessage());
        }

        try {
            if (class_exists(\App\Services\HrLoanService::class) && method_exists(\App\Services\HrLoanService::class, 'outstanding')) {
                $out['loan_outstanding'] = (float) \App\Services\HrLoanService::outstanding($e);
            }
        } catch (\Throwable $ex) {
            Log::warning('Offboarding: kasbon gagal dihitung: ' . $ex->getMessage());
        }

        try {
            $remaining = (int) (LeaveBalanceService::summary($e, (int) $last->year)['remaining'] ?? 0);
            $out['leave_remaining'] = $remaining;
            $profile = $e->salaryProfile;
            $daily = 0.0;
            if ($profile) {
                $daily = $profile->salary_type === 'DAILY'
                    ? (float) $profile->daily_rate
                    : round((float) $profile->base_salary / 25);
            }
            $out['daily_wage'] = $daily;
            $out['leave_compensation'] = round(max(0, $remaining) * $daily);
        } catch (\Throwable $ex) {
            Log::warning('Offboarding: saldo cuti gagal dihitung: ' . $ex->getMessage());
        }

        return $out;
    }

    /** Hitung ulang settlement dan simpan (key "prev" dipertahankan). */
    public function refreshSettlement(HrOffboarding $o): HrOffboarding
    {
        try {
            $prev = ($o->settlement ?? [])['prev'] ?? null;
            $o->settlement = $this->settlement($o) + ['prev' => $prev];
            $o->save();
        } catch (\Throwable $ex) {
            Log::warning('Offboarding: settlement gagal: ' . $ex->getMessage());
        }
        return $o;
    }

    public function complete(HrOffboarding $o, User $by): HrOffboarding
    {
        $this->assertProcess($o);

        $undone = collect($o->checklist ?? [])->reject(fn ($c) => !empty($c['done']))->pluck('label')
            ->merge(collect($o->assets ?? [])->reject(fn ($a) => !empty($a['returned']))->map(fn ($a) => 'Aset: ' . ($a['name'] ?? '-')));
        if ($undone->isNotEmpty()) {
            throw ValidationException::withMessages(['status' => 'Offboarding belum bisa diselesaikan — belum selesai: ' . $undone->implode(', ') . '.']);
        }

        $e = $o->employee;
        $disableAccount = collect($o->checklist ?? [])->contains(fn ($c) => ($c['key'] ?? '') === 'account' && !empty($c['done']));

        DB::transaction(function () use ($o, $e, $by, $disableAccount) {
            if ($e) {
                $e->forceFill(['is_active' => false])->save();
                if (Schema::hasTable('hr_employee_contracts')) {
                    HrEmployeeContract::where('employee_id', $e->id)->where('status', 'ACTIVE')->update(['status' => 'ENDED']);
                }
                // Nonaktifkan login hanya bila kolom status user ada & item checklist dicentang.
                if ($disableAccount && $e->user && Schema::hasColumn('users', 'is_active')) {
                    $e->user->forceFill(['is_active' => false])->save();
                    try {
                        if (method_exists($e->user, 'tokens')) {
                            $e->user->tokens()->delete();
                        }
                    } catch (\Throwable) {
                        // abaikan
                    }
                }
            }
            $o->forceFill([
                'status'       => 'DONE',
                'completed_by' => $by->id,
                'completed_at' => now(),
            ])->save();
        });

        $this->syncPayroll($e);
        $this->refreshSettlement($o);
        $this->log('COMPLETE_OFFBOARDING', $o, "Offboarding {$e?->full_name} selesai" . ($disableAccount ? ' (akun login dinonaktifkan)' : ''));

        return $o->fresh();
    }

    public function cancel(HrOffboarding $o, User $by, ?string $note = null): HrOffboarding
    {
        $this->assertProcess($o);
        $e = $o->employee;
        $prev = ($o->settlement ?? [])['prev'] ?? [];

        DB::transaction(function () use ($o, $e, $prev) {
            if ($e) {
                $e->forceFill([
                    'resigned_at'       => $prev['resigned_at'] ?? null,
                    'contract_end_date' => $prev['contract_end_date'] ?? null,
                ])->save();
            }
            $o->forceFill(['status' => 'CANCELLED'])->save();
        });

        if ($e) {
            EmployeeDataService::history($e, 'RESIGN', $o->type_label, 'Dibatalkan', $note ?: 'Offboarding dibatalkan');
        }
        $this->syncPayroll($e);
        $this->log('CANCEL_OFFBOARDING', $o, "Offboarding {$e?->full_name} dibatalkan");

        return $o->fresh();
    }

    /** Awal periode gaji REGULAR yang memuat tanggal (mengikuti cutoff penggajian). */
    public static function periodStartFor(Carbon $date): Carbon
    {
        $cutoff = PayrollService::cutoffDay();
        $month = $date->copy()->startOfMonth();
        if ($cutoff > 0 && $date->day > $cutoff) {
            $month->addMonthNoOverflow();
        }
        try {
            [$start] = PayrollService::periodRange($month->format('Y-m'));
            return Carbon::parse($start)->startOfDay();
        } catch (\Throwable) {
            return $date->copy()->startOfMonth();
        }
    }

    /** Tanggal resign / akhir kontrak berubah → hitung ulang slip DRAFT karyawan (tidak pernah menggagalkan). */
    private function syncPayroll(?HrEmployee $e): void
    {
        if (!$e) return;
        try {
            if (method_exists(PayrollService::class, 'recalculateEmployeeDrafts')) {
                app(PayrollService::class)->recalculateEmployeeDrafts($e->fresh());
            }
        } catch (\Throwable $ex) {
            Log::warning('Offboarding: sinkron slip gaji gagal: ' . $ex->getMessage());
        }
    }

    private function assertProcess(HrOffboarding $o): void
    {
        if ($o->status !== 'PROCESS') {
            throw ValidationException::withMessages(['status' => 'Offboarding ini sudah ' . strtolower($o->status_label) . '.']);
        }
    }

    private function log(string $action, HrOffboarding $o, string $description): void
    {
        try {
            $this->absensi->audit($action, 'OFFBOARDING', $o->id, ['employee_id' => $o->employee_id, 'status' => $o->status, 'type' => $o->type]);
        } catch (\Throwable $e) {
            Log::warning('Offboarding audit gagal: ' . $e->getMessage());
        }
        ActivityLogger::log('hr', strtolower($action), $description, [
            'subject_type' => HrOffboarding::class,
            'subject_id'   => $o->id,
            'metadata'     => ['employee_id' => $o->employee_id, 'status' => $o->status],
        ]);
    }
}

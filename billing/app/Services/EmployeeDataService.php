<?php

namespace App\Services;

use App\Models\HrEmployee;
use App\Models\HrEmployeeContract;
use App\Models\HrEmployeeDocument;
use App\Models\HrEmployeeHistory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Data kepegawaian (docs/hr-finance-v2-contract.md §7): sinkron kontrak → hr_employees,
 * riwayat manual, dan pengingat kontrak / dokumen yang akan berakhir.
 */
class EmployeeDataService
{
    public const FILE_DIR_CONTRACT = 'hr/contracts';
    public const FILE_DIR_DOCUMENT = 'hr/documents';

    public function __construct(private HrNotifier $notifier)
    {
    }

    /** Catat riwayat (diam bila tabel belum ada / gagal). */
    public static function history(HrEmployee|int $employee, string $type, ?string $old, ?string $new, ?string $notes = null, Carbon|string|null $date = null): void
    {
        try {
            if (!Schema::hasTable('hr_employee_histories')) return;
            HrEmployeeHistory::create([
                'employee_id'    => $employee instanceof HrEmployee ? $employee->id : $employee,
                'change_type'    => $type,
                'effective_date' => $date ? Carbon::parse($date)->toDateString() : today()->toDateString(),
                'old_value'      => $old !== null ? mb_substr($old, 0, 255) : null,
                'new_value'      => $new !== null ? mb_substr($new, 0, 255) : null,
                'notes'          => $notes !== null ? mb_substr($notes, 0, 255) : null,
                'created_by'     => auth()->id(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Riwayat karyawan gagal dicatat: ' . $e->getMessage());
        }
    }

    /**
     * Kontrak ACTIVE terbaru → hr_employees.employment_status & contract_end_date.
     * Tanpa kontrak aktif → data karyawan tidak diubah.
     */
    public static function syncContract(HrEmployee $employee): void
    {
        $active = HrEmployeeContract::where('employee_id', $employee->id)->where('status', 'ACTIVE')
            ->orderByDesc('start_date')->orderByDesc('id')->first();
        if (!$active) return;

        $employee->fill([
            'employment_status' => HrEmployeeContract::EMPLOYMENT_STATUS_MAP[$active->contract_type] ?? $employee->employment_status,
            'contract_end_date' => $active->end_date,
        ]);
        if ($employee->isDirty()) {
            $endChanged = $employee->isDirty('contract_end_date');
            $employee->save(); // EmployeeHistoryObserver mencatat perubahan status kerja
            // Akhir kontrak memengaruhi prorata gaji → hitung ulang slip DRAFT.
            if ($endChanged) {
                try {
                    if (method_exists(PayrollService::class, 'recalculateEmployeeDrafts')) {
                        app(PayrollService::class)->recalculateEmployeeDrafts($employee);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Sinkron slip gaji (kontrak) gagal: ' . $e->getMessage());
                }
            }
        }
    }

    /** Ambang pengingat yang berlaku untuk sisa hari (30/14/7/1), null bila > 30 hari. */
    public static function threshold(int $daysLeft): ?int
    {
        foreach (array_reverse(HrEmployeeContract::REMIND_DAYS) as $t) { // 1, 7, 14, 30
            if ($daysLeft <= $t) return $t;
        }
        return null;
    }

    /** Penerima pengingat HR: Edit menu Karyawan / HR (Izin & Cuti) + Administrator. */
    public static function hrRecipients(): Collection
    {
        $users = HrAccess::usersWithEdit('absensi.employees.index')
            ->merge(HrAccess::usersWithEdit(HrAccess::HR_PERMISSION));
        try {
            $users = $users->merge(User::where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->where('name', 'Administrator'))->get());
        } catch (\Throwable) {
            // abaikan
        }
        return $users->filter()->unique('id')->values();
    }

    /**
     * Kirim pengingat kontrak ACTIVE yang berakhir ≤ 30 hari (sekali per ambang 30/14/7/1, dilacak
     * lewat reminded_at) dan dokumen yang kedaluwarsa ≤ 30 hari (pada H-30/14/7/1/0).
     * @return array{contracts:int, documents:int}
     */
    public function sendReminders(): array
    {
        $sent = ['contracts' => 0, 'documents' => 0];
        if (!Schema::hasTable('hr_employee_contracts')) return $sent;

        $today = today();
        $hr = self::hrRecipients();

        $contracts = HrEmployeeContract::with('employee.user')->where('status', 'ACTIVE')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', $today)
            ->whereDate('end_date', '<=', $today->copy()->addDays(30))
            ->get();

        foreach ($contracts as $c) {
            $e = $c->employee;
            if (!$e) continue;
            $left = (int) $today->diffInDays($c->end_date->copy()->startOfDay(), false);
            $now  = self::threshold($left);
            if ($now === null) continue;
            // Ambang saat pengingat terakhir dikirim; kirim lagi hanya bila masuk ambang yang lebih kecil.
            $last = $c->reminded_at
                ? self::threshold((int) $c->reminded_at->copy()->startOfDay()->diffInDays($c->end_date->copy()->startOfDay(), false))
                : null;
            if ($last !== null && $now >= $last) continue;

            $when  = $left <= 0 ? 'hari ini' : ($left === 1 ? 'besok' : "{$left} hari lagi");
            $title = 'Kontrak kerja akan berakhir';
            $bodyHr = "Kontrak {$c->type_label} {$e->full_name}" . ($c->contract_number ? " ({$c->contract_number})" : '')
                . " berakhir {$when} — " . $c->end_date->translatedFormat('d M Y') . '. Perpanjang atau proses offboarding.';
            $urlHr = \Illuminate\Support\Facades\Route::has('absensi.employees.profile')
                ? route('absensi.employees.profile', ['employee' => $e->id, 'tab' => 'kontrak']) : null;

            try {
                $this->notifier->sendMany($hr, 'contract.expiring', $title, $bodyHr, $urlHr, $e->user_id);
                if ($e->user) {
                    $this->notifier->send($e->user, 'contract.expiring', $title,
                        "Kontrak kerja Anda ({$c->type_label}) berakhir {$when} — " . $c->end_date->translatedFormat('d M Y') . '. Hubungi HR untuk informasi perpanjangan.',
                        \Illuminate\Support\Facades\Route::has('absen.employment') ? route('absen.employment') : null);
                }
                $c->forceFill(['reminded_at' => $today->toDateString()])->saveQuietly();
                $sent['contracts']++;
            } catch (\Throwable $ex) {
                Log::warning("Pengingat kontrak #{$c->id} gagal: " . $ex->getMessage());
            }
        }

        if (Schema::hasTable('hr_employee_documents')) {
            $docs = HrEmployeeDocument::with('employee.user')->whereNotNull('expires_at')
                ->whereDate('expires_at', '>=', $today)
                ->whereDate('expires_at', '<=', $today->copy()->addDays(30))
                ->get();
            foreach ($docs as $d) {
                $e = $d->employee;
                if (!$e) continue;
                $left = (int) $today->diffInDays($d->expires_at->copy()->startOfDay(), false);
                if (!in_array($left, [30, 14, 7, 1, 0], true)) continue;
                // Cegah dobel kirim bila scheduler terpanggil dua kali di hari yang sama.
                $key = "hr_doc_reminded:{$d->id}:{$d->expires_at->toDateString()}:{$left}";
                if (!Cache::add($key, 1, now()->addDays(2))) continue;

                $when = $left === 0 ? 'hari ini' : "{$left} hari lagi";
                $title = 'Dokumen karyawan akan kedaluwarsa';
                $urlHr = \Illuminate\Support\Facades\Route::has('absensi.employees.profile')
                    ? route('absensi.employees.profile', ['employee' => $e->id, 'tab' => 'dokumen']) : null;
                try {
                    $this->notifier->sendMany($hr, 'contract.expiring', $title,
                        "{$d->type_label} {$e->full_name}" . ($d->doc_number ? " ({$d->doc_number})" : '') . " kedaluwarsa {$when} — " . $d->expires_at->translatedFormat('d M Y') . '.',
                        $urlHr, $e->user_id);
                    if ($e->user) {
                        $this->notifier->send($e->user, 'contract.expiring', $title,
                            "Dokumen {$d->type_label} Anda kedaluwarsa {$when} — " . $d->expires_at->translatedFormat('d M Y') . '. Perbarui dan serahkan ke HR.',
                            \Illuminate\Support\Facades\Route::has('absen.employment') ? route('absen.employment') : null);
                    }
                    $sent['documents']++;
                } catch (\Throwable $ex) {
                    Log::warning("Pengingat dokumen #{$d->id} gagal: " . $ex->getMessage());
                }
            }
        }

        return $sent;
    }
}

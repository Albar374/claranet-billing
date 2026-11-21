<?php

namespace App\Http\Controllers\Api;

use App\AppModules\Field;
use App\Http\Controllers\Controller;
use App\Models\HrEmployee;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayslip;
use App\Services\HrAccess;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * API aplikasi MySkynet: Slip Gaji milik karyawan yang login (self-service).
 * Hanya slip periode yang sudah DISETUJUI / DIBAYAR yang tampil — slip DRAFT (masih bisa
 * berubah karena absensi) tidak pernah terlihat oleh karyawan. Kontrak: docs/payroll-contract.md.
 */
class StaffPayrollApiController extends Controller
{
    /** Status slip yang boleh dilihat karyawan. */
    public const VISIBLE_STATUSES = ['APPROVED', 'PAID'];

    // ── Daftar slip saya ─────────────────────────────────────────────────────
    public function index(Request $request)
    {
        $employee = $this->employee($request);
        if (!$employee) {
            return response()->json(['data' => []]);
        }

        $items = $this->visibleQuery($employee)->get()
            ->sortByDesc(fn (HrPayslip $s) => ($s->period?->period ?? '') . '|' . str_pad((string) $s->id, 10, '0', STR_PAD_LEFT))
            ->values();

        return response()->json(['data' => $items->map(fn (HrPayslip $s) => self::summary($s))->values()]);
    }

    // ── Detail slip ──────────────────────────────────────────────────────────
    public function show(Request $request, HrPayslip $payslip)
    {
        $payslip = $this->owned($request, $payslip);

        return response()->json(self::detail($payslip));
    }

    // ── PDF slip ─────────────────────────────────────────────────────────────
    public function pdf(Request $request, HrPayslip $payslip)
    {
        $payslip = $this->owned($request, $payslip);
        $payslip->loadMissing(['employee.department', 'employee.position']);

        return Pdf::loadView('absensi.payroll.slip-pdf', [
            'payslip' => $payslip,
            'lines'   => PayrollService::payslipLines($payslip),
            'company' => \App\Http\Controllers\PayrollController::companyInfo(),
        ])->setPaper('a4', 'portrait')->download('slip-gaji-' . ($payslip->slip_number ?: $payslip->id) . '.pdf');
    }

    // ── Bukti potong 1721-A1 (kontrak v2 §10) ────────────────────────────────
    /** Daftar tahun yang punya slip DIBAYAR milik karyawan login, terbaru dulu. */
    public function a1Index(Request $request)
    {
        $employee = $this->employee($request);
        if (!$employee) {
            return response()->json(['data' => []]);
        }

        $years = HrPayslip::with('period')
            ->where('employee_id', $employee->id)
            ->where('status', 'PAID')
            ->get()
            ->map(fn (HrPayslip $s) => (int) substr((string) $s->period?->period, 0, 4))
            ->filter()->unique()->sortDesc()->values();

        $data = $years->map(function (int $year) use ($employee) {
            try {
                $sum = \App\Services\PayrollTax::annualSummary($employee, $year);
            } catch (\Throwable $e) {
                report($e);
                $sum = [];
            }
            $pph = (float) ($sum['pph_dipotong'] ?? 0);

            return [
                'year'         => $year,
                'pph_dipotong' => self::money($pph),
                'pph_display'  => Field::formatMoney($pph),
                'pdf_path'     => '/api/staff/gaji/a1/' . $year . '/pdf',
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    /** PDF bukti potong 1721-A1 tahun tsb milik karyawan login (404 bila tidak ada slip dibayar). */
    public function a1Pdf(Request $request, int $year)
    {
        $employee = $this->employee($request);
        abort_unless($employee && $year >= 2000 && $year <= 2100, 404, 'Bukti potong tidak ditemukan.');
        abort_unless(HrPayslip::where('employee_id', $employee->id)->where('status', 'PAID')
            ->whereHas('period', fn ($q) => $q->where('period', 'like', $year . '-%'))->exists(), 404, 'Bukti potong tidak ditemukan.');

        return \App\Http\Controllers\PayrollController::a1PdfResponse(
            $employee, $year, \App\Services\PayrollTax::annualSummary($employee, $year), true
        );
    }

    // ── Bentuk JSON ──────────────────────────────────────────────────────────
    public static function summary(HrPayslip $s): array
    {
        return [
            'id'           => $s->id,
            'period'       => $s->period?->period,
            'period_label' => self::titleOf($s),
            'status'       => $s->status,
            'status_label' => HrPayrollPeriod::STATUSES[$s->status] ?? $s->status,
            'net'          => self::money($s->net),
            'net_display'  => Field::formatMoney($s->net),
            'paid_at'      => $s->period?->paid_at?->toIso8601String(),
        ];
    }

    public static function detail(HrPayslip $s): array
    {
        $e = $s->employee;

        // Penyesuaian manual HR digabung ke pendapatan (+) / potongan (−) sesuai tandanya.
        $earnings = [];
        foreach ((array) ($s->earnings ?? []) as $line) {
            $earnings[] = self::line($line['label'] ?? ($line['code'] ?? '-'), $line['amount'] ?? 0);
        }
        $deductions = [];
        foreach ((array) ($s->deductions ?? []) as $line) {
            $deductions[] = self::line($line['label'] ?? ($line['code'] ?? '-'), $line['amount'] ?? 0);
        }
        foreach ((array) ($s->adjustments ?? []) as $adj) {
            $amount = (float) ($adj['amount'] ?? 0);
            if ($amount == 0) continue;
            $label = trim((string) ($adj['label'] ?? '')) ?: 'Penyesuaian';
            if ($amount > 0) {
                $earnings[] = self::line($label, $amount);
            } else {
                $deductions[] = self::line($label, abs($amount));
            }
        }

        return [
            'id'           => $s->id,
            'slip_number'  => $s->slip_number,
            'period'       => $s->period?->period,
            'period_label' => self::titleOf($s),
            'status'       => $s->status,
            'status_label' => HrPayrollPeriod::STATUSES[$s->status] ?? $s->status,
            'employee'     => [
                'name'       => $e?->full_name,
                'code'       => $e?->employee_code,
                'title'      => $e?->position?->name ?? $e?->title,
                'department' => $e?->department?->name,
            ],
            'attendance'   => [
                'scheduled_days'    => (int) $s->scheduled_days,
                'present_days'      => (int) $s->present_days,
                'late_count'        => (int) $s->late_count,
                'late_minutes'      => (int) $s->late_minutes,
                'early_leave_count' => (int) $s->early_leave_count,
                'paid_leave_days'   => (int) $s->paid_leave_days,
                'unpaid_leave_days' => (int) $s->unpaid_leave_days,
                'absent_days'       => (int) $s->absent_days,
                'overtime_hours'    => (float) $s->overtime_hours,
            ],
            'earnings'                 => $earnings,
            'deductions'               => $deductions,
            'gross'                    => self::money($s->gross),
            'gross_display'            => Field::formatMoney($s->gross),
            'total_deductions'         => self::money($s->total_deductions),
            'total_deductions_display' => Field::formatMoney($s->total_deductions),
            'net'                      => self::money($s->net),
            'net_display'              => Field::formatMoney($s->net),
            'bank'         => [
                'name'           => $s->bank_name,
                'account_number' => $s->bank_account_number,
                'account_holder' => $s->bank_account_holder,
            ],
            'paid_at'      => $s->period?->paid_at?->toIso8601String(),
            'pdf_path'     => '/api/staff/gaji/' . $s->id . '/pdf',
        ];
    }

    /** Label periode slip; THR/Bonus diberi awalan nama periode ("THR Idul Fitri · Maret 2026"). */
    public static function titleOf(HrPayslip $s): ?string
    {
        $p = $s->period;
        if ($p && ($p->type ?? 'REGULAR') !== 'REGULAR') {
            $name = trim((string) ($p->label ?? '')) ?: (($p->type === 'THR') ? 'THR' : 'Bonus');
            return $name . ' · ' . self::periodLabel($p->period);
        }
        return self::periodLabel($p?->period);
    }

    /** "2026-11" → "November 2026". */
    public static function periodLabel(?string $period): ?string
    {
        if (!$period || !preg_match('/^\d{4}-\d{2}$/', $period)) return $period;

        return Carbon::createFromFormat('Y-m-d', $period . '-01')->locale('id')->translatedFormat('F Y');
    }

    private static function line(string $label, mixed $amount): array
    {
        return ['label' => $label, 'amount' => self::money($amount), 'display' => Field::formatMoney($amount)];
    }

    /** Rupiah bulat (int) agar JSON "4500000", bukan "4500000.00". */
    private static function money(mixed $v): int
    {
        return (int) round((float) $v);
    }

    // ── Hak akses ────────────────────────────────────────────────────────────
    /** Profil karyawan user login (tanpa membuat baru); null bila bukan karyawan / tabel belum ada. */
    private function employee(Request $request): ?HrEmployee
    {
        if (!Schema::hasTable('hr_payslips')) return null;

        return HrAccess::employeeOf($request->user());
    }

    private function visibleQuery(HrEmployee $employee)
    {
        return HrPayslip::with(['period', 'employee.department', 'employee.position'])
            ->where('employee_id', $employee->id)
            ->whereIn('status', self::VISIBLE_STATUSES)
            ->whereHas('period', fn ($q) => $q->whereIn('status', self::VISIBLE_STATUSES));
    }

    /** Slip milik karyawan login & sudah disetujui/dibayar — selain itu 404 (tidak membocorkan keberadaan slip). */
    private function owned(Request $request, HrPayslip $payslip): HrPayslip
    {
        $employee = $this->employee($request);
        abort_unless($employee && (int) $payslip->employee_id === (int) $employee->id, 404, 'Slip gaji tidak ditemukan.');

        $slip = $this->visibleQuery($employee)->whereKey($payslip->id)->first();
        abort_unless($slip, 404, 'Slip gaji tidak ditemukan.');

        return $slip;
    }
}

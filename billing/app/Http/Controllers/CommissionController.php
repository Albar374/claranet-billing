<?php

namespace App\Http\Controllers;

use App\Models\HrCommission;
use App\Models\HrCommissionRule;
use App\Models\HrEmployee;
use App\Models\HrPayrollPeriod;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use App\Services\CommissionService;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menu "Komisi" (HR, kontrak v2 §5/§11): aturan komisi sales (pelanggan baru) & teknisi
 * (tiket selesai) + daftar komisi per karyawan. Baris komisi dibuat/diperbarui oleh
 * CommissionService::sync (dipanggil tombol "Sinkron" & saat hitung slip), diklaim slip
 * REGULAR (earning COMMISSION) dan menjadi PAID saat periode dibayar. HR dapat membatalkan
 * komisi PENDING (CANCELLED).
 */
class CommissionController extends Controller
{
    /** Tipe tiket (tickets.type) yang bisa dipakai filter aturan TICKET_RESOLVED. */
    public const TICKET_TYPES = ['gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan'];

    public function __construct(private AbsensiService $absensi, private PayrollService $payroll)
    {
    }

    public function index(Request $request)
    {
        $tab = $request->input('tab') === 'rules' ? 'rules' : 'list';

        $rules = HrCommissionRule::withCount([
            'commissions',
            'commissions as pending_count' => fn ($q) => $q->where('status', 'PENDING'),
        ])->orderByDesc('is_active')->orderBy('name')->get();

        // Filter daftar komisi: periode gaji (rentang cutoff), karyawan, status, aturan.
        $period = is_string($request->period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $request->period) ? $request->period : null;
        $range  = null;
        if ($period) {
            try {
                $range = PayrollService::periodRange($period);
            } catch (ValidationException) {
                $period = null;
            }
        }
        $status = array_key_exists((string) $request->status, HrCommission::STATUSES) ? (string) $request->status : null;

        $query = HrCommission::with(['employee.department', 'rule', 'payslip.period'])
            ->when($range, fn ($q) => $q->whereBetween('earned_date', [$range[0]->toDateString(), $range[1]->toDateString()]))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', (int) $request->employee_id))
            ->when($request->filled('rule_id'), fn ($q) => $q->where('rule_id', (int) $request->rule_id))
            ->when($status, fn ($q) => $q->where('status', $status));

        $totals = (clone $query)->setEagerLoads([])->reorder()
            ->selectRaw('status, COUNT(*) c, COALESCE(SUM(amount), 0) total')
            ->groupBy('status')->get()->keyBy('status');

        $commissions = $query->orderByDesc('earned_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $employees = HrEmployee::whereIn('id', HrCommission::select('employee_id')->distinct())
            ->orderBy('full_name')->get(['id', 'full_name', 'employee_code']);

        $canEdit = auth()->user()->canEditMenu('absensi.commissions.index');
        $suggestPeriod = $period ?? now()->format('Y-m');

        return view('absensi.payroll.commissions', compact(
            'tab', 'rules', 'commissions', 'totals', 'employees', 'period', 'status', 'canEdit', 'suggestPeriod'
        ) + [
            'sources'     => HrCommissionRule::SOURCES,
            'amountTypes' => HrCommissionRule::AMOUNT_TYPES,
            'statuses'    => HrCommission::STATUSES,
            'ticketTypes' => self::TICKET_TYPES,
            'rangeLabel'  => $range ? $range[0]->format('d/m/Y') . ' – ' . $range[1]->format('d/m/Y') : null,
        ]);
    }

    // ── Aturan ───────────────────────────────────────────────────────────────
    public function ruleStore(Request $request)
    {
        $rule = HrCommissionRule::create($this->validateRule($request));
        $this->log('commission_rule.create', $rule, "Tambah aturan komisi {$rule->name}");

        return redirect()->route('absensi.commissions.index', ['tab' => 'rules'])
            ->with('success', "Aturan komisi \"{$rule->name}\" ditambahkan. Klik Sinkron untuk menghitung komisi periode berjalan.");
    }

    public function ruleUpdate(Request $request, HrCommissionRule $rule)
    {
        $rule->update($this->validateRule($request));
        $this->log('commission_rule.update', $rule, "Ubah aturan komisi {$rule->name}");

        return redirect()->route('absensi.commissions.index', ['tab' => 'rules'])
            ->with('success', "Aturan komisi \"{$rule->name}\" disimpan. Komisi yang belum dibayar diperbarui saat sinkron berikutnya.");
    }

    public function ruleDestroy(HrCommissionRule $rule)
    {
        // Aturan yang sudah menghasilkan komisi dibayar / masuk slip tidak boleh dihapus (riwayat hilang).
        $locked = $rule->commissions()
            ->where(fn ($q) => $q->where('status', 'PAID')->orWhereNotNull('payslip_id'))
            ->count();
        if ($locked > 0) {
            return redirect()->route('absensi.commissions.index', ['tab' => 'rules'])
                ->with('error', "Aturan \"{$rule->name}\" sudah dipakai {$locked} komisi yang masuk slip/dibayar — nonaktifkan saja, jangan dihapus.");
        }

        $name = $rule->name;
        $this->log('commission_rule.delete', $rule, "Hapus aturan komisi {$name}");
        $rule->delete();

        return redirect()->route('absensi.commissions.index', ['tab' => 'rules'])
            ->with('success', "Aturan komisi \"{$name}\" dihapus.");
    }

    // ── Sinkron & batal ──────────────────────────────────────────────────────
    /** Hitung / perbarui komisi PENDING untuk rentang periode gaji (cutoff mengikuti pengaturan payroll). */
    public function sync(Request $request)
    {
        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [
            'period.required' => 'Pilih bulan periode komisi.',
            'period.regex'    => 'Format periode harus YYYY-MM.',
        ]);

        try {
            [$start, $end] = PayrollService::periodRange($data['period']);
            $count = app(CommissionService::class)->sync($start, $end);

            // Slip REGULAR draf periode tsb dihitung ulang agar baris komisi ikut terbarui.
            $draft = HrPayrollPeriod::regular()->where('period', $data['period'])->where('status', 'DRAFT')->first();
            if ($draft) {
                $this->payroll->calculate($draft);
            }
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        } catch (\RuntimeException|\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $label = PayrollController::periodLabel($data['period']);
        $this->absensi->audit('commission.sync', 'hr_commission', null, ['period' => $data['period'], 'count' => $count]);
        ActivityLogger::log('payroll', 'commission_sync', "Sinkron komisi periode {$label} ({$count} item)");

        return redirect()->route('absensi.commissions.index', ['period' => $data['period']])
            ->with('success', "Komisi periode {$label} disinkron: {$count} item dibuat/diperbarui"
                . (isset($draft) && $draft ? '; slip draf periode ini dihitung ulang.' : '.'));
    }

    /** Batalkan komisi PENDING (tidak masuk slip). Slip draf yang sudah mengklaimnya dihitung ulang. */
    public function cancel(Request $request, HrCommission $commission)
    {
        $request->validate(['reason' => 'nullable|string|max:150']);

        if ($commission->status !== 'PENDING') {
            return back()->with('error', 'Hanya komisi berstatus "Belum dibayar" yang bisa dibatalkan.');
        }

        $commission->loadMissing(['payslip.period', 'employee']);
        $slip = $commission->payslip;
        if ($slip && $slip->status !== 'DRAFT') {
            return back()->with('error', 'Komisi sudah masuk slip ' . $slip->slip_number . ' yang disetujui — buka kembali periode gaji dulu.');
        }

        $reason = trim((string) $request->input('reason', ''));
        $commission->forceFill([
            'status'      => 'CANCELLED',
            'payslip_id'  => null,
            'description' => $reason !== ''
                ? mb_substr($commission->description . ' — dibatalkan: ' . $reason, 0, 255)
                : $commission->description,
        ])->save();

        // Lepas dari slip draf → hitung ulang slip karyawan tsb.
        if ($slip && $commission->employee && $slip->period) {
            try {
                $this->payroll->recalculateEmployee($commission->employee, $slip->period->end_date);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->absensi->audit('commission.cancel', 'hr_commission', $commission->id, [
            'employee' => $commission->employee?->full_name,
            'amount'   => $commission->amount,
            'reason'   => $reason ?: null,
        ], null, $commission->employee);
        ActivityLogger::log('payroll', 'commission_cancel', 'Batalkan komisi ' . $commission->description, [
            'subject_type' => HrCommission::class,
            'subject_id'   => $commission->id,
        ]);

        return back()->with('success', 'Komisi ' . ($commission->employee?->full_name ?? '') . ' dibatalkan.');
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    private function validateRule(Request $request): array
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'source'      => ['required', Rule::in(array_keys(HrCommissionRule::SOURCES))],
            'ticket_type' => ['nullable', Rule::in(array_keys(self::TICKET_TYPES))],
            'amount_type' => ['required', Rule::in(array_keys(HrCommissionRule::AMOUNT_TYPES))],
            'amount'      => 'required|numeric|min:0|max:9999999999999',
            'is_active'   => 'nullable|boolean',
        ], [
            'name.required'   => 'Nama aturan wajib diisi.',
            'source.required' => 'Pilih sumber komisi.',
            'source.in'       => 'Sumber komisi tidak dikenal.',
            'amount_type.in'  => 'Jenis nominal tidak dikenal.',
            'amount.required' => 'Nominal komisi wajib diisi.',
            'amount.numeric'  => 'Nominal komisi harus berupa angka.',
            'ticket_type.in'  => 'Tipe tiket tidak dikenal.',
        ]);

        if ($data['amount_type'] === 'PERCENT_PACKAGE') {
            if ($data['source'] !== 'NEW_CUSTOMER') {
                throw ValidationException::withMessages(['amount_type' => 'Persen harga paket hanya untuk komisi pelanggan baru.']);
            }
            if ((float) $data['amount'] > 100) {
                throw ValidationException::withMessages(['amount' => 'Persen komisi maksimal 100.']);
            }
        }

        return [
            'name'        => trim($data['name']),
            'source'      => $data['source'],
            'ticket_type' => $data['source'] === 'TICKET_RESOLVED' ? ($data['ticket_type'] ?? null) : null,
            'amount_type' => $data['amount_type'],
            'amount'      => $data['amount_type'] === 'FIXED' ? round((float) $data['amount']) : round((float) $data['amount'], 2),
            'is_active'   => (bool) ($data['is_active'] ?? false),
        ];
    }

    private function log(string $action, HrCommissionRule $rule, string $message): void
    {
        $this->absensi->audit($action, 'hr_commission_rule', $rule->id, [
            'name'        => $rule->name,
            'source'      => $rule->source,
            'amount_type' => $rule->amount_type,
            'amount'      => $rule->amount,
            'is_active'   => (bool) $rule->is_active,
        ]);
        ActivityLogger::log('payroll', str_replace('.', '_', $action), $message, [
            'subject_type' => HrCommissionRule::class,
            'subject_id'   => $rule->id,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\HrEmployee;
use App\Models\HrEmployeeContract;
use App\Models\HrEmployeeDocument;
use App\Models\HrLeaveRequest;
use App\Models\HrOffboarding;
use App\Models\HrPayslip;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use App\Services\EmployeeDataService;
use App\Services\HrAccess;
use App\Services\LeaveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Data kepegawaian (docs/hr-finance-v2-contract.md §7): profil karyawan bertab (data pribadi,
 * kontrak, dokumen, riwayat, saldo cuti, gaji & kasbon ringkas, offboarding), kontrak kerja,
 * dokumen karyawan (storage privat), dan halaman "Kepegawaian Saya" untuk karyawan.
 */
class EmployeeDataController extends Controller
{
    public const TABS = [
        'pribadi'     => ['Data Pribadi', 'fa-id-card'],
        'kontrak'     => ['Kontrak', 'fa-file-signature'],
        'dokumen'     => ['Dokumen', 'fa-folder-open'],
        'riwayat'     => ['Riwayat', 'fa-clock-rotate-left'],
        'cuti'        => ['Saldo Cuti', 'fa-umbrella-beach'],
        'gaji'        => ['Gaji', 'fa-money-bill-wave'],
        'kasbon'      => ['Kasbon', 'fa-hand-holding-dollar'],
        'offboarding' => ['Offboarding', 'fa-person-walking-arrow-right'],
    ];

    public function __construct(private AbsensiService $absensi)
    {
    }

    /** Hak akses tampilan profil (tombol tulis disembunyikan bila tak punya Edit). */
    private function abilities(Request $request): array
    {
        $u = $request->user();
        return [
            'edit'             => StaffApiController::canEdit($u, 'absensi.employees.index'),
            'contracts'        => StaffApiController::canEdit($u, 'absensi.contracts.index'),
            'leave'            => StaffApiController::canEdit($u, 'absensi.leave-balances.index'),
            'offboarding'      => StaffApiController::canEdit($u, 'absensi.offboarding.index'),
            'offboarding_view' => StaffApiController::canMenu($u, 'absensi.offboarding.index'),
            'salary'           => StaffApiController::canMenu($u, 'absensi.salaries.index'),
            'payroll'          => StaffApiController::canMenu($u, 'absensi.payroll.index'),
            'loans'            => StaffApiController::canMenu($u, 'absensi.loans.index'),
        ];
    }

    // ── Profil karyawan ──────────────────────────────────────────────────────
    public function profile(Request $request, HrEmployee $employee)
    {
        $employee->load(['user.roles', 'department', 'position', 'shift', 'officeLocation', 'manager', 'salaryProfile']);
        $year = (int) ($request->integer('year') ?: now()->year);
        $tab  = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'pribadi';

        $contracts = Schema::hasTable('hr_employee_contracts')
            ? $employee->contracts()->with('createdBy')->orderByDesc('start_date')->orderByDesc('id')->get() : collect();
        $documents = Schema::hasTable('hr_employee_documents')
            ? $employee->documents()->with('uploadedBy')->orderBy('doc_type')->orderByDesc('id')->get() : collect();
        $histories = Schema::hasTable('hr_employee_histories')
            ? $employee->histories()->with('createdBy')->orderByDesc('effective_date')->orderByDesc('id')->limit(100)->get() : collect();
        $offboardings = Schema::hasTable('hr_offboardings')
            ? $employee->offboardings()->orderByDesc('id')->get() : collect();

        $balance = LeaveBalanceService::summary($employee, $year);
        $balanceRow = LeaveBalanceService::row($employee, $year, false);
        $annualLeaves = HrLeaveRequest::where('employee_id', $employee->id)->where('leave_type', LeaveBalanceService::LEAVE_TYPE)
            ->whereIn('status', ['PENDING', 'APPROVED'])
            ->whereYear('date_start', $year)->orderByDesc('date_start')->get();

        $payslips = Schema::hasTable('hr_payslips')
            ? HrPayslip::with('period')->where('employee_id', $employee->id)->orderByDesc('id')->limit(6)->get() : collect();

        $loans = collect();
        $loanOutstanding = 0.0;
        if (class_exists(\App\Models\HrLoan::class) && Schema::hasTable('hr_loans')) {
            $loans = \App\Models\HrLoan::where('employee_id', $employee->id)->orderByDesc('id')->limit(10)->get();
            if (class_exists(\App\Services\HrLoanService::class) && method_exists(\App\Services\HrLoanService::class, 'outstanding')) {
                $loanOutstanding = (float) \App\Services\HrLoanService::outstanding($employee);
            }
        }

        $can = $this->abilities($request);

        return view('absensi.employees.profile', compact('employee', 'tab', 'year', 'contracts', 'documents', 'histories',
            'offboardings', 'balance', 'balanceRow', 'annualLeaves', 'payslips', 'loans', 'loanOutstanding', 'can'));
    }

    /** Simpan data pribadi (NIK, NPWP, TTL, alamat, kontak darurat, rekening). */
    public function profileUpdate(Request $request, HrEmployee $employee)
    {
        $data = $request->validate([
            'nik'                 => 'nullable|string|max:20',
            'npwp'                => 'nullable|string|max:25',
            'birth_place'         => 'nullable|string|max:100',
            'birth_date'          => 'nullable|date|before:today',
            'gender'              => ['nullable', Rule::in(array_keys(HrEmployee::GENDERS))],
            'address'             => 'nullable|string|max:1000',
            'marital_status'      => ['nullable', Rule::in(array_keys(HrEmployee::MARITAL_STATUSES))],
            'emergency_contact'   => 'nullable|string|max:150',
            'bank_name'           => 'nullable|string|max:100',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_holder' => 'nullable|string|max:100',
        ], [
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini.',
        ]);

        $employee->update($data);
        $this->absensi->audit('UPDATE_EMPLOYEE_PROFILE', 'EMPLOYEE', $employee->id, ['fields' => array_keys($employee->getChanges())]);
        ActivityLogger::log('hr', 'update_employee_profile', "Data pribadi {$employee->full_name} diperbarui", [
            'subject_type' => HrEmployee::class, 'subject_id' => $employee->id,
        ]);

        return back()->with('success', "Data pribadi {$employee->full_name} berhasil disimpan.");
    }

    // ── Kontrak ──────────────────────────────────────────────────────────────
    /** Daftar kontrak (default: aktif yang akan berakhir ≤ 60 hari). */
    public function contracts(Request $request)
    {
        $filter = $request->query('filter', 'expiring');
        $contracts = HrEmployeeContract::with('employee')
            ->when($filter === 'expiring', fn ($q) => $q->where('status', 'ACTIVE')->whereNotNull('end_date')
                ->whereDate('end_date', '<=', today()->addDays((int) $request->integer('days', 60) ?: 60)))
            ->when($filter === 'active', fn ($q) => $q->where('status', 'ACTIVE'))
            ->when($filter === 'ended', fn ($q) => $q->whereIn('status', ['ENDED', 'RENEWED']))
            ->when($request->filled('type'), fn ($q) => $q->where('contract_type', $request->type))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('employee', fn ($e) => $e->where(fn ($w) => $w
                ->where('full_name', 'like', '%' . $request->search . '%')
                ->orWhere('employee_code', 'like', '%' . $request->search . '%'))))
            ->orderByRaw('end_date IS NULL')->orderBy('end_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $stats = [
            'active'   => HrEmployeeContract::where('status', 'ACTIVE')->count(),
            'd30'      => HrEmployeeContract::where('status', 'ACTIVE')->whereNotNull('end_date')->whereDate('end_date', '>=', today())->whereDate('end_date', '<=', today()->addDays(30))->count(),
            'expired'  => HrEmployeeContract::where('status', 'ACTIVE')->whereNotNull('end_date')->whereDate('end_date', '<', today())->count(),
            'no_contract' => HrEmployee::where('is_active', true)->whereDoesntHave('contracts', fn ($q) => $q->where('status', 'ACTIVE'))->count(),
        ];
        $employees = HrEmployee::where('is_active', true)->orderBy('full_name')->get(['id', 'full_name', 'employee_code']);
        $canEdit = StaffApiController::canEdit($request->user(), 'absensi.contracts.index');

        return view('absensi.contracts', compact('contracts', 'stats', 'filter', 'employees', 'canEdit'));
    }

    private function contractData(Request $request, bool $update): array
    {
        return $request->validate([
            'contract_type'   => ['required', Rule::in(array_keys(HrEmployeeContract::TYPES))],
            'contract_number' => 'nullable|string|max:50',
            'start_date'      => 'required|date',
            'end_date'        => 'nullable|date|after_or_equal:start_date|required_if:contract_type,PKWT',
            'status'          => ['nullable', Rule::in(array_keys(HrEmployeeContract::STATUSES))],
            'file'            => 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png,webp',
            'notes'           => 'nullable|string|max:2000',
        ], [
            'end_date.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
            'end_date.required_if'    => 'Kontrak PKWT wajib punya tanggal berakhir.',
            'file.max'                => 'Ukuran file maksimal 5 MB.',
        ]);
    }

    public function contractsStore(Request $request, HrEmployee $employee)
    {
        $data = $this->contractData($request, false);
        unset($data['file'], $data['status']);
        if ($data['contract_type'] === 'PKWTT') {
            $data['end_date'] = null;
        }

        $contract = HrEmployeeContract::create($data + [
            'employee_id' => $employee->id,
            'status'      => 'ACTIVE',
            'created_by'  => $request->user()->id,
        ]);
        if ($request->hasFile('file')) {
            $contract->update(['file_path' => $request->file('file')->store(EmployeeDataService::FILE_DIR_CONTRACT, 'local')]);
        }

        // Kontrak aktif lama yang dimulai lebih awal → diperpanjang (RENEWED).
        $renewed = HrEmployeeContract::where('employee_id', $employee->id)->where('status', 'ACTIVE')
            ->whereKeyNot($contract->id)->whereDate('start_date', '<=', $contract->start_date)->update(['status' => 'RENEWED']);

        EmployeeDataService::syncContract($employee->fresh());
        EmployeeDataService::history($employee, 'CONTRACT', null,
            $contract->type_label . ($contract->contract_number ? ' ' . $contract->contract_number : '') . ' · '
            . $contract->start_date->format('d/m/Y') . ' – ' . ($contract->end_date?->format('d/m/Y') ?? 'tanpa batas'),
            $renewed ? 'Perpanjangan kontrak' : 'Kontrak baru', $contract->start_date);
        $this->absensi->audit('CREATE_CONTRACT', 'EMPLOYEE_CONTRACT', $contract->id, ['employee_id' => $employee->id, 'type' => $contract->contract_type]);
        ActivityLogger::log('hr', 'create_contract', "Kontrak {$contract->type_label} {$employee->full_name} ditambahkan", [
            'subject_type' => HrEmployeeContract::class, 'subject_id' => $contract->id,
        ]);

        return back()->with('success', "Kontrak {$contract->type_label} {$employee->full_name} berhasil disimpan.");
    }

    public function contractsUpdate(Request $request, HrEmployeeContract $contract)
    {
        $data = $this->contractData($request, true);
        unset($data['file']);
        if ($data['contract_type'] === 'PKWTT') {
            $data['end_date'] = null;
        }
        $data['status'] = $data['status'] ?? $contract->status;
        // Tanggal akhir berubah → pengingat dimulai ulang.
        if (($data['end_date'] ?? null) !== $contract->end_date?->toDateString()) {
            $data['reminded_at'] = null;
        }

        $contract->update($data);
        if ($request->hasFile('file')) {
            if ($contract->file_path) {
                Storage::disk('local')->delete($contract->file_path);
            }
            $contract->update(['file_path' => $request->file('file')->store(EmployeeDataService::FILE_DIR_CONTRACT, 'local')]);
        }

        if ($contract->employee) {
            EmployeeDataService::syncContract($contract->employee);
        }
        $this->absensi->audit('UPDATE_CONTRACT', 'EMPLOYEE_CONTRACT', $contract->id, ['status' => $contract->status, 'changes' => array_keys($contract->getChanges())]);
        ActivityLogger::log('hr', 'update_contract', "Kontrak #{$contract->id} {$contract->employee?->full_name} diperbarui", [
            'subject_type' => HrEmployeeContract::class, 'subject_id' => $contract->id,
        ]);

        return back()->with('success', 'Kontrak berhasil diperbarui.');
    }

    public function contractsDestroy(HrEmployeeContract $contract)
    {
        $employee = $contract->employee;
        if ($contract->file_path) {
            Storage::disk('local')->delete($contract->file_path);
        }
        $contract->delete();
        if ($employee) {
            EmployeeDataService::syncContract($employee);
        }
        $this->absensi->audit('DELETE_CONTRACT', 'EMPLOYEE_CONTRACT', $contract->id, ['employee_id' => $contract->employee_id]);
        ActivityLogger::log('hr', 'delete_contract', "Kontrak #{$contract->id} {$employee?->full_name} dihapus", [
            'subject_type' => HrEmployeeContract::class, 'subject_id' => $contract->id,
        ]);

        return back()->with('success', 'Kontrak dihapus.');
    }

    /** Unduh file kontrak (izin menu Karyawan). */
    public function contractFile(HrEmployeeContract $contract)
    {
        abort_unless($contract->file_path && Storage::disk('local')->exists($contract->file_path), 404);
        return Storage::disk('local')->download($contract->file_path, $this->downloadName('Kontrak-' . $contract->contract_type, $contract->employee, $contract->file_path));
    }

    // ── Dokumen ──────────────────────────────────────────────────────────────
    public function documentsStore(Request $request, HrEmployee $employee)
    {
        $data = $request->validate([
            'doc_type'   => ['required', Rule::in(array_keys(HrEmployeeDocument::TYPES))],
            'doc_number' => 'nullable|string|max:60',
            'expires_at' => 'nullable|date',
            'notes'      => 'nullable|string|max:255',
            'file'       => 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png,webp',
        ], [
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);
        if (!$request->hasFile('file') && empty($data['doc_number'])) {
            return back()->withErrors(['file' => 'Isi nomor dokumen atau unggah file.'])->withInput();
        }
        unset($data['file']);

        $doc = HrEmployeeDocument::create($data + ['employee_id' => $employee->id, 'uploaded_by' => $request->user()->id]);
        if ($request->hasFile('file')) {
            $doc->update(['file_path' => $request->file('file')->store(EmployeeDataService::FILE_DIR_DOCUMENT . '/' . $employee->id, 'local')]);
        }
        $this->absensi->audit('CREATE_EMPLOYEE_DOCUMENT', 'EMPLOYEE_DOCUMENT', $doc->id, ['employee_id' => $employee->id, 'type' => $doc->doc_type]);
        ActivityLogger::log('hr', 'create_employee_document', "Dokumen {$doc->type_label} {$employee->full_name} ditambahkan", [
            'subject_type' => HrEmployeeDocument::class, 'subject_id' => $doc->id,
        ]);

        return back()->with('success', "Dokumen {$doc->type_label} berhasil disimpan.");
    }

    public function documentsDestroy(HrEmployeeDocument $document)
    {
        if ($document->file_path) {
            Storage::disk('local')->delete($document->file_path);
        }
        $document->delete();
        $this->absensi->audit('DELETE_EMPLOYEE_DOCUMENT', 'EMPLOYEE_DOCUMENT', $document->id, ['employee_id' => $document->employee_id, 'type' => $document->doc_type]);
        ActivityLogger::log('hr', 'delete_employee_document', "Dokumen {$document->type_label} #{$document->id} dihapus", [
            'subject_type' => HrEmployeeDocument::class, 'subject_id' => $document->id,
        ]);

        return back()->with('success', 'Dokumen dihapus.');
    }

    public function documentsDownload(HrEmployeeDocument $document)
    {
        return $this->sendDocument($document);
    }

    private function sendDocument(HrEmployeeDocument $document)
    {
        abort_unless($document->file_path && Storage::disk('local')->exists($document->file_path), 404);
        return Storage::disk('local')->download($document->file_path, $this->downloadName($document->doc_type, $document->employee, $document->file_path));
    }

    private function downloadName(string $prefix, ?HrEmployee $e, string $path): string
    {
        $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'bin';
        $name = preg_replace('/[^A-Za-z0-9]+/', '-', $prefix . '-' . ($e?->employee_code ?: $e?->full_name ?: 'karyawan'));
        return trim($name, '-') . '.' . $ext;
    }

    // ── Self-service: Kepegawaian Saya ───────────────────────────────────────
    private function myEmployee(Request $request): HrEmployee
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee, 403, 'Akun Anda belum terdaftar sebagai karyawan.');
        return $employee;
    }

    public function mine(Request $request)
    {
        $employee = $this->myEmployee($request)->load(['department', 'position']);
        $contract = Schema::hasTable('hr_employee_contracts') ? $employee->activeContract()->first() : null;
        $documents = Schema::hasTable('hr_employee_documents') ? $employee->documents()->orderBy('doc_type')->get() : collect();
        $balance = LeaveBalanceService::summary($employee);
        $layout = in_array($request->user()->portalType(), ['teknisi', 'gudang', 'sales'], true) ? 'layouts.staff-portal' : 'layouts.app';

        return view('absen.employment', compact('employee', 'contract', 'documents', 'balance', 'layout'));
    }

    public function mineDocument(Request $request, HrEmployeeDocument $document)
    {
        abort_unless((int) $document->employee_id === (int) $this->myEmployee($request)->id, 404);
        return $this->sendDocument($document);
    }
}

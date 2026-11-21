<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HrEmployee;
use App\Models\HrEmployeeDocument;
use App\Services\HrAccess;
use App\Services\LeaveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Data Kepegawaian & Saldo Cuti untuk aplikasi MySkynet (docs/hr-finance-v2-contract.md §6–§7):
 * GET /api/staff/kepegawaian, GET /api/staff/kepegawaian/dokumen/{document}, GET /api/staff/cuti/saldo.
 * Hanya data milik karyawan login.
 */
class StaffEmploymentApiController extends Controller
{
    private function employee(Request $request): HrEmployee
    {
        $employee = HrAccess::employeeOf($request->user());
        abort_unless($employee, 404, 'Akun Anda belum terdaftar sebagai karyawan.');
        return $employee;
    }

    public function show(Request $request)
    {
        $e = $this->employee($request)->load(['department', 'position']);

        $contract = Schema::hasTable('hr_employee_contracts') ? $e->activeContract()->first() : null;
        $documents = Schema::hasTable('hr_employee_documents')
            ? $e->documents()->orderBy('doc_type')->orderByDesc('id')->get() : collect();

        return response()->json([
            'employee' => [
                'name'              => $e->full_name,
                'code'              => $e->employee_code,
                'title'             => $e->position?->name ?? $e->title,
                'department'        => $e->department?->name,
                'position'          => $e->position?->name,
                'employment_status' => $e->employment_status,
                'employment_status_label' => HrEmployee::EMPLOYMENT_STATUSES[$e->employment_status] ?? $e->employment_status,
                'joined_at'         => $e->joined_at?->toDateString(),
                'tenure_label'      => $e->tenure_label,
                'nik'               => $e->nik,
                'npwp'              => $e->npwp,
                'bank'              => [
                    'name'           => $e->bank_name,
                    'account_number' => $e->bank_account_number,
                    'account_holder' => $e->bank_account_holder,
                ],
            ],
            'contract' => $contract ? [
                'type'       => $contract->contract_type,
                'type_label' => $contract->type_label,
                'number'     => $contract->contract_number,
                'start_date' => $contract->start_date?->toDateString(),
                'end_date'   => $contract->end_date?->toDateString(),
                'days_left'  => $contract->days_left,
            ] : null,
            'documents' => $documents->map(fn (HrEmployeeDocument $d) => [
                'id'            => $d->id,
                'type'          => $d->doc_type,
                'type_label'    => $d->type_label,
                'number'        => $d->doc_number,
                'expires_at'    => $d->expires_at?->toDateString(),
                'has_file'      => (bool) $d->file_path,
                'download_path' => $d->file_path ? '/api/staff/kepegawaian/dokumen/' . $d->id : null,
            ])->values(),
        ]);
    }

    public function document(Request $request, HrEmployeeDocument $document)
    {
        abort_unless((int) $document->employee_id === (int) $this->employee($request)->id, 404);
        abort_unless($document->file_path && Storage::disk('local')->exists($document->file_path), 404);

        $ext = pathinfo($document->file_path, PATHINFO_EXTENSION) ?: 'bin';
        return Storage::disk('local')->download($document->file_path, $document->doc_type . '-' . $document->id . '.' . $ext);
    }

    /** {"year","quota","carried_over","adjustment","entitlement","used","pending","remaining"} */
    public function leaveBalance(Request $request)
    {
        $year = $request->integer('year') ?: null;
        return response()->json(LeaveBalanceService::summary($this->employee($request), $year));
    }
}

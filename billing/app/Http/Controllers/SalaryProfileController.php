<?php

namespace App\Http\Controllers;

use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrSalaryComponent;
use App\Models\HrSalaryProfile;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Menu "Gaji Karyawan": profil gaji per karyawan (di-set sekali, berlaku terus sampai
 * diubah) + komponen tambahan tetap (tunjangan / potongan). Perubahan profil memicu
 * hitung ulang slip DRAFT otomatis lewat observer (PayrollService::recalculateEmployee).
 */
class SalaryProfileController extends Controller
{
    /** Kolom angka profil gaji yang diisi dari form. */
    private const MONEY_FIELDS = [
        'base_salary', 'daily_rate', 'fixed_allowance', 'transport_per_day', 'meal_per_day',
        'overtime_rate_per_hour', 'late_deduction_per_occurrence', 'late_deduction_per_minute',
        'absent_deduction_amount',
    ];

    /** Status PTKP yang didukung (PMK 168/2023 / PP 58/2023). */
    public const PTKP_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public const TAX_METHODS = [
        'NONE'    => 'Tidak dipotong',
        'PERCENT' => 'Persen sederhana (% bruto)',
        'TER'     => 'PPh 21 TER (PP 58/2023)',
    ];

    public const BPJS_MODES = [
        'NONE'     => 'Tidak ada',
        'PERCENT'  => 'Persen sederhana (% gaji pokok)',
        'OFFICIAL' => 'BPJS resmi (Kesehatan & Ketenagakerjaan)',
    ];

    public function __construct(private AbsensiService $absensi)
    {
    }

    public function index(Request $request)
    {
        AbsensiService::syncProfiles();

        $base = HrEmployee::attending()
            ->when($request->filled('department_id'), fn ($q) => $request->department_id === 'none'
                ? $q->whereNull('department_id') : $q->where('department_id', $request->department_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn ($w) => $w->where('full_name', 'like', "%{$s}%")
                    ->orWhere('employee_code', 'like', "%{$s}%")
                    ->orWhere('title', 'like', "%{$s}%"));
            })
            ->when($request->profile === 'set', fn ($q) => $q->whereHas('salaryProfile'))
            ->when($request->profile === 'missing', fn ($q) => $q->whereDoesntHave('salaryProfile'))
            ->when($request->profile === 'inactive', fn ($q) => $q->whereHas('salaryProfile', fn ($p) => $p->where('is_active', false)));

        $employees = (clone $base)
            ->with(['department', 'position', 'salaryProfile', 'salaryComponents'])
            ->orderBy('full_name')
            ->paginate(20)->withQueryString();

        $stats = [
            'employees' => HrEmployee::attending()->count(),
            'set'       => HrSalaryProfile::whereIn('employee_id', HrEmployee::attending()->select('id'))->where('is_active', true)->count(),
            'inactive'  => HrSalaryProfile::whereIn('employee_id', HrEmployee::attending()->select('id'))->where('is_active', false)->count(),
            'monthly'   => (float) HrSalaryProfile::whereIn('employee_id', HrEmployee::attending()->select('id'))
                ->where('is_active', true)->where('salary_type', 'MONTHLY')
                ->sum(DB::raw('base_salary + fixed_allowance')),
        ];
        $stats['missing'] = max(0, $stats['employees'] - $stats['set'] - $stats['inactive']);

        $departments = HrDepartment::orderBy('name')->get();
        $canEdit     = auth()->user()->canEditMenu('absensi.salaries.index');

        return view('absensi.payroll.salaries', compact('employees', 'stats', 'departments', 'canEdit'));
    }

    public function update(Request $request, HrEmployee $employee)
    {
        $rules = [
            'salary_type'            => 'required|in:MONTHLY,DAILY',
            'absent_deduction_mode'  => 'required|in:PRORATE,FIXED',
            'bpjs_percent'           => 'nullable|numeric|min:0|max:100',
            'tax_percent'            => 'nullable|numeric|min:0|max:100',
            // Field pajak/BPJS opsional agar klien lama (tanpa field ini) tetap kompatibel:
            // tidak dikirim → nilai profil sebelumnya dipertahankan.
            'ptkp_status'            => 'nullable|in:' . implode(',', self::PTKP_STATUSES),
            'tax_method'             => 'nullable|in:' . implode(',', array_keys(self::TAX_METHODS)),
            'tax_borne_by_company'   => 'nullable|boolean',
            'bpjs_mode'              => 'nullable|in:' . implode(',', array_keys(self::BPJS_MODES)),
            'bpjs_kesehatan'         => 'nullable|boolean',
            'bpjs_jht'               => 'nullable|boolean',
            'bpjs_jp'                => 'nullable|boolean',
            'bpjs_jkk_jkm'           => 'nullable|boolean',
            'jkk_rate'               => 'nullable|numeric|min:0.24|max:1.74',
            'bpjs_wage_base'         => 'nullable|numeric|min:0|max:9999999999999',
            'is_active'              => 'nullable|boolean',
            'notes'                  => 'nullable|string|max:255',
            'components'             => 'nullable|array|max:30',
            'components.*.id'        => 'nullable|integer',
            'components.*.name'      => 'nullable|string|max:100',
            'components.*.type'      => 'nullable|in:EARNING,DEDUCTION',
            'components.*.amount'    => 'nullable|numeric|min:0|max:9999999999999',
            'components.*.is_active' => 'nullable|boolean',
        ];
        foreach (self::MONEY_FIELDS as $f) {
            $rules[$f] = 'nullable|numeric|min:0|max:9999999999999';
        }
        $data = $request->validate($rules, [], [
            'base_salary'     => 'gaji pokok',
            'daily_rate'      => 'upah harian',
            'ptkp_status'     => 'status PTKP',
            'tax_method'      => 'metode PPh 21',
            'bpjs_mode'       => 'mode BPJS',
            'jkk_rate'        => 'tarif JKK',
            'bpjs_wage_base'  => 'dasar upah BPJS',
            'components.*.name'   => 'nama komponen',
            'components.*.amount' => 'nominal komponen',
        ]);

        if ($data['salary_type'] === 'MONTHLY' && (float) ($data['base_salary'] ?? 0) <= 0) {
            return back()->with('error', "Gaji pokok {$employee->full_name} wajib diisi untuk tipe gaji bulanan.")->withInput();
        }
        if ($data['salary_type'] === 'DAILY' && (float) ($data['daily_rate'] ?? 0) <= 0) {
            return back()->with('error', "Upah harian {$employee->full_name} wajib diisi untuk tipe gaji harian.")->withInput();
        }

        $hasTaxForm = $request->has('tax_method');
        $hasBpjsForm = $request->has('bpjs_mode');
        if ($hasBpjsForm && ($data['bpjs_mode'] ?? '') === 'OFFICIAL' && !array_filter([
            $data['bpjs_kesehatan'] ?? false, $data['bpjs_jht'] ?? false, $data['bpjs_jp'] ?? false, $data['bpjs_jkk_jkm'] ?? false,
        ])) {
            return back()->with('error', "Pilih minimal satu program BPJS untuk {$employee->full_name}, atau ubah mode BPJS ke \"Tidak ada\".")->withInput();
        }

        // Baris komponen kosong (tanpa nama) diabaikan.
        $components = collect($data['components'] ?? [])
            ->filter(fn ($c) => trim((string) ($c['name'] ?? '')) !== '')
            ->values();

        $profile = DB::transaction(function () use ($data, $employee, $components, $hasTaxForm, $hasBpjsForm) {
            $profile = HrSalaryProfile::where('employee_id', $employee->id)->first() ?? new HrSalaryProfile();
            $fill = [
                'employee_id'           => $employee->id,
                'salary_type'           => $data['salary_type'],
                'absent_deduction_mode' => $data['absent_deduction_mode'],
                'bpjs_percent'          => (float) ($data['bpjs_percent'] ?? 0),
                'tax_percent'           => (float) ($data['tax_percent'] ?? 0),
                'is_active'             => (bool) ($data['is_active'] ?? false),
                'notes'                 => $data['notes'] ?? null,
                'updated_by'            => auth()->id(),
            ];
            foreach (self::MONEY_FIELDS as $f) {
                $fill[$f] = round((float) ($data[$f] ?? 0));
            }

            // PPh 21 (§4 kontrak v2).
            $fill['ptkp_status'] = $data['ptkp_status'] ?? ($profile->ptkp_status ?: 'TK/0');
            if ($hasTaxForm) {
                $fill['tax_method']           = $data['tax_method'] ?? 'PERCENT';
                $fill['tax_borne_by_company'] = (bool) ($data['tax_borne_by_company'] ?? false);
            }
            // BPJS (§4 kontrak v2).
            if ($hasBpjsForm) {
                $fill['bpjs_mode']      = $data['bpjs_mode'] ?? 'PERCENT';
                $fill['bpjs_kesehatan'] = (bool) ($data['bpjs_kesehatan'] ?? false);
                $fill['bpjs_jht']       = (bool) ($data['bpjs_jht'] ?? false);
                $fill['bpjs_jp']        = (bool) ($data['bpjs_jp'] ?? false);
                $fill['bpjs_jkk_jkm']   = (bool) ($data['bpjs_jkk_jkm'] ?? false);
                $fill['jkk_rate']       = isset($data['jkk_rate']) && $data['jkk_rate'] !== '' ? round((float) $data['jkk_rate'], 2) : 0.24;
                // Kosong / 0 → null: dasar upah BPJS = gaji pokok + tunjangan tetap.
                $fill['bpjs_wage_base'] = isset($data['bpjs_wage_base']) && (float) $data['bpjs_wage_base'] > 0
                    ? round((float) $data['bpjs_wage_base']) : null;
            }
            $profile->forceFill($fill)->save();

            // Sinkron komponen: yang tidak dikirim lagi dihapus (per model agar observer jalan).
            $existing = HrSalaryComponent::where('employee_id', $employee->id)->get()->keyBy('id');
            $keptIds  = [];
            foreach ($components as $c) {
                $row = (!empty($c['id']) && $existing->has((int) $c['id']))
                    ? $existing->get((int) $c['id'])
                    : new HrSalaryComponent();
                $row->forceFill([
                    'employee_id' => $employee->id,
                    'name'        => trim((string) $c['name']),
                    'type'        => ($c['type'] ?? 'EARNING') === 'DEDUCTION' ? 'DEDUCTION' : 'EARNING',
                    'amount'      => round((float) ($c['amount'] ?? 0)),
                    'is_active'   => (bool) ($c['is_active'] ?? false),
                ])->save();
                $keptIds[] = $row->id;
            }
            $existing->reject(fn ($row) => in_array($row->id, $keptIds, true))->each->delete();

            return $profile;
        });

        $this->absensi->audit('salary_profile.update', 'hr_salary_profile', $profile->id, [
            'employee'    => $employee->full_name,
            'salary_type' => $profile->salary_type,
            'base_salary' => $profile->base_salary,
            'daily_rate'  => $profile->daily_rate,
            'components'  => $components->count(),
            'is_active'   => (bool) $profile->is_active,
            'tax_method'  => $profile->tax_method,
            'ptkp_status' => $profile->ptkp_status,
            'bpjs_mode'   => $profile->bpjs_mode,
        ], null, $employee);
        ActivityLogger::log('payroll', 'salary_profile_update', "Ubah profil gaji {$employee->full_name}", [
            'subject_type' => HrSalaryProfile::class,
            'subject_id'   => $profile->id,
        ]);

        return back()->with('success', "Profil gaji {$employee->full_name} disimpan. Slip draf terkait dihitung ulang otomatis.");
    }
}

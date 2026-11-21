# Kontrak Modul Penggajian (Payroll) — HR × Absensi × Finance × Laporan × APK

Dokumen ini adalah KONTRAK BERSAMA. Semua bagian (agent A1–A5) wajib memakai nama tabel,
kolom, kelas, method, route, permission, dan bentuk JSON di bawah ini PERSIS sama.

## Flow (wajib tersinkron)

```
HR set Profil Gaji karyawan (sekali, berlaku terus sampai diubah)
        │
Absensi harian (check-in/out) + Jadwal shift + Izin/Cuti APPROVED + Koreksi APPROVED + Lembur APPROVED
        │   (setiap perubahan → payslip DRAFT periode terkait dihitung ulang otomatis)
        ▼
HR buat Periode Gaji (bulan) → Hitung → Slip DRAFT per karyawan (+ penyesuaian manual)
        │
HR Setujui periode (APPROVED) → periode TERKUNCI: absensi/izin/koreksi pada tanggal periode
        │                         itu tidak bisa lagi diubah/disetujui (ditolak dengan pesan jelas)
        ▼
Finance Bayar (pilih akun kas/bank) → 1 finance_transactions expense kategori "Gaji & Upah"
        │   per periode (total net) → semua slip PAID → otomatis masuk Laba Rugi, Arus Kas,
        │   Posisi Keuangan, Dashboard Finance
        ▼
Karyawan lihat Slip Gaji di web & aplikasi MySkynet + notifikasi (in-app + WA via HrNotifier)
Laporan: Rekap Gaji per periode / departemen, export Excel/PDF, file transfer bank (CSV)
```

## Tabel (migration A1: `2026_11_18_100001_create_payroll_tables.php`)

### `hr_salary_profiles` (1 baris per karyawan)
| kolom | tipe | catatan |
|---|---|---|
| id | id | |
| employee_id | foreignId → hr_employees, unique, cascade | |
| salary_type | string(10) default 'MONTHLY' | MONTHLY \| DAILY |
| base_salary | decimal(15,2) default 0 | gaji pokok per bulan (MONTHLY) |
| daily_rate | decimal(15,2) default 0 | upah per hari hadir (DAILY) |
| fixed_allowance | decimal(15,2) default 0 | tunjangan tetap per bulan |
| transport_per_day | decimal(15,2) default 0 | per hari hadir |
| meal_per_day | decimal(15,2) default 0 | per hari hadir |
| overtime_rate_per_hour | decimal(15,2) default 0 | |
| late_deduction_per_occurrence | decimal(15,2) default 0 | |
| late_deduction_per_minute | decimal(15,2) default 0 | |
| absent_deduction_mode | string(10) default 'PRORATE' | PRORATE \| FIXED |
| absent_deduction_amount | decimal(15,2) default 0 | dipakai bila FIXED (per hari) |
| bpjs_percent | decimal(5,2) default 0 | potongan BPJS karyawan, % dari gaji pokok |
| tax_percent | decimal(5,2) default 0 | PPh21 sederhana, % dari bruto |
| is_active | boolean default true | false → tidak ikut dihitung |
| notes | string nullable | |
| updated_by | foreignId → users nullable nullOnDelete | |
| timestamps | | |

### `hr_salary_components` (komponen tambahan tetap per karyawan)
id, employee_id (→ hr_employees cascade), name string(100), type string(10) 'EARNING'|'DEDUCTION',
amount decimal(15,2), is_active boolean default true, timestamps.

### `hr_payroll_periods`
| kolom | tipe | catatan |
|---|---|---|
| id | id | |
| period | char(7) unique | 'YYYY-MM' |
| start_date, end_date | date | dari cutoff (lihat Pengaturan) |
| status | string(12) default 'DRAFT' | DRAFT \| APPROVED \| PAID |
| employee_count | unsignedInteger default 0 | |
| total_gross, total_deductions, total_net | decimal(15,2) default 0 | |
| calculated_at | timestamp nullable | |
| approved_by | foreignId → users nullable | approved_at timestamp nullable |
| paid_by | foreignId → users nullable | paid_at timestamp nullable |
| finance_account_id | foreignId → finance_accounts nullable nullOnDelete | |
| finance_transaction_id | foreignId → finance_transactions nullable nullOnDelete | |
| notes | text nullable | created_by → users nullable | timestamps |

### `hr_payslips`
| kolom | tipe |
|---|---|
| id, payroll_period_id (→ hr_payroll_periods cascade), employee_id (→ hr_employees cascade) | unique(payroll_period_id, employee_id) |
| slip_number | string(30) unique — `SLIP-YYYYMM-<employee_code atau id>` |
| status | string(12) default 'DRAFT' (ikut status periode: DRAFT \| APPROVED \| PAID) |
| salary_type | string(10) |
| base_salary | decimal(15,2) |
| scheduled_days, present_days, late_count, late_minutes, early_leave_count, paid_leave_days, unpaid_leave_days, absent_days | unsignedSmallInteger/Integer default 0 |
| overtime_hours | decimal(6,2) default 0 |
| earnings | json — list `{code, label, amount}` |
| deductions | json — list `{code, label, amount}` |
| adjustments | json nullable — list `{label, amount}` (amount + = tambahan, − = potongan), diisi manual HR, TIDAK hilang saat hitung ulang |
| gross, total_deductions, net | decimal(15,2) |
| bank_name, bank_account_number, bank_account_holder | string nullable (snapshot dari hr_employees) |
| calculated_at | timestamp nullable |
| notes | string nullable | timestamps |

Permission di migration A1: `2026_11_18_100002_add_payroll_permissions.php` (pola sama dengan
`2026_11_12_000002_add_finance_menu_permissions.php`): read + `.edit` untuk
`absensi.salaries.index`, `absensi.payroll.index`, `finance.payroll.index`; read-only
`finance.reports.gaji`. Diberikan ke role Administrator (bila ada) + developer roles (sync all).
PENTING: role 'Administrator' bisa TIDAK ADA — gunakan `Role::where(...)->get()->each(...)`,
jangan `findByName`.

## Model (A1) — `app/Models/`
`HrSalaryProfile`, `HrSalaryComponent`, `HrPayrollPeriod`, `HrPayslip` (casts json → array,
decimal → float). Relasi: `HrEmployee::salaryProfile()` hasOne, `HrEmployee::salaryComponents()`
hasMany, `HrPayrollPeriod::payslips()` hasMany, `HrPayslip::period()` / `employee()` belongsTo.
Konstanta `HrPayrollPeriod::STATUSES = ['DRAFT'=>'Draf','APPROVED'=>'Disetujui','PAID'=>'Dibayar']`.

## Pengaturan (A1) — `setting()` key (grup 'payroll')
- `payroll_cutoff_day` default `0` → 0 = bulan kalender (1–akhir bulan); N (1–28) → periode
  'YYYY-MM' = (N+1) bulan sebelumnya s/d N bulan itu.
- `payroll_paid_leave_types` default `TAHUNAN,SAKIT,DARURAT,KEPERLUAN_KELUARGA,TUKAR_LIBUR`
- `payroll_default_working_days` default `1,2,3,4,5,6` (ISO weekday; dipakai bila karyawan tanpa shift)
- `payroll_finance_category` default `Gaji & Upah` (nama kategori expense; dibuat bila belum ada)

## Rumus hitung (A1 `App\Services\PayrollCalculator`) — per karyawan per periode
Rentang efektif = [max(start_date, joined_at), min(end_date, contract_end_date)].
Per tanggal d dalam rentang: `plan = HrScheduleService::forDate($emp, $d)`.
- Hari kerja terjadwal: `!plan['off']` dan (plan source ≠ 'free' ATAU weekday ∈ payroll_default_working_days).
- **present_days**: jumlah TANGGAL berbeda dengan `hr_attendance_records` CHECK_IN status ∈ {PRESENT, LATE}
  (PENDING/REJECTED/ABSENT tidak dihitung). Hadir di hari libur tetap dihitung hadir.
- **late_count**: CHECK_IN status LATE; **late_minutes** = selisih captured_at − (tanggal + shift.start_time), min 0.
- **early_leave_count**: CHECK_OUT status EARLY_LEAVE.
- Izin APPROVED yang menutupi hari kerja terjadwal tanpa hadir: tipe ∈ payroll_paid_leave_types → paid_leave_days, lainnya (selain LEMBURAN_JAM/REIMBURSE/REQUEST_OPS) → unpaid_leave_days.
- **overtime_hours** = Σ request_hours izin LEMBURAN_JAM APPROVED dengan tanggal (target_date ?? date_start) dalam periode.
- **absent_days** = max(0, scheduled − present_on_scheduled − paid_leave − unpaid_leave).
- Earnings: MONTHLY → `BASE` gaji pokok penuh; DAILY → `BASE` = daily_rate × (present_days + paid_leave_days).
  `FIXED` tunjangan tetap; `TRANSPORT` = transport_per_day × present_days; `MEAL` = meal_per_day × present_days;
  `OVERTIME` = overtime_hours × overtime_rate_per_hour; komponen EARNING aktif (`COMP_<id>`).
- Deductions: `ABSENT` (hanya MONTHLY) = PRORATE: base/scheduled_days × (absent+unpaid) | FIXED: amount × (absent+unpaid);
  `LATE` = late_count × per_occurrence + late_minutes × per_minute; `BPJS` = base × bpjs%/100;
  komponen DEDUCTION aktif (`COMP_<id>`); `TAX` = gross × tax%/100 (gross = Σ earnings + adjustments positif).
- adjustments: positif masuk gross, negatif masuk total_deductions.
- net = max(0, gross − total_deductions). Semua dibulatkan 0 desimal (rupiah).
Item bernilai 0 tidak dimasukkan ke list earnings/deductions.

## Service (A1 `App\Services\PayrollService`) — signature WAJIB
```php
public static function periodRange(string $period): array            // [Carbon $start, Carbon $end]
public static function periodFor(Carbon|string $date): ?HrPayrollPeriod  // periode yg menutupi tanggal
public static function isLocked(Carbon|string $date): bool             // true bila periode APPROVED/PAID
public function createPeriod(string $period, User $by): HrPayrollPeriod   // + langsung calculate
public function calculate(HrPayrollPeriod $p): HrPayrollPeriod         // hanya DRAFT; upsert slip semua karyawan aktif ber-profil aktif; hapus slip karyawan yg tak lagi eligible; total periode
public function recalculateEmployee(HrEmployee $e, Carbon|string $date): void  // hitung ulang slip DRAFT yg menutupi tanggal (dipakai observer)
public function setAdjustments(HrPayslip $s, array $adjustments, User $by): HrPayslip // hanya DRAFT
public function approve(HrPayrollPeriod $p, User $by): HrPayrollPeriod // DRAFT→APPROVED, kunci
public function reopen(HrPayrollPeriod $p, User $by): HrPayrollPeriod  // APPROVED→DRAFT (bukan PAID)
public function pay(HrPayrollPeriod $p, int $financeAccountId, User $by, ?string $paidAt = null): HrPayrollPeriod
        // APPROVED→PAID dalam DB::transaction: 1 FinanceTransaction expense (generateNumber(),
        // kategori payroll_finance_category, amount total_net, reference "GAJI-YYYYMM",
        // description "Gaji karyawan periode <Bulan YYYY>"), slip → PAID, notifikasi karyawan
public static function payslipLines(HrPayslip $s): array // ['earnings'=>[], 'deductions'=>[], 'adjustments'=>[]] siap tampil
```
Semua perubahan status menulis `AbsensiService::audit(...)` dan `ActivityLogger::log('payroll', ...)`.

## Sinkronisasi otomatis (A1)
- Observer (daftarkan di AppServiceProvider): `HrAttendanceRecord` (created/updated/deleted),
  `HrLeaveRequest` (updated status / deleted), `HrAttendanceCorrection` (updated status),
  `HrSalaryProfile` & `HrSalaryComponent` (saved/deleted), `HrShiftSchedule`/`HrShiftPattern` (saved/deleted)
  → `PayrollService::recalculateEmployee()` untuk tanggal terkait (pola: periode DRAFT saja; dibungkus try/catch, tidak pernah menggagalkan absen).
- Kunci: `AbsensiService::scan` TIDAK diblok (absen hari ini selalu boleh). Yang diblok bila
  `PayrollService::isLocked($tanggal)`: persetujuan izin (`reviewLeave`), persetujuan koreksi
  (`HrCorrectionService::review` approve), edit/hapus record absensi oleh admin → pesan:
  "Periode gaji <Bulan YYYY> sudah disetujui/dibayar — buka kembali (reopen) periode dulu."
- Transaksi kas dengan reference `GAJI-%` tidak bisa diedit/dihapus dari menu Transaksi Kas
  (pola sama dengan guard hutang vendor di FinanceController).

## Route web & permission
HR (grup `absensi.`, prefix `absensi`, controller A2 `App\Http\Controllers\PayrollController` & `SalaryProfileController`):
- `absensi.salaries.index` GET `absensi/gaji-karyawan` — daftar karyawan + profil gaji
- `absensi.salaries.update` PUT `absensi/gaji-karyawan/{employee}` — simpan profil + komponen
- `absensi.payroll.index` GET `absensi/penggajian` — daftar periode
- `absensi.payroll.store` POST `absensi/penggajian` — buat periode (field `period` YYYY-MM)
- `absensi.payroll.show` GET `absensi/penggajian/{period}` — detail + tabel slip
- `absensi.payroll.recalculate.update` POST `absensi/penggajian/{period}/hitung`
- `absensi.payroll.approve.update` POST `absensi/penggajian/{period}/setujui`
- `absensi.payroll.reopen.update` POST `absensi/penggajian/{period}/buka`
- `absensi.payroll.payslip.show` GET `absensi/penggajian/slip/{payslip}` — detail slip (+ `?pdf=1`)
- `absensi.payroll.payslip.update` PUT `absensi/penggajian/slip/{payslip}` — penyesuaian manual
Finance (grup `finance.`, controller A3 `App\Http\Controllers\FinancePayrollController`):
- `finance.payroll.index` GET `finance/penggajian` — periode APPROVED/PAID, ringkasan
- `finance.payroll.pay.update` POST `finance/penggajian/{period}/bayar` (field `account_id`, `paid_at`)
- `finance.payroll.transfer` GET `finance/penggajian/{period}/transfer` — CSV transfer bank
- `finance.reports.gaji` GET `finance/laporan/gaji` — laporan rekap gaji (filter periode/departemen, export excel/pdf)
Self-service karyawan (web, A2): `absensi.my-payslips` GET `absensi/slip-saya` (tanpa permission menu, cukup login + karyawan; pola halaman "Absensi Saya" bila ada).
Menu: WebMenu absensi — "Gaji Karyawan" & "Penggajian" setelah Reimbursement; finance — "Pembayaran Gaji"
setelah Hutang Vendor; Laporan Finance — "Laporan Gaji". RoleController ikut didaftarkan.
Nama route penulisan berakhiran `.update`/`.store` → CheckMenuAccess otomatis minta `.edit`.

## API aplikasi (A4) — prefix `/api/staff` (auth:sanctum, staff.user)
- `GET /api/staff/gaji` → `{"data":[{"id":1,"period":"2026-11","period_label":"November 2026","status":"PAID","status_label":"Dibayar","net":4500000,"net_display":"Rp 4.500.000","paid_at":"2026-11-30T10:00:00+07:00"}]}` — slip milik karyawan login, status APPROVED/PAID saja (DRAFT tidak tampil), terbaru dulu.
- `GET /api/staff/gaji/{payslip}` → `{"id","slip_number","period","period_label","status","status_label","employee":{"name","code","title","department"},"attendance":{"scheduled_days","present_days","late_count","late_minutes","early_leave_count","paid_leave_days","unpaid_leave_days","absent_days","overtime_hours"},"earnings":[{"label","amount","display"}],"deductions":[{"label","amount","display"}],"gross","gross_display","total_deductions","total_deductions_display","net","net_display","bank":{"name","account_number","account_holder"},"paid_at","pdf_path":"/api/staff/gaji/1/pdf"}` (adjustments digabung ke earnings/deductions sesuai tanda) — 404 bila bukan miliknya.
- `GET /api/staff/gaji/{payslip}/pdf` → application/pdf slip.
Native admin modules (A4, `app/AppModules/Absensi*` atau grup yang memuat modul HR — ikuti tempat modul HR saat ini):
`hr-salaries` (Gaji Karyawan, edit profil), `hr-payroll` (Penggajian: list periode, detail slip, aksi Hitung/Setujui/Buka), `finance-payroll` (Pembayaran Gaji: aksi Bayar pilih akun), `finance-gaji` (Laporan Gaji).
`features` di mePayload: tambah `"payslip": true` bila user punya profil karyawan.

## APK (A5) — MySkynet 1.6.3 (versionCode 11)
Layar "Slip Gaji" (daftar + detail + unduh/bagikan PDF) memakai API di atas; pintu masuk dari tab Akun
(baris menu "Slip Gaji") dan kartu ringkas di Beranda ("Gaji terakhir: Rp …" bila ada). Notifikasi
`payslip.paid` membuka detail slip.

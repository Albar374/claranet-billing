# Kontrak HR × Finance v2 — Kasbon, Reimburse via Gaji, THR/Bonus, PPh21 TER & BPJS, Komisi, Saldo Cuti, Kepegawaian, Offboarding, Jurnal Akuntansi

KONTRAK BERSAMA 6 agent (B1–B6). Nama tabel, kolom, kelas, method, route, permission, JSON
WAJIB persis seperti di sini. Lanjutan dari `docs/payroll-contract.md` (baca juga) — semua
aturan di sana tetap berlaku kecuali diubah di sini.

Aturan kerja bersama (semua agent):
- Semua agent bekerja di worktree yang SAMA. JANGAN git commit/stash/checkout/reset. JANGAN
  menulis ulang file bersama secara utuh — pakai Edit kecil & tepat sasaran; bila Edit gagal
  karena file berubah, Read ulang lalu Edit lagi. File bersama: `routes/web.php`, `routes/api.php`,
  `app/Support/WebMenu.php`, `app/Http/Controllers/RoleController.php`, `app/Providers/AppServiceProvider.php`,
  `resources/views/layouts/app.blade.php`, `resources/views/absen/_nav.blade.php`, `app/AppModules/*/Registry.php`,
  `routes/console.php`, `app/Http/Controllers/Api/StaffApiController.php` (mePayload `$features`, pola `features.payslip`) , `app/Services/PayrollService.php` (milik B1 — agent lain TIDAK mengedit).
- Tidak ada PHP lokal. Jangan jalankan php/composer/artisan lokal. Tulis kode hati-hati (cek sintaks dengan mata).
  Integrator yang akan lint + uji di server.
- Gaya: ikuti kode sekitar (Blade + Tailwind + Alpine seperti halaman absensi/finance yang ada,
  komentar bahasa Indonesia, pesan validasi bahasa Indonesia). Jangan merusak fitur lama.
- Gotcha Blade: jangan tulis `kata@if(...)` menempel (dianggap email, @if tak dikompilasi) — beri spasi.
- Permission: route berakhiran create/store/edit/update/destroy otomatis butuh `<menu>.edit`
  (CheckMenuAccess). Migration permission pola `2026_11_18_100002_add_payroll_permissions.php`
  (role 'Administrator' bisa tidak ada → `Role::where(...)->get()->each(...)`).
- Semua perubahan status → `AbsensiService::audit(...)` + `ActivityLogger::log(...)` (lihat PayrollService::log).
- Notifikasi karyawan: `HrNotifier::send($user, '<type>', $title, $body, $url)` (type otomatis diprefix `hr_`).
- Kunci periode gaji: aksi yang mengubah data hari kerja pada tanggal periode APPROVED/PAID pakai
  `PayrollService::assertUnlocked($from, $to)`.

## Kepemilikan
| Agent | Lingkup |
|---|---|
| B1 Mesin Gaji | migration `2026_11_18_200001` + `200002`; PayrollCalculator, PayrollService, `PayrollTax`, `CommissionService`, `config/payroll_tax.php`; integrasi kasbon/reimburse/komisi/THR/pajak/BPJS ke slip & pembayaran; unit test |
| B2 Kasbon & Reimburse→Gaji | migration `2026_11_18_210001` + `210002`; HrLoan*, `HrLoanService`, web HR+Finance kasbon, opsi reimburse "bayar bersama gaji", Laba Rugi/Posisi Keuangan (Piutang Karyawan), API kasbon |
| B3 UI Gaji lanjutan | web UI: field pajak/BPJS di profil gaji, periode THR/Bonus, aturan & daftar komisi, laporan PPh21 & BPJS, bukti potong 1721-A1 (web+PDF+API), tampilan slip/finance menyesuaikan baris baru |
| B4 Data HR | migration `2026_11_18_220001` + `220002`; saldo cuti, kontrak PKWT/PKWTT + pengingat, dokumen karyawan, riwayat jabatan/gaji, resign & offboarding; API saldo cuti & kepegawaian |
| B5 Akuntansi | migration `2026_11_18_230001` + `230002`; jurnal double-entry otomatis dari finance_transactions, COA, jurnal manual, buku besar, neraca saldo, neraca; modul native akuntansi |
| B6 Native & APK | modul native admin (AppModules) untuk fitur B1–B4; APK MySkynet 1.6.3: Kasbon, Saldo Cuti, Data Kepegawaian, Bukti Potong A1; versi tetap 1.6.3 / versionCode 11 |

---

## 1. Kasbon / pinjaman karyawan (B2; B1 memotong di slip)

### Tabel (migration B2 `2026_11_18_210001_create_hr_loans_tables.php`)
`hr_loans`
| kolom | tipe | catatan |
|---|---|---|
| id | id | |
| loan_number | string(30) unique | `KSB-YYYYMM-####` |
| employee_id | foreignId → hr_employees cascade | |
| amount | decimal(15,2) | pokok diajukan |
| approved_amount | decimal(15,2) nullable | |
| installments | unsignedSmallInteger | jumlah cicilan (bulan), 1–24 |
| installment_amount | decimal(15,2) default 0 | = ceil(approved_amount / installments) dibulatkan rupiah |
| paid_amount | decimal(15,2) default 0 | Σ hr_loan_repayments |
| remaining | decimal(15,2) default 0 | approved_amount − paid_amount |
| purpose | string(255) | |
| status | string(12) default 'PENDING' | PENDING \| APPROVED \| ACTIVE \| PAID_OFF \| REJECTED \| CANCELLED |
| start_period | char(7) nullable | 'YYYY-MM' periode gaji pertama dipotong (default: periode bulan setelah pencairan) |
| approved_by, approved_at, rejected_reason (string nullable) | | |
| disbursed_by, disbursed_at, finance_account_id (→ finance_accounts nullOnDelete), finance_transaction_id (→ finance_transactions nullOnDelete) | | |
| notes | text nullable | timestamps |

`hr_loan_repayments`: id, loan_id (→ hr_loans cascade), amount decimal(15,2), paid_date date,
source string(10) 'PAYROLL'|'MANUAL', payslip_id (→ hr_payslips nullOnDelete) nullable,
finance_transaction_id nullable (→ finance_transactions nullOnDelete), notes string nullable,
created_by nullable, timestamps. unique(loan_id, payslip_id).

Model `HrLoan` (`STATUSES` = PENDING 'Menunggu Persetujuan', APPROVED 'Disetujui (belum cair)', ACTIVE 'Berjalan',
PAID_OFF 'Lunas', REJECTED 'Ditolak', CANCELLED 'Dibatalkan'; relasi employee, repayments; accessor status_label),
`HrLoanRepayment`. `HrEmployee::loans()` hasMany.

### Flow
Karyawan ajukan (web Absensi Saya / APK) → HR (permission `absensi.loans.edit`) setujui/tolak
→ Finance (`finance.loans.edit`) cairkan: pilih akun kas → `FinanceTransaction` expense kategori
**"Kasbon Karyawan"** (reference `KSB-…` = loan_number) → status ACTIVE → setiap periode gaji REGULAR
dengan period ≥ start_period, slip DRAFT memuat potongan `LOAN_<id>` "Cicilan Kasbon <loan_number>"
= min(installment_amount, remaining) → saat periode DIBAYAR: B1 menulis hr_loan_repayments (source PAYROLL)
+ update paid_amount/remaining, status PAID_OFF bila remaining ≤ 0 → notifikasi karyawan.
Pelunasan manual (Finance): `FinanceTransaction` income kategori **"Pelunasan Kasbon"** + repayment MANUAL.
Setting (group 'payroll', B2 daftarkan di halaman pengaturan yang relevan / default saja):
`loan_max_amount` default `0` (0 = tanpa batas), `loan_max_installments` default `12`,
`loan_max_active` default `1` (maks kasbon aktif/menunggu per karyawan).

`App\Services\HrLoanService` (B2):
```php
public function submit(HrEmployee $e, array $data): HrLoan              // amount, installments, purpose
public function approve(HrLoan $l, User $by, ?float $amount = null, ?int $installments = null, ?string $startPeriod = null): HrLoan
public function reject(HrLoan $l, User $by, string $reason): HrLoan
public function cancel(HrLoan $l, HrEmployee|User $by): HrLoan          // hanya PENDING/APPROVED
public function disburse(HrLoan $l, int $financeAccountId, User $by, ?string $date = null): HrLoan
public function repayManual(HrLoan $l, float $amount, int $financeAccountId, User $by, ?string $date = null, ?string $notes = null): HrLoan
public static function outstanding(HrEmployee $e): float                // Σ remaining ACTIVE
public static function refreshTotals(HrLoan $l): HrLoan                  // hitung ulang paid/remaining/status dari repayments
```
Kategori "Kasbon Karyawan" (expense) & "Pelunasan Kasbon" (income) dibuat `firstOrCreate` dengan
`exclude_from_pl = true`.

### Kolom baru finance_categories (migration B2 210001)
`exclude_from_pl` boolean default false — kategori bukan pendapatan/beban (perpindahan neraca).
Laba Rugi (FinanceController laporan laba rugi + modul native laba rugi bila ada) MENGECUALIKAN kategori ini.
Posisi Keuangan (web + `PosisiKeuanganModule`) menambah aset **"Piutang Karyawan (Kasbon)"** = Σ remaining hr_loans ACTIVE.

### Route web B2
HR (prefix `absensi`, nama `absensi.`):
- `absensi.loans.index` GET `absensi/kasbon` — semua pengajuan (filter status), tombol setujui/tolak
- `absensi.loans.show` GET `absensi/kasbon/{loan}` — detail + riwayat cicilan
- `absensi.loans.approve.update` POST `absensi/kasbon/{loan}/setujui` (approved_amount, installments, start_period)
- `absensi.loans.reject.update` POST `absensi/kasbon/{loan}/tolak` (reason)
Self-service (tanpa permission menu, cukup login+karyawan, pola absensi.my-payslips):
- `absensi.my-loans` GET `absensi/kasbon-saya`; `absensi.my-loans.store` POST `absensi/kasbon-saya` (amount, installments, purpose);
  `absensi.my-loans.cancel` POST `absensi/kasbon-saya/{loan}/batal`
  (CATATAN: nama `.store` → CheckMenuAccess minta `.edit`; ikuti cara absensi.my-payslips/rute self-service
  absensi lain lolos dari CheckMenuAccess — periksa middleware rute absen.* yang ada dan tiru.)
Finance (prefix `finance`, nama `finance.`):
- `finance.loans.index` GET `finance/kasbon` — APPROVED (siap cair) + ACTIVE + ringkasan piutang
- `finance.loans.disburse.update` POST `finance/kasbon/{loan}/cairkan` (account_id, date)
- `finance.loans.repay.update` POST `finance/kasbon/{loan}/pelunasan` (amount, account_id, date, notes)
Menu: absensi "Kasbon" setelah Reimbursement; finance "Kasbon Karyawan" setelah Pembayaran Gaji.
Permission migration B2 `210002`: read+edit `absensi.loans.index`, `finance.loans.index`.
Transaksi kas ber-reference `KSB-%` tidak boleh diedit/dihapus dari Transaksi Kas (guard sama dg `GAJI-`).

### API B2 (`App\Http\Controllers\Api\StaffLoanApiController`, prefix /api/staff, auth:sanctum, staff.user)
- `GET /api/staff/kasbon` → `{"data":[LoanItem], "summary":{"outstanding":1500000,"outstanding_display":"Rp 1.500.000","can_apply":true,"max_amount":0,"max_installments":12}}`
  LoanItem = `{"id","loan_number","amount","amount_display","approved_amount","installments","installment_amount","installment_display","paid_amount","remaining","remaining_display","status","status_label","purpose","start_period","created_at","disbursed_at"}` (ISO8601, terbaru dulu)
- `POST /api/staff/kasbon` body `{amount, installments, purpose}` → 201 `{"data":LoanItem}`; 422 `{"message","errors"}`
- `GET /api/staff/kasbon/{loan}` → LoanItem + `"repayments":[{"date","amount","amount_display","source","source_label","period_label"}]` — 404 bila bukan miliknya
- `POST /api/staff/kasbon/{loan}/batal` → `{"data":LoanItem}`
Notifikasi: `loan.approved`, `loan.rejected`, `loan.disbursed`, `loan.paid_off` (url detail kasbon).

## 2. Reimburse dibayar bersama gaji (B2 UI/service; B1 slip & bayar)

Kolom baru `hr_reimbursements` (migration B2 210001): `payout_method` string(10) default 'TRANSFER'
('TRANSFER'|'PAYROLL'), `payslip_id` nullable → hr_payslips nullOnDelete.
- Finance saat menyetujui reimburse (tahap finance) memilih **"Transfer langsung"** (alur lama) atau
  **"Dibayar bersama gaji"** → `HrReimbursementService::approveToPayroll(HrReimbursement $r, User $actor, ?float $approvedAmount, ?string $note)`:
  status `APPROVED_FINANCE`, payout_method PAYROLL. Tombol transfer manual disembunyikan untuk PAYROLL.
- B1: saat hitung slip REGULAR, reimburse PAYROLL + APPROVED_FINANCE + (payslip_id null ATAU = slip ini) +
  date(finance_at) ≤ end_date periode → earning `REIMB_<id>` "Reimburse <request_number> (<category>)" =
  approved_amount ?? amount, dan set `payslip_id` (klaim). Reimburse tidak kena pajak/BPJS.
  Bila slip dihapus/karyawan tak eligible → lepas klaim (payslip_id null).
- B1 saat periode DIBAYAR: reimburse terklaim → status TRANSFERRED, transferred_at = paid_at,
  finance_transaction_id = transaksi reimburse periode (lihat §8), notifikasi `reimbursement.transferred`.

## 3. THR & Bonus (B1 mesin; B3 UI)

Migration B1 200001 mengubah `hr_payroll_periods`:
- tambah `type` string(10) default 'REGULAR' ('REGULAR'|'THR'|'BONUS'), `label` string(100) nullable,
  `pay_date` date nullable (THR: tanggal acuan masa kerja/hari raya), `bonus_multiplier` decimal(6,2) nullable.
- unique(period) DIGANTI unique(period, type) (drop index `hr_payroll_periods_period_unique`).
- `hr_payslips`: tambah `employer_contributions` json nullable (list {code,label,amount}), `tax_details` json nullable,
  `tenure_months` unsignedSmallInteger nullable.
Aturan:
- Periode THR/BONUS TIDAK mengunci absensi (isLocked/periodFor/lockedPeriodBetween hanya type REGULAR).
  `HrPayrollPeriod::scopeRegular()`. Semua kode lama yg mencari periode per `period` harus filter REGULAR.
- start_date/end_date THR/BONUS = rentang bulan period (untuk laporan); tidak ada potongan absensi/BPJS/kasbon.
- THR (Permenaker 6/2016): masa kerja (bulan penuh) dihitung dari joined_at s/d pay_date.
  ≥12 bln → 1 × upah; 1–11 bln → masa_kerja/12 × upah; <1 bln → tidak dapat (slip tidak dibuat).
  Upah MONTHLY = base_salary + fixed_allowance; DAILY = rata-rata BASE dari slip REGULAR PAID 12 bulan terakhir
  (bila <12 slip → rata-rata yg ada; bila 0 → daily_rate × 25). Earning `THR` "THR Keagamaan (n/12)".
- BONUS: earning `BONUS` = bonus_multiplier × base_salary (MONTHLY) atau × daily_rate×25 (DAILY); boleh 0 lalu HR isi adjustments.
- Pajak THR/BONUS (TER): tax = TER(bruto_regular_bulan_itu + bruto_ini) − pajak slip REGULAR bulan yg sama (min 0);
  bila tidak ada slip regular bulan itu → TER(bruto_ini). Deduction `TAX`.
- slip_number: `THR-YYYYMM-<kode>` / `BON-YYYYMM-<kode>`. Reference kas: `THR-YYYYMM` / `BONUS-YYYYMM`.
  Kategori kas setting `payroll_thr_category` default 'THR & Bonus'.
- `PayrollService::createPeriod(string $period, User $by, string $type = 'REGULAR', array $opts = [])`
  ($opts: label, pay_date, bonus_multiplier). Signature lama tetap kompatibel.

## 4. PPh21 TER & BPJS resmi (B1 mesin; B3 UI)

Kolom baru `hr_salary_profiles` (migration B1 200001):
| kolom | tipe | catatan |
|---|---|---|
| ptkp_status | string(5) default 'TK/0' | TK/0..TK/3, K/0..K/3 |
| tax_method | string(10) default 'PERCENT' | NONE \| PERCENT (lama: tax_percent) \| TER |
| tax_borne_by_company | boolean default false | true → PPh dibayar perusahaan (tidak dipotong; tetap dilaporkan) |
| bpjs_mode | string(10) default 'PERCENT' | NONE \| PERCENT (lama: bpjs_percent) \| OFFICIAL |
| bpjs_kesehatan, bpjs_jht, bpjs_jp, bpjs_jkk_jkm | boolean default true | dipakai bila OFFICIAL |
| jkk_rate | decimal(5,2) default 0.24 | % JKK perusahaan (0,24–1,74) |
| bpjs_wage_base | decimal(15,2) nullable | dasar upah BPJS; null → base_salary + fixed_allowance |
`hr_employees` (migration B4): `nik`, `npwp` (lihat §7).

`config/payroll_tax.php` (B1) berisi: tabel TER bulanan kategori A/B/C (PP 58/2023 — tulis lengkap dengan
komentar sumber), pemetaan PTKP→kategori (A: TK/0,TK/1,K/0; B: TK/2,TK/3,K/1,K/2; C: K/3), nilai PTKP tahunan
(TK/0 54.000.000; +4.500.000 kawin; +4.500.000 per tanggungan maks 3), tarif Pasal 17
(≤60jt 5%, ≤250jt 15%, ≤500jt 25%, ≤5M 30%, >5M 35%), biaya jabatan 5% maks 6.000.000/thn,
BPJS: kesehatan perusahaan 4% karyawan 1% batas upah 12.000.000; JHT perusahaan 3,7% karyawan 2%;
JP perusahaan 2% karyawan 1% batas upah setting `payroll_jp_wage_cap` default 10547400; JKM perusahaan 0,3%.

`App\Services\PayrollTax` (B1, murni/statis):
```php
public static function terCategory(string $ptkp): string                 // 'A'|'B'|'C'
public static function terRate(string $ptkp, float $monthlyGross): float // persen
public static function ptkpAmount(string $ptkp): float
public static function pasal17(float $pkpAnnual): float
public static function bpjs(array $profile, float $wageBase): array      // ['employee'=>[{code,label,amount}], 'employer'=>[{code,label,amount}]]
public static function annualSummary(HrEmployee $e, int $year): array    // data 1721-A1 (lihat bawah)
```
Rumus slip REGULAR bila OFFICIAL/TER:
- Potongan karyawan: `BPJS_KES` 1%, `BPJS_JHT` 2%, `BPJS_JP` 1% (dasar dibatasi cap). Iuran perusahaan disimpan
  di `employer_contributions` (`BPJS_KES_ER` 4%, `BPJS_JHT_ER` 3,7%, `BPJS_JP_ER` 2%, `BPJS_JKK_ER` jkk_rate%, `BPJS_JKM_ER` 0,3%) — TIDAK mengurangi net.
- Bruto pajak bulanan = Σ earnings kena pajak (semua kecuali REIMB_*) + adjustments positif + iuran perusahaan
  JKK + JKM + BPJS Kesehatan perusahaan.
- Jan–Nov (bulan period): `TAX` = terRate × bruto pajak (bulatkan). Desember (period YYYY-12) ATAU bulan terakhir
  karyawan (resigned_at dalam periode): pajak setahun Pasal 17 atas PKP = (Σ bruto pajak setahun − biaya jabatan −
  Σ iuran JHT+JP karyawan setahun − PTKP, dibulatkan ke bawah ribuan) dikurangi Σ TAX Jan–Nov tahun itu (min 0).
- `tax_details` = {method, ptkp, category, rate, taxable_gross, annual?:{...}}. Bila tax_borne_by_company → tidak masuk
  deductions tetapi dicatat di tax_details.amount & employer_contributions `TAX_ER`.
- Mode PERCENT/NONE = perilaku lama (kompatibel).
`annualSummary` → `{"year","employee":{name,code,nik,npwp,ptkp},"months":[{period,taxable_gross,tax}],"gross_salary","tunjangan_pph","premi_asuransi","bonus_thr","bruto","biaya_jabatan","iuran_pensiun","netto","ptkp","pkp","pph_terutang","pph_dipotong","status_lunas":bool}` dari slip PAID tahun itu.

## 5. Komisi sales & teknisi (B1 mesin; B3 UI)

Tabel (migration B1 200001):
`hr_commission_rules`: id, name string(100), source string(20) 'NEW_CUSTOMER'|'TICKET_RESOLVED',
ticket_type string(30) nullable (filter tickets.type; null = semua), amount_type string(10) 'FIXED'|'PERCENT_PACKAGE',
amount decimal(15,2), is_active boolean default true, timestamps.
`hr_commissions`: id, employee_id (→ hr_employees cascade), rule_id (→ hr_commission_rules cascade),
source_type string(20) ('customer'|'ticket'), source_id unsignedBigInteger, description string(255),
amount decimal(15,2), earned_date date, payslip_id nullable (→ hr_payslips nullOnDelete),
status string(10) default 'PENDING' ('PENDING'|'PAID'|'CANCELLED'), timestamps.
unique(rule_id, source_type, source_id).
`App\Services\CommissionService` (B1):
```php
public function sync(Carbon $start, Carbon $end, ?array $employeeIds = null): int  // buat/perbarui baris PENDING
public static function forSlip(HrPayslip|null $slip, int $employeeId, Carbon $end): Collection // PENDING (payslip null/=slip), earned_date ≤ end
```
- NEW_CUSTOMER: customers dengan `sales_id` (→ users) → karyawan `hr_employees.user_id`, earned_date = join_date
  (atau created_at), status pelanggan bukan dibatalkan/prospek; PERCENT_PACKAGE = amount% × harga paket.
- TICKET_RESOLVED: tickets `resolved_by` (users) & `resolved_at` dalam rentang & (ticket_type cocok).
- Slip REGULAR: earning `COMMISSION` "Komisi (n item)" = Σ; klaim payslip_id; saat bayar → PAID. Komisi ikut pajak.
- Pembatalan manual HR → CANCELLED (B3 UI).

## 6. Saldo cuti tahunan (B4)

`hr_employees.leave_balance` (sudah ada) = JATAH cuti per tahun (default 12; label UI "Jatah Cuti / Tahun").
Tabel (migration B4 220001) `hr_leave_balances`: id, employee_id (cascade), year smallInteger, quota smallInteger,
carried_over smallInteger default 0, adjustment smallInteger default 0 (bisa negatif), notes string nullable,
updated_by nullable, timestamps; unique(employee_id, year).
`App\Services\LeaveBalanceService` (B4):
```php
public static function workingDays(HrEmployee $e, Carbon|string $start, Carbon|string $end): int  // hari kerja terjadwal (HrScheduleService::forDate, off → tidak dihitung; free → pakai PayrollService::defaultWorkingDays())
public static function summary(HrEmployee $e, ?int $year = null): array   // {"year","quota","carried_over","adjustment","entitlement","used","pending","remaining"}
public static function assertAvailable(HrEmployee $e, Carbon|string $start, Carbon|string $end, ?int $ignoreLeaveId = null): void // ValidationException 'date_end' "Sisa cuti tahunan tidak cukup (sisa X hari, diajukan Y hari)."
```
used = Σ workingDays APPROVED `TAHUNAN` dalam tahun; pending = idem PENDING. Baris tahun dibuat otomatis
(quota = employee.leave_balance, carried_over = min(sisa tahun lalu, setting `hr_leave_carry_max` default 0)).
Validasi dipanggil di: pengajuan izin web (AbsensiController/absen self-service) & API (`StaffAbsenApiController` store leave)
untuk leave_type TAHUNAN, dan `AbsensiService::reviewLeave` saat approve TAHUNAN.
Web: `absensi.leave-balances.index` GET `absensi/saldo-cuti` (tabel karyawan × tahun, edit quota/adjustment);
`absensi.leave-balances.update` PUT `absensi/saldo-cuti/{employee}` (year, quota, carried_over, adjustment, notes).
Saldo cuti tampil di halaman Absensi Saya/izin karyawan web. Menu absensi "Saldo Cuti".
API: `GET /api/staff/cuti/saldo` → summary JSON di atas. Pengajuan TAHUNAN lewat API mengembalikan 422 bila tidak cukup.
mePayload `features.leave_balance: true` (karyawan).

## 7. Data kepegawaian (B4)

Migration B4 220001:
- `hr_employees` tambah: `nik` string(20) nullable, `npwp` string(25) nullable, `birth_place` string(100) nullable,
  `birth_date` date nullable, `gender` string(1) nullable ('L'|'P'), `address` text nullable,
  `marital_status` string(5) nullable, `emergency_contact` string(150) nullable, `resigned_at` date nullable.
- `hr_employee_contracts`: id, employee_id (cascade), contract_type string(12) ('PROBATION'|'PKWT'|'PKWTT'|'MAGANG'|'HARIAN'),
  contract_number string(50) nullable, start_date date, end_date date nullable, file_path string nullable (disk local/private),
  notes text nullable, status string(10) default 'ACTIVE' ('ACTIVE'|'ENDED'|'RENEWED'), reminded_at date nullable,
  created_by nullable, timestamps. Kontrak ACTIVE terbaru → sinkron `hr_employees.employment_status`
  (PKWTT→'TETAP', lainnya→'KONTRAK'/'PROBATION'/… ikuti nilai yg sudah dipakai form karyawan) & `contract_end_date`.
- `hr_employee_documents`: id, employee_id (cascade), doc_type string(15) ('KTP'|'NPWP'|'KK'|'BPJS_KES'|'BPJS_TK'|'IJAZAH'|'REKENING'|'KONTRAK'|'SERTIFIKAT'|'LAINNYA'),
  doc_number string(60) nullable, file_path string nullable, expires_at date nullable, notes string nullable, uploaded_by nullable, timestamps.
  File di storage privat; diunduh lewat route ber-permission (karyawan boleh unduh miliknya).
- `hr_employee_histories`: id, employee_id (cascade), change_type string(12) ('POSITION'|'DEPARTMENT'|'STATUS'|'SALARY'|'CONTRACT'|'RESIGN'),
  effective_date date, old_value string nullable, new_value string nullable, notes string nullable, created_by nullable, timestamps.
  Dicatat otomatis oleh observer B4 (`EmployeeHistoryObserver`) pada HrEmployee (position_id, department_id,
  employment_status) dan HrSalaryProfile (base_salary/daily_rate berubah) — daftarkan di AppServiceProvider (Edit kecil).
- `hr_offboardings`: id, employee_id (cascade), type string(15) ('RESIGN'|'PHK'|'KONTRAK_HABIS'|'PENSIUN'|'MENINGGAL'|'LAINNYA'),
  notice_date date, last_working_date date, reason text nullable, status string(10) default 'PROCESS' ('PROCESS'|'DONE'|'CANCELLED'),
  checklist json nullable (list {key,label,done:bool}), assets json nullable (snapshot user_item_holdings: {item_id,name,qty,returned:bool}),
  settlement json nullable, created_by, completed_by nullable, completed_at nullable, timestamps.
Pengingat kontrak: command `hr:contract-reminders` (routes/console.php, harian 07:00) → notif HR (users ber-permission
`absensi.employees.edit` atau HrAccess::isHr) + karyawan untuk kontrak ACTIVE berakhir 30/14/7/1 hari lagi (sekali per ambang,
pakai reminded_at/catatan) → type `contract.expiring`. Dokumen kedaluwarsa ≤30 hari juga diingatkan.
Offboarding (`App\Services\OffboardingService`, B4):
- `start(HrEmployee, array $data, User $by)`: snapshot aset (UserItemHolding user_id = employee.user_id, qty>0), checklist default
  (Serah terima pekerjaan, Pengembalian aset, Nonaktifkan akun, Pelunasan kasbon, Gaji terakhir), set `hr_employees.resigned_at`
  = last_working_date & `contract_end_date` = last_working_date (PayrollCalculator otomatis memprorata via contract_end_date).
- `settlement(HrOffboarding)`: {"last_salary": PayrollService::previewEmployee(...) ringkas, "loan_outstanding": HrLoanService::outstanding(),
  "leave_remaining": LeaveBalanceService::summary()['remaining'], "leave_compensation": remaining × upah harian (base/25)}.
- `complete(HrOffboarding, User)`: semua checklist & aset harus done/returned (pesan jelas bila belum); karyawan is_active=false,
  user login dinonaktifkan HANYA bila kolom status user ada & checklist "Nonaktifkan akun" dicentang (cek skema users dulu; bila tak ada kolomnya, lewati).
- `cancel(...)` → kembalikan resigned_at/contract_end_date sebelumnya (simpan di settlement.prev).
B1 WAJIB: `eligibleEmployees` periode REGULAR memasukkan karyawan nonaktif yang `resigned_at` ≥ start_date periode
(gaji terakhir), dan `PayrollService::previewEmployee(HrEmployee $e, string $start, string $end): array` (hasil PayrollCalculator tanpa simpan).
Web B4 (prefix absensi): `absensi.employees.profile` GET `absensi/karyawan/{employee}/profil` (tab: Data Pribadi, Kontrak, Dokumen,
Riwayat, Saldo Cuti, Gaji ringkas, Kasbon ringkas, Offboarding); `absensi.employees.profile.update` PUT (data pribadi);
`absensi.contracts.store` POST `absensi/karyawan/{employee}/kontrak`; `absensi.contracts.update` PUT `absensi/kontrak/{contract}`;
`absensi.contracts.destroy` DELETE `absensi/kontrak/{contract}`; `absensi.contracts.index` GET `absensi/kontrak` (daftar kontrak akan habis);
`absensi.documents.store` POST `absensi/karyawan/{employee}/dokumen`; `absensi.documents.destroy` DELETE `absensi/dokumen/{document}`;
`absensi.documents.download` GET `absensi/dokumen/{document}/unduh`;
`absensi.offboarding.index` GET `absensi/offboarding`; `absensi.offboarding.store` POST `absensi/karyawan/{employee}/offboarding`;
`absensi.offboarding.show` GET `absensi/offboarding/{offboarding}`; `absensi.offboarding.update` PUT `absensi/offboarding/{offboarding}` (checklist/assets);
`absensi.offboarding.complete.update` POST `absensi/offboarding/{offboarding}/selesai`; `absensi.offboarding.cancel.update` POST `absensi/offboarding/{offboarding}/batal`.
Permission B4 220002: read+edit `absensi.contracts.index`, `absensi.offboarding.index`, `absensi.leave-balances.index`
(profil karyawan & dokumen ikut permission `absensi.employees.index` yang sudah ada — periksa nama menu karyawan yang ada).
Menu absensi: "Kontrak Karyawan", "Saldo Cuti", "Offboarding". Daftar karyawan: tombol "Profil".
API B4 (`Api\StaffEmploymentApiController`): `GET /api/staff/kepegawaian` →
`{"employee":{"name","code","title","department","position","employment_status","joined_at","tenure_label","nik","npwp","bank":{"name","account_number","account_holder"}},"contract":{"type","type_label","number","start_date","end_date","days_left"}|null,"documents":[{"id","type","type_label","number","expires_at","has_file","download_path"}]}`;
`GET /api/staff/kepegawaian/dokumen/{document}` → file (hanya miliknya). mePayload `features.employment: true`.

## 8. Pembayaran periode (B1 — mengubah PayrollService::pay)
Saat bayar periode REGULAR (dalam satu DB::transaction, semua ke akun yang dipilih, trx_date sama):
1. expense kategori `payroll_finance_category` ("Gaji & Upah"), reference `GAJI-YYYYMM`,
   amount = total_net − total_reimburse + total_loan_deduction  (= biaya gaji sebenarnya; disimpan di period.finance_transaction_id)
2. bila total_reimburse > 0: expense kategori "Reimbursement Karyawan" (atau kategori yang dipakai alur transfer reimburse lama —
   periksa HrReimbursementService::transfer dan pakai yang sama), reference `GAJI-YYYYMM-RB`
3. bila total_loan_deduction > 0: income kategori "Pelunasan Kasbon" (exclude_from_pl), reference `GAJI-YYYYMM-KB`
Efek kas bersih = −total_net (sama seperti sebelumnya). THR/BONUS: 1 expense kategori `payroll_thr_category`, reference THR-/BONUS-YYYYMM.
Lalu: repayments kasbon (PAYROLL), reimburse → TRANSFERRED, komisi → PAID, slip → PAID, notifikasi.
`hr_payroll_periods` tambah (migration B1): `total_reimburse`, `total_loan_deduction`, `total_employer_cost` decimal(15,2) default 0.
Reconcile Laporan Gaji (FinancePayrollController, B3 menyesuaikan): Σ transaksi `reference LIKE '<REF>%'` bertanda
(expense −, income +) = −total_net. Guard Transaksi Kas: reference `GAJI-%`, `THR-%`, `BONUS-%`, `KSB-%` tidak bisa diedit/dihapus (B2 FinanceController).
`PayrollService::payslipLines()` tetap dipakai semua tampilan; tambah key `employer` (employer_contributions) & `tax` (tax_details).

## 9. Akuntansi double-entry (B5)
Migration `2026_11_18_230001_create_accounting_tables.php`:
- `acc_accounts`: id, code string(20) unique, name string(150), type string(10) ('ASSET'|'LIABILITY'|'EQUITY'|'REVENUE'|'EXPENSE'),
  normal_balance string(6) ('DEBIT'|'CREDIT'), parent_id nullable (self), finance_account_id nullable unique (→ finance_accounts nullOnDelete),
  finance_category_id nullable unique (→ finance_categories nullOnDelete), system_key string(40) nullable unique, is_active bool default true,
  opening_balance decimal(15,2) default 0, description string nullable, timestamps.
- `acc_journals`: id, journal_number string(30) unique (`JU-YYYYMM-####`), journal_date date, description string(255),
  source_type string(30) nullable ('finance_transaction'|'manual'|'opening'), source_id unsignedBigInteger nullable, unique(source_type, source_id),
  status string(8) default 'POSTED' ('POSTED'|'VOID'), total decimal(15,2), created_by nullable, timestamps.
- `acc_journal_lines`: id, journal_id (cascade), account_id (→ acc_accounts restrict), debit decimal(15,2) default 0, credit decimal(15,2) default 0, memo string nullable, index(account_id).
COA default (seeder di migration, system_key): 1-1000 Kas & Bank (induk; tiap finance_account → akun anak 1-11xx), 1-1200 Piutang Usaha,
1-1300 Piutang Karyawan (system_key `employee_receivable`), 2-1000 Hutang Usaha (`accounts_payable`), 2-1100 Hutang Gaji (`salary_payable`),
2-1200 Hutang BPJS & PPh21 (`tax_payable`), 3-1000 Modal (`equity`), 3-2000 Laba Ditahan (`retained_earnings`), 4-xxxx pendapatan per kategori income,
5-xxxx/6-xxxx beban per kategori expense, 3-9000 Saldo Awal (`opening_equity`).
`App\Services\AccountingService` (B5): `postFinanceTransaction(FinanceTransaction $t)` (idempotent; update = re-post baris; delete = VOID):
income → Dr kas(account) / Cr akun kategori; expense → Dr akun kategori / Cr kas; transfer → Dr kas tujuan / Cr kas asal.
Kategori `exclude_from_pl`: "Kasbon Karyawan" (expense) → Dr Piutang Karyawan; "Pelunasan Kasbon" (income) → Cr Piutang Karyawan.
Akun kategori dibuat otomatis bila belum ada. Observer FinanceTransaction (ShouldHandleEventsAfterCommit, try/catch — tidak pernah
menggagalkan transaksi kas). Command `accounting:rebuild` (backfill semua transaksi). Jurnal manual harus seimbang (Σdebit=Σcredit>0).
Web (prefix `finance`, nama `finance.accounting.`): `finance.accounting.accounts.index` GET `finance/akuntansi/akun` (+store/update/destroy),
`finance.accounting.journals.index` GET `finance/akuntansi/jurnal` (+ `.create`, `.store`, `.show`, `.void.update`),
`finance.accounting.ledger` GET `finance/akuntansi/buku-besar`, `finance.accounting.trial-balance` GET `finance/akuntansi/neraca-saldo`,
`finance.accounting.balance-sheet` GET `finance/akuntansi/neraca`, `finance.accounting.income-statement` GET `finance/akuntansi/laba-rugi`
(semua laporan filter tanggal, export Excel/PDF pola laporan finance lain). Menu finance grup "Akuntansi".
Permission 230002: read+edit `finance.accounting.accounts.index`, `finance.accounting.journals.index`; read-only laporan
(`finance.accounting.ledger`, `.trial-balance`, `.balance-sheet`, `.income-statement`). Native modules akuntansi oleh B5 (pola AppModules/Keuangan).

## 10. Native admin modules & APK (B6)
Modul native (pola modul finance/payroll yang ada di `app/AppModules/Keuangan` & `Operasional`, tulis ke web route via WebProxy):
`hr-loans` (Kasbon HR: daftar, detail, setujui/tolak), `finance-loans` (Kasbon Karyawan: cairkan, pelunasan),
`hr-leave-balances` (Saldo Cuti), `hr-contracts` (Kontrak Karyawan), `hr-offboarding` (Offboarding: daftar, detail, selesai/batal),
`hr-commissions` (Komisi: aturan + daftar), plus perbarui `hr-salaries` (field pajak/BPJS §4) & `hr-payroll` (buat periode THR/Bonus: type/label/pay_date/bonus_multiplier).
APK 1.6.3 (versionCode 11 — sudah diset, jangan diubah): layar **Kasbon** (daftar + ringkasan sisa, ajukan, detail + riwayat cicilan,
batalkan bila PENDING), **Saldo Cuti** (kartu di layar pengajuan izin: sisa X hari saat pilih Cuti Tahunan + baris Akun), **Data Kepegawaian**
(Akun → profil, kontrak + sisa hari, dokumen + unduh), **Bukti Potong 1721-A1** (di layar Slip Gaji: daftar tahun → unduh/bagikan PDF).
Pintu masuk dari Akun (pola baris "Slip Gaji") sesuai `features.*` di mePayload. Notifikasi `hr_loan.*` → detail kasbon, `hr_contract.expiring` → Data Kepegawaian.
Ikon tab Absensi SUDAH diganti ke wajah (Icons.Outlined.Face) — jangan dikembalikan.
API 1721-A1 (B3, `Api\StaffPayrollApiController` tambah method): `GET /api/staff/gaji/a1` → `{"data":[{"year":2026,"pph_dipotong":0,"pph_display":"Rp 0","pdf_path":"/api/staff/gaji/a1/2026/pdf"}]}`;
`GET /api/staff/gaji/a1/{year}/pdf` → application/pdf. mePayload `features.kasbon: true` (karyawan, B2 menambah).

## 11. Route & permission UI gaji lanjutan (B3; permission ditulis B1 di migration 200002)
HR (prefix `absensi`):
- `absensi.commissions.index` GET `absensi/komisi` — tab Aturan + tab Daftar komisi (filter periode/karyawan/status)
- `absensi.commissions.rules.store` POST `absensi/komisi/aturan`; `absensi.commissions.rules.update` PUT `absensi/komisi/aturan/{rule}`;
  `absensi.commissions.rules.destroy` DELETE `absensi/komisi/aturan/{rule}`; `absensi.commissions.sync.update` POST `absensi/komisi/sinkron` (period);
  `absensi.commissions.cancel.update` POST `absensi/komisi/{commission}/batal`
- `absensi.payroll.store` (sudah ada) menerima juga `type` (REGULAR|THR|BONUS), `label`, `pay_date`, `bonus_multiplier`
- `absensi.payroll.a1` GET `absensi/penggajian/bukti-potong` (?year&employee_id; `&pdf=1` → PDF 1721-A1)
Self-service: `absensi.my-payslips.a1` GET `absensi/slip-saya/bukti-potong/{year}` (PDF miliknya).
Finance: `finance.reports.pph21` GET `finance/laporan/pph21` (rekap PPh21 per bulan/karyawan, export excel/pdf),
`finance.reports.bpjs` GET `finance/laporan/bpjs` (iuran karyawan + perusahaan per program, export).
Menu: absensi "Komisi" (setelah Penggajian), "Bukti Potong A1"; Laporan Finance "Laporan PPh 21", "Laporan BPJS".
Permission B1 200002: read+edit `absensi.commissions.index`; read-only `absensi.payroll.a1`, `finance.reports.pph21`, `finance.reports.bpjs`.
(B3 menambah entri WebMenu/RoleController untuk menu-menu ini.)
Tampilan slip (web/PDF, absensi/payroll/*.blade.php) menampilkan: iuran perusahaan (informasi), rincian pajak (metode, PTKP, tarif),
baris kasbon/reimburse/komisi (sudah generik via earnings/deductions). Detail periode & finance/payroll menampilkan total reimburse,
cicilan kasbon, biaya perusahaan, dan 2–3 transaksi kas yang dibuat (§8).

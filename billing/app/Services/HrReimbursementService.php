<?php

namespace App\Services;

use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\HrEmployee;
use App\Models\HrReimbursement;
use App\Models\User;
use App\Support\HrRequestNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reimbursement (port ReimbursementController + HandlesMoneyApproval PGT Attendance).
 * PENDING_COORDINATOR --koordinator--> PENDING_FINANCE --finance ACC--> APPROVED_FINANCE
 *   --finance transfer (nominal final + bukti + akun kas)--> TRANSFERRED; tolak di tahap mana pun.
 * Perbaikan dari sumber: setiap langkah dalam transaksi + lockForUpdate, transfer hanya dari
 * APPROVED_FINANCE, dan transfer dicatat sebagai pengeluaran di buku kas (finance_transactions).
 */
class HrReimbursementService
{
    public const LEDGER_CATEGORY = 'Reimbursement Karyawan';

    public function __construct(private AbsensiService $absensi, private HrNotifier $notifier)
    {
    }

    public static function rupiah(float $n): string
    {
        return 'Rp' . number_format($n, 0, ',', '.');
    }

    /** @param array{category:string, transaction_date:string, amount:numeric, description?:?string, bank_name:string, account_number:string, account_holder:string} $data */
    public function submit(HrEmployee $employee, array $data, string $attachmentPath): HrReimbursement
    {
        $skip = HrAccess::skipsCoordinator($employee);
        $row = DB::transaction(fn () => HrReimbursement::create([
            'request_number'   => HrRequestNumber::next(HrReimbursement::class, 'RB'),
            'employee_id'      => $employee->id,
            'category'         => $data['category'],
            'transaction_date' => $data['transaction_date'],
            'amount'           => $data['amount'] ?? 0,
            'description'      => $data['description'] ?? null,
            'attachment_path'  => $attachmentPath,
            'bank_name'        => $data['bank_name'],
            'account_number'   => $data['account_number'],
            'account_holder'   => $data['account_holder'],
            'status'           => $skip ? 'PENDING_FINANCE' : 'PENDING_COORDINATOR',
        ]));
        // Rekening terakhir → prefill pengajuan berikutnya.
        $employee->update(['bank_name' => $data['bank_name'], 'bank_account_number' => $data['account_number'], 'bank_account_holder' => $data['account_holder']]);

        $this->absensi->audit('CREATE_REIMBURSEMENT', 'REIMBURSEMENT', $row->id, ['amount' => (float) $row->amount], 'EMPLOYEE', $employee);
        $msg = "{$employee->full_name} mengajukan reimbursement {$row->request_number} ({$row->category}, " . self::rupiah((float) $row->amount) . ').';
        $url = route('absensi.reimbursements.index');
        $approvers = $skip ? HrAccess::usersWithEdit(HrAccess::FINANCE_PERMISSION) : HrAccess::stageOneApprovers($employee);
        $this->notifier->sendMany($approvers, 'reimbursement', 'Reimbursement perlu persetujuan', $msg, $url, $employee->user_id);

        return $row;
    }

    /** Langkah yang boleh dilakukan user pada baris ini (untuk tombol di web & aplikasi). */
    public static function actions(HrReimbursement $r, User $user): array
    {
        $r->loadMissing('employee.user.roles');
        $finance = HrAccess::isFinance($user) || HrAccess::isSuper($user);
        return [
            'approve'  => ($r->status === 'PENDING_COORDINATOR' && HrAccess::canApproveStageOne($user, $r->employee))
                       || ($r->status === 'PENDING_FINANCE' && $finance),
            // Reimburse "dibayar bersama gaji" yang sudah masuk slip (payslip_id) tidak bisa ditolak lagi.
            'reject'   => ($r->status === 'PENDING_COORDINATOR' && HrAccess::canApproveStageOne($user, $r->employee))
                       || ($r->status === 'PENDING_FINANCE' && $finance)
                       || ($r->status === 'APPROVED_FINANCE' && $finance && empty($r->payslip_id)),
            // Transfer manual hanya untuk alur TRANSFER; PAYROLL dibayar otomatis saat periode gaji dibayar.
            'transfer' => $r->status === 'APPROVED_FINANCE' && $finance && ($r->payout_method ?? 'TRANSFER') !== 'PAYROLL',
        ];
    }

    public function approve(HrReimbursement $reimb, User $actor, ?string $note = null): HrReimbursement
    {
        $row = $this->locked($reimb, function (HrReimbursement $r) use ($actor, $note) {
            if (!self::actions($r, $actor)['approve']) {
                throw ValidationException::withMessages(['status' => $r->status === 'PENDING_COORDINATOR' || $r->status === 'PENDING_FINANCE'
                    ? 'Anda tidak berwenang menyetujui pengajuan ini.' : 'Pengajuan ini sudah diproses.']);
            }
            if ($r->status === 'PENDING_COORDINATOR') {
                $r->update(['status' => 'PENDING_FINANCE', 'coordinator_id' => $actor->id, 'coordinator_at' => now(), 'decision_note' => $note ?: $r->decision_note]);
            } else {
                $r->update(['status' => 'APPROVED_FINANCE', 'finance_id' => $actor->id, 'finance_at' => now(), 'decision_note' => $note ?: $r->decision_note]);
            }
            return $r;
        });

        $this->absensi->audit('APPROVE_REIMBURSEMENT', 'REIMBURSEMENT', $row->id, ['status' => $row->status, 'note' => $note]);
        if ($row->status === 'PENDING_FINANCE') {
            $this->notifier->send($row->employee, 'reimbursement', 'Reimbursement disetujui koordinator', "{$row->request_number} disetujui {$actor->name}, menunggu Finance.");
            $this->notifier->sendMany(HrAccess::usersWithEdit(HrAccess::FINANCE_PERMISSION), 'reimbursement', 'Reimbursement menunggu Finance',
                "{$row->request_number} {$row->employee->full_name} (" . self::rupiah((float) $row->amount) . ') sudah disetujui koordinator.', route('absensi.reimbursements.index'), $actor->id);
        } else {
            $this->notifier->send($row->employee, 'reimbursement', 'Reimbursement disetujui Finance', "{$row->request_number} disetujui Finance, menunggu transfer.");
        }
        return $row;
    }

    /**
     * Tahap Finance: setujui & bayarkan BERSAMA GAJI (bukan transfer manual). Status APPROVED_FINANCE,
     * payout_method PAYROLL; slip gaji REGULAR berikutnya (finance_at ≤ akhir periode) memuat earning
     * REIMB_<id> dan saat periode dibayar status → TRANSFERRED (PayrollService).
     */
    public function approveToPayroll(HrReimbursement $r, User $actor, ?float $approvedAmount = null, ?string $note = null): HrReimbursement
    {
        if ($approvedAmount !== null && $approvedAmount < 1) {
            throw ValidationException::withMessages(['approved_amount' => 'Nominal disetujui harus lebih dari Rp 0.']);
        }

        $row = $this->locked($r, function (HrReimbursement $r) use ($actor, $approvedAmount, $note) {
            $finance = HrAccess::isFinance($actor) || HrAccess::isSuper($actor);
            if ($r->status !== 'PENDING_FINANCE') {
                throw ValidationException::withMessages(['status' => $r->status === 'PENDING_COORDINATOR'
                    ? 'Pengajuan masih menunggu persetujuan koordinator.' : 'Pengajuan ini sudah diproses.']);
            }
            if (!$finance) {
                throw ValidationException::withMessages(['status' => 'Anda tidak berwenang menyetujui pengajuan ini.']);
            }
            $r->update([
                'status'          => 'APPROVED_FINANCE',
                'payout_method'   => 'PAYROLL',
                'payslip_id'      => null,
                'approved_amount' => $approvedAmount !== null ? round($approvedAmount) : $r->approved_amount,
                'finance_id'      => $actor->id,
                'finance_at'      => now(),
                'decision_note'   => $note ?: $r->decision_note,
            ]);
            return $r;
        });

        $amount = (float) ($row->approved_amount ?? $row->amount);
        $this->absensi->audit('APPROVE_REIMBURSEMENT_PAYROLL', 'REIMBURSEMENT', $row->id, ['status' => $row->status, 'payout_method' => 'PAYROLL', 'approved_amount' => $amount, 'note' => $note]);
        ActivityLogger::log('reimbursement', 'approve_to_payroll', "Reimbursement {$row->request_number} disetujui {$actor->name} — dibayar bersama gaji (" . self::rupiah($amount) . ')', [
            'subject_type' => HrReimbursement::class,
            'subject_id'   => $row->id,
            'metadata'     => ['payout_method' => 'PAYROLL', 'approved_amount' => $amount],
        ]);
        $this->notifier->send($row->employee, 'reimbursement', 'Reimbursement disetujui Finance',
            "{$row->request_number} disetujui Finance sebesar " . self::rupiah($amount) . ' dan akan dibayarkan bersama gaji periode berikutnya.');

        return $row;
    }

    public function reject(HrReimbursement $reimb, User $actor, ?string $note = null): HrReimbursement
    {
        $row = $this->locked($reimb, function (HrReimbursement $r) use ($actor, $note) {
            if (!self::actions($r, $actor)['reject']) {
                throw ValidationException::withMessages(['status' => in_array($r->status, HrReimbursement::OPEN, true)
                    ? 'Anda tidak berwenang menolak pengajuan ini.' : 'Pengajuan ini sudah diproses.']);
            }
            $r->update(['status' => 'REJECTED', 'decision_note' => $note]);
            return $r;
        });
        $this->absensi->audit('REJECT_REIMBURSEMENT', 'REIMBURSEMENT', $row->id, ['note' => $note]);
        $this->notifier->send($row->employee, 'reimbursement', 'Reimbursement ditolak', "{$row->request_number} ditolak oleh {$actor->name}." . ($note ? "\nAlasan: {$note}" : ''));
        return $row;
    }

    /** Finance mentransfer: nominal final, bukti transfer, akun kas sumber → catat pengeluaran. */
    public function transfer(HrReimbursement $reimb, User $actor, float $amount, string $proofPath, int $accountId, ?string $note = null): HrReimbursement
    {
        $row = $this->locked($reimb, function (HrReimbursement $r) use ($actor, $amount, $proofPath, $accountId, $note) {
            if (!self::actions($r, $actor)['transfer']) {
                throw ValidationException::withMessages(['status' => $r->status === 'TRANSFERRED' ? 'Pengajuan ini sudah ditransfer.' : 'Pengajuan harus disetujui Finance sebelum ditransfer.']);
            }
            $account = FinanceAccount::where('is_active', true)->find($accountId);
            if (!$account) throw ValidationException::withMessages(['finance_account_id' => 'Pilih akun kas/bank sumber dana.']);

            $category = FinanceCategory::firstOrCreate(['name' => self::LEDGER_CATEGORY, 'type' => 'expense'], ['is_active' => true, 'sort_order' => 99]);
            $trx = FinanceTransaction::create([
                'trx_number'  => FinanceTransaction::generateNumber(),
                'type'        => 'expense',
                'account_id'  => $account->id,
                'category_id' => $category->id,
                'amount'      => $amount,
                'trx_date'    => now()->toDateString(),
                'description' => "Reimbursement {$r->employee->full_name} — {$r->category}",
                'reference'   => $r->request_number,
                'attachment'  => $proofPath,
                'created_by'  => $actor->id,
            ]);
            $r->update([
                'status'                 => 'TRANSFERRED',
                'approved_amount'        => $amount,
                'transfer_proof_path'    => $proofPath,
                'transferred_at'         => now(),
                'finance_id'             => $r->finance_id ?: $actor->id,
                'finance_at'             => $r->finance_at ?: now(),
                'finance_account_id'     => $account->id,
                'finance_transaction_id' => $trx->id,
                'decision_note'          => $note ?: $r->decision_note,
            ]);
            return $r;
        });

        $this->absensi->audit('TRANSFER_REIMBURSEMENT', 'REIMBURSEMENT', $row->id, ['amount' => $amount, 'finance_transaction_id' => $row->finance_transaction_id]);
        $this->notifier->send($row->employee, 'reimbursement', 'Dana reimbursement ditransfer',
            "{$row->request_number} sebesar " . self::rupiah($amount) . " telah ditransfer ke {$row->bank_name} {$row->account_number} a.n. {$row->account_holder}.");
        return $row;
    }

    /** @return array{approved:int, failed:array<int,array{id:int, number:string, reason:string}>} */
    public function bulkApprove(array $ids, User $actor, ?string $note = null): array
    {
        $approved = 0; $failed = [];
        foreach (HrReimbursement::with('employee.user.roles')->whereIn('id', $ids)->get() as $r) {
            try {
                $this->approve($r, $actor, $note);
                $approved++;
            } catch (ValidationException $e) {
                $failed[] = ['id' => $r->id, 'number' => $r->request_number, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }
        return compact('approved', 'failed');
    }

    private function locked(HrReimbursement $reimb, callable $fn): HrReimbursement
    {
        return DB::transaction(function () use ($reimb, $fn) {
            $r = HrReimbursement::with('employee.user.roles')->whereKey($reimb->id)->lockForUpdate()->firstOrFail();
            return $fn($r);
        });
    }
}

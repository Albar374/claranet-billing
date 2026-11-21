<?php

namespace App\Services;

use App\Models\HrCommission;
use App\Models\HrCommissionRule;
use App\Models\HrEmployee;
use App\Models\HrPayslip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Komisi sales & teknisi (docs/hr-finance-v2-contract.md §5).
 * - NEW_CUSTOMER   : customers.sales_id (users) → karyawan hr_employees.user_id; earned_date = join_date (atau created_at).
 * - TICKET_RESOLVED: tickets.resolved_by (users) & resolved_at dalam rentang (opsional filter tickets.type).
 * Baris PENDING diklaim slip REGULAR (payslip_id) saat dihitung → PAID saat periode dibayar.
 */
class CommissionService
{
    /** Status pelanggan yang tidak berhak komisi. */
    public const EXCLUDED_CUSTOMER_STATUSES = ['cancelled', 'canceled', 'batal', 'dibatalkan', 'prospect', 'prospek'];

    /**
     * Buat/perbarui baris komisi PENDING untuk sumber dalam rentang [start, end].
     * Baris PAID/CANCELLED tidak disentuh; baris PENDING yang sumbernya tak lagi memenuhi syarat dihapus.
     * @return int jumlah baris dibuat/diperbarui
     */
    public function sync(Carbon $start, Carbon $end, ?array $employeeIds = null): int
    {
        if (!Schema::hasTable('hr_commission_rules') || !Schema::hasTable('hr_commissions')) return 0;

        $rules = HrCommissionRule::where('is_active', true)->get();
        if ($rules->isEmpty()) return 0;

        // user_id → employee_id
        $userMap = HrEmployee::whereNotNull('user_id')
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('id', $employeeIds ?: [0]))
            ->pluck('id', 'user_id');
        if ($userMap->isEmpty()) return 0;

        $from = $start->copy()->startOfDay();
        $to   = $end->copy()->endOfDay();
        $count = 0;

        foreach ($rules as $rule) {
            $items = match ($rule->source) {
                'NEW_CUSTOMER'    => $this->customerItems($rule, $userMap, $from, $to),
                'TICKET_RESOLVED' => $this->ticketItems($rule, $userMap, $from, $to),
                default           => [],
            };

            $seen = [];
            foreach ($items as $it) {
                $seen[$it['source_type'] . ':' . $it['source_id']] = true;
                $row = HrCommission::where('rule_id', $rule->id)
                    ->where('source_type', $it['source_type'])->where('source_id', $it['source_id'])->first();
                if ($row) {
                    if ($row->status !== 'PENDING') continue; // PAID / CANCELLED tetap
                    if ($this->claimedByLockedSlip($row)) continue; // slip sudah disetujui → jangan ubah
                    $row->fill([
                        'employee_id' => $it['employee_id'],
                        'description' => $it['description'],
                        'amount'      => $it['amount'],
                        'earned_date' => $it['earned_date'],
                    ]);
                    if ($row->isDirty('employee_id')) $row->payslip_id = null; // pindah karyawan → lepas klaim
                    if ($row->isDirty()) {
                        $row->save();
                        $count++;
                    }
                } else {
                    HrCommission::create($it + ['rule_id' => $rule->id, 'status' => 'PENDING']);
                    $count++;
                }
            }

            // Sumber yang tak lagi memenuhi syarat (mis. sales diganti, tiket dibuka lagi) → hapus baris PENDING.
            HrCommission::where('rule_id', $rule->id)->where('status', 'PENDING')
                ->whereBetween('earned_date', [$from->toDateString(), $to->toDateString()])
                ->whereIn('employee_id', $userMap->values()->all())
                ->get()
                ->reject(fn (HrCommission $c) => isset($seen[$c->source_type . ':' . $c->source_id]) || $this->claimedByLockedSlip($c))
                ->each(fn (HrCommission $c) => $c->delete());
        }

        return $count;
    }

    /** Komisi PENDING karyawan yang belum diklaim (atau diklaim slip ini) dengan earned_date ≤ end. */
    public static function forSlip(HrPayslip|null $slip, int $employeeId, Carbon $end): Collection
    {
        if (!Schema::hasTable('hr_commissions')) return collect();

        return HrCommission::where('employee_id', $employeeId)
            ->where('status', 'PENDING')
            ->whereDate('earned_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('payslip_id')->when($slip, fn ($x) => $x->orWhere('payslip_id', $slip->id)))
            ->orderBy('earned_date')
            ->get();
    }

    /** Batalkan komisi (manual HR) — hanya PENDING. */
    public function cancel(HrCommission $c): HrCommission
    {
        if ($c->status !== 'PENDING') {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'Hanya komisi yang belum dibayar yang bisa dibatalkan.']);
        }
        $c->update(['status' => 'CANCELLED', 'payslip_id' => null]);
        return $c;
    }

    /** Baris diklaim slip yang bukan DRAFT (periode disetujui/dibayar). */
    private function claimedByLockedSlip(HrCommission $c): bool
    {
        return $c->payslip_id && HrPayslip::whereKey($c->payslip_id)->where('status', '!=', 'DRAFT')->exists();
    }

    // ── Sumber ───────────────────────────────────────────────────────────────
    private function customerItems(HrCommissionRule $rule, Collection $userMap, Carbon $from, Carbon $to): array
    {
        if (!Schema::hasTable('customers') || !Schema::hasColumn('customers', 'sales_id')) return [];
        $hasJoin = Schema::hasColumn('customers', 'join_date');

        $rows = DB::table('customers as c')
            ->leftJoin('packages as p', 'p.id', '=', 'c.package_id')
            ->whereIn('c.sales_id', $userMap->keys()->all())
            ->where(fn ($q) => $q->whereNull('c.status')->orWhereNotIn('c.status', self::EXCLUDED_CUSTOMER_STATUSES))
            ->when(Schema::hasColumn('customers', 'deleted_at'), fn ($q) => $q->whereNull('c.deleted_at'))
            ->where(function ($q) use ($from, $to, $hasJoin) {
                if ($hasJoin) {
                    $q->whereBetween('c.join_date', [$from->toDateString(), $to->toDateString()])
                      ->orWhere(fn ($x) => $x->whereNull('c.join_date')->whereBetween('c.created_at', [$from, $to]));
                } else {
                    $q->whereBetween('c.created_at', [$from, $to]);
                }
            })
            ->get(array_merge(['c.id', 'c.name', 'c.sales_id', 'c.created_at', 'p.price'], $hasJoin ? ['c.join_date'] : []));

        $out = [];
        foreach ($rows as $r) {
            $amount = $this->amountFor($rule, (float) ($r->price ?? 0));
            if ($amount <= 0) continue;
            $date = ($hasJoin && $r->join_date) ? Carbon::parse($r->join_date) : Carbon::parse($r->created_at);
            $out[] = [
                'employee_id' => (int) $userMap[$r->sales_id],
                'source_type' => 'customer',
                'source_id'   => (int) $r->id,
                'description' => mb_substr("{$rule->name}: pelanggan baru {$r->name}", 0, 255),
                'amount'      => $amount,
                'earned_date' => $date->toDateString(),
            ];
        }
        return $out;
    }

    private function ticketItems(HrCommissionRule $rule, Collection $userMap, Carbon $from, Carbon $to): array
    {
        if (!Schema::hasTable('tickets') || !Schema::hasColumn('tickets', 'resolved_by')) return [];
        $hasType = Schema::hasColumn('tickets', 'type');

        $rows = DB::table('tickets as t')
            ->leftJoin('customers as c', 'c.id', '=', 't.customer_id')
            ->leftJoin('packages as p', 'p.id', '=', 'c.package_id')
            ->whereIn('t.resolved_by', $userMap->keys()->all())
            ->whereBetween('t.resolved_at', [$from, $to])
            ->whereIn('t.status', ['resolved', 'closed'])
            ->when($hasType && $rule->ticket_type, fn ($q) => $q->where('t.type', $rule->ticket_type))
            ->get(['t.id', 't.ticket_number', 't.title', 't.resolved_by', 't.resolved_at', 'p.price']);

        $out = [];
        foreach ($rows as $r) {
            $amount = $this->amountFor($rule, (float) ($r->price ?? 0));
            if ($amount <= 0) continue;
            $out[] = [
                'employee_id' => (int) $userMap[$r->resolved_by],
                'source_type' => 'ticket',
                'source_id'   => (int) $r->id,
                'description' => mb_substr("{$rule->name}: tiket {$r->ticket_number} — {$r->title}", 0, 255),
                'amount'      => $amount,
                'earned_date' => Carbon::parse($r->resolved_at)->toDateString(),
            ];
        }
        return $out;
    }

    private function amountFor(HrCommissionRule $rule, float $packagePrice): float
    {
        return (float) round($rule->amount_type === 'PERCENT_PACKAGE'
            ? $packagePrice * (float) $rule->amount / 100
            : (float) $rule->amount);
    }
}

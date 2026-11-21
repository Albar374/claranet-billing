<?php

namespace App\Services;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Aturan wewenang HRIS (port dari PGT Attendance, Coordinator.php) disesuaikan ke
 * Spatie multi-role billing:
 * - "Kelompok" karyawan = hr_group, atau role billing pertamanya bila kosong.
 * - Koordinator = karyawan dengan coordinator_level KETUA/WAKIL; ia menyetujui tahap 1
 *   pengajuan anggota kelompoknya. Pengajuan WAKIL disetujui KETUA kelompok yang sama.
 * - Kelompok GUDANG (Admin Gudang) disetujui HR.
 * - Super = developer / Administrator (selalu boleh). HR = Edit menu Izin & Cuti.
 *   Finance = Edit menu Reimbursement.
 */
class HrAccess
{
    public const HR_PERMISSION      = 'absensi.leaves.index';
    public const FINANCE_PERMISSION = 'absensi.reimbursements.index';
    /** Kelompok yang tahap 1-nya disetujui HR, bukan koordinator. */
    public const HR_ROUTED_GROUPS   = ['GUDANG'];

    public static function isSuper(?User $user): bool
    {
        if (!$user) return false;
        return app(DeveloperRoleContextService::class)->canUseDeveloperBypass($user) || $user->hasRole('Administrator');
    }

    public static function isHr(?User $user): bool
    {
        return $user && StaffApiController::canEdit($user, self::HR_PERMISSION);
    }

    public static function isFinance(?User $user): bool
    {
        return $user && StaffApiController::canEdit($user, self::FINANCE_PERMISSION);
    }

    public static function group(HrEmployee $employee): string
    {
        if ($employee->hr_group) return $employee->hr_group;
        $employee->loadMissing('user.roles');
        return (string) ($employee->user?->roles->pluck('name')->first() ?? '');
    }

    public static function employeeOf(?User $user): ?HrEmployee
    {
        return $user ? HrEmployee::where('user_id', $user->id)->first() : null;
    }

    public static function isCoordinator(?HrEmployee $employee): bool
    {
        return $employee && in_array($employee->coordinator_level, ['KETUA', 'WAKIL'], true);
    }

    /** Pengajuan uang langsung ke finance (koordinator, finance, super tidak butuh tahap 1). */
    public static function skipsCoordinator(HrEmployee $requester): bool
    {
        $user = $requester->user;
        return self::isCoordinator($requester) || self::isFinance($user) || self::isSuper($user);
    }

    /** Boleh menyetujui tahap 1 (koordinator) untuk pengaju ini? */
    public static function canApproveStageOne(User $approver, HrEmployee $requester): bool
    {
        if (self::isSuper($approver)) return true;
        if ((int) $requester->user_id === (int) $approver->id) return false;

        $group = self::group($requester);
        if (in_array(strtoupper($group), self::HR_ROUTED_GROUPS, true)) {
            return self::isHr($approver);
        }

        $me = self::employeeOf($approver);
        if (!self::isCoordinator($me) || self::group($me) !== $group) return false;

        return $requester->coordinator_level === 'WAKIL' ? $me->coordinator_level === 'KETUA' : true;
    }

    /** User yang dinotifikasi untuk tahap 1 (sama dengan aturan canApproveStageOne). */
    public static function stageOneApprovers(HrEmployee $requester): Collection
    {
        $group = self::group($requester);
        if (in_array(strtoupper($group), self::HR_ROUTED_GROUPS, true)) {
            return self::usersWithEdit(self::HR_PERMISSION)->reject(fn ($u) => (int) $u->id === (int) $requester->user_id);
        }

        return HrEmployee::with('user.roles')->whereIn('coordinator_level', $requester->coordinator_level === 'WAKIL' ? ['KETUA'] : ['KETUA', 'WAKIL'])
            ->where('is_active', true)->where('id', '!=', $requester->id)->get()
            ->filter(fn ($e) => self::group($e) === $group && $e->user?->is_active)
            ->map(fn ($e) => $e->user)->values();
    }

    /** User aktif yang punya akses Edit ke menu tertentu (tanpa super / developer). */
    public static function usersWithEdit(string $permission): Collection
    {
        return User::with('roles')->where('is_active', true)
            ->whereHas('roles.permissions', fn ($q) => $q->where('name', $permission . '.edit'))
            ->get()->filter(fn ($u) => !app(DeveloperRoleContextService::class)->canUseDeveloperBypass($u))->values();
    }

    /**
     * Karyawan yang datanya boleh dilihat user: null = semua (super, HR, finance non-koordinator);
     * koordinator = kelompoknya sendiri; lainnya = dirinya saja.
     */
    public static function visibleEmployeeIds(User $user): ?array
    {
        $me = self::employeeOf($user);
        if (self::isSuper($user) || self::isHr($user)) return null;
        if (self::isFinance($user) && !self::isCoordinator($me)) return null;
        if (!$me) return [];
        if (!self::isCoordinator($me)) return [$me->id];

        $group = self::group($me);
        return HrEmployee::with('user.roles')->get()->filter(fn ($e) => self::group($e) === $group)->pluck('id')->push($me->id)->unique()->values()->all();
    }
}

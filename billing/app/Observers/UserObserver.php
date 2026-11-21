<?php

namespace App\Observers;

use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserObserver
{
    /**
     * Sinkronisasi user ke DB B setelah save.
     * - Shared staff (company_id=null)      → selalu di-sync ke DB B
     * - Admin Perusahaan B (company_id=2)   → wajib ada di DB B agar FK created_by
     *   pada prospect/customer/ticket/invoice yang dibuat dari portal B tidak gagal
     * - Admin Perusahaan A (company_id=1)   → tidak perlu di DB B
     *
     * Jika company_id berubah dari yang perlu-sync ke A-only, hapus dari DB B.
     */
    public function saved(User $user): void
    {
        $needsSync      = $this->needsSyncToCompanyB($user);
        $previouslySync = $this->originalNeededSync($user);

        if ($needsSync) {
            $this->syncToCompanyB($user);
        } elseif ($previouslySync && !$needsSync) {
            // Sebelumnya wajib di DB B (shared atau admin B), sekarang dipindah ke admin A → bersihkan
            DB::connection(CompanyContext::CONNECTION_B)->table('users')
                ->where('id', $user->id)->delete();
        }
    }

    /**
     * Hapus dari DB B saat user dihapus, kalau dia tadinya ada di sana.
     */
    public function deleted(User $user): void
    {
        if ($this->needsSyncToCompanyB($user)) {
            DB::connection(CompanyContext::CONNECTION_B)->table('users')
                ->where('id', $user->id)->delete();
        }
    }

    private function needsSyncToCompanyB(User $user): bool
    {
        return $user->company_id === null
            || (int) $user->company_id === CompanyContext::COMPANY_B;
    }

    private function originalNeededSync(User $user): bool
    {
        $orig = $user->getOriginal('company_id');
        return $orig === null || (int) $orig === CompanyContext::COMPANY_B;
    }

    private function syncToCompanyB(User $user): void
    {
        try {
            DB::connection(CompanyContext::CONNECTION_B)->table('users')->updateOrInsert(
                ['id' => $user->id],
                [
                    'id'          => $user->id,
                    // Pertahankan company_id asli — admin B tetap dikenali sebagai admin B di DB B.
                    'company_id'  => $user->company_id,
                    'name'        => $user->name,
                    'username'    => $user->username,
                    'email'       => $user->email,
                    'password'    => $user->password,
                    'phone'       => $user->phone,
                    'is_active'   => (int) $user->is_active,
                    'sales_token' => $user->sales_token,
                    'created_at'  => $user->created_at,
                    'updated_at'  => now(),
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('UserObserver: gagal sinkronisasi ke DB B', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
        }
    }
}

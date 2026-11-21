<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi satu kali user ke database perusahaan B.
 * Disinkron:
 *   - Shared staff (company_id=null)    → semua portal staf gabungan
 *   - Admin Perusahaan B (company_id=2) → wajib ada di DB B agar FK created_by
 *     pada record yang dibuat dari portal B tidak gagal
 *
 * Jalankan setelah setup awal atau saat ada user baru yang belum ter-sync:
 *   php artisan app:sync-shared-staff
 */
class SyncSharedStaff extends Command
{
    protected $signature   = 'app:sync-shared-staff';
    protected $description = 'Sinkronisasi user shared staff + admin Perusahaan B ke database perusahaan B.';

    public function handle(): void
    {
        $users = User::where(function ($q) {
            $q->whereNull('company_id')
              ->orWhere('company_id', CompanyContext::COMPANY_B);
        })->get();

        $this->info("Menyinkronkan {$users->count()} user ke DB B...");

        $synced = 0;
        $failed = 0;

        foreach ($users as $user) {
            try {
                DB::connection(CompanyContext::CONNECTION_B)->table('users')->updateOrInsert(
                    ['id' => $user->id],
                    [
                        'id'          => $user->id,
                        // Pertahankan company_id asli (null untuk shared, 2 untuk admin B)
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
                $synced++;
                $label = $user->company_id === null ? 'shared' : 'company B';
                $this->line("   <info>✓ [{$label}] {$user->name} (#{$user->id})</info>");
            } catch (\Throwable $e) {
                $failed++;
                $this->error("   Gagal sync {$user->name}: " . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info("Selesai: {$synced} berhasil, {$failed} gagal.");
    }
}

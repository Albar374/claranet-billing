<?php

namespace App\Console\Commands;

use App\Services\EmployeeDataService;
use Illuminate\Console\Command;

/**
 * Pengingat kontrak kerja ACTIVE yang berakhir 30/14/7/1 hari lagi (sekali per ambang) dan
 * dokumen karyawan yang kedaluwarsa ≤ 30 hari → notifikasi HR + karyawan (type contract.expiring).
 * Dijalankan harian 07:00 (routes/console.php). Kontrak: docs/hr-finance-v2-contract.md §7.
 */
class HrContractReminders extends Command
{
    protected $signature = 'hr:contract-reminders';

    protected $description = 'Kirim pengingat kontrak karyawan & dokumen yang akan berakhir (modul Absensi/HR)';

    public function handle(EmployeeDataService $service): int
    {
        try {
            $sent = $service->sendReminders();
            $this->info("Pengingat kontrak: {$sent['contracts']}, dokumen: {$sent['documents']}.");
        } catch (\Throwable $e) {
            $this->warn('Pengingat kontrak gagal: ' . $e->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

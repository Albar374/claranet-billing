<?php

namespace App\Jobs;

use App\Services\CompanyContext;
use App\Services\InvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendWaInvoiceNotificationsJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;
    public int $tries   = 1;

    public function __construct(
        public readonly array $invoiceIds,
        public readonly ?string $dbConnection = null,
    ) {}

    public function handle(InvoiceService $service): void
    {
        $total = count($this->invoiceIds);

        // Aplikasi multi-company: pin connection sesuai DB tempat invoice berada.
        // mysql = Perusahaan A, mysql_b = Perusahaan B.
        $conn = $this->dbConnection ?: CompanyContext::CONNECTION_A;
        DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);

        try {
            $sent = $service->sendWaForInvoiceIds($this->invoiceIds);
            Log::info("SendWaInvoiceNotificationsJob [{$conn}]: {$sent}/{$total} WA invoice terkirim.");
        } finally {
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            config(['database.default' => CompanyContext::CONNECTION_A]);
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('SendWaInvoiceNotificationsJob gagal: ' . $e->getMessage());
        $current = \Illuminate\Support\Facades\Cache::get('wa_bulk_progress', []);
        \Illuminate\Support\Facades\Cache::put('wa_bulk_progress', array_merge($current, [
            'status'      => 'failed',
            'finished_at' => now()->toDateTimeString(),
            'error'       => $e->getMessage(),
        ]), 86400);
    }
}

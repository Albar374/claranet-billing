<?php

namespace App\Jobs;

use App\Services\CompanyContext;
use App\Services\InvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BulkGenerateInvoicesJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;
    public int $tries   = 1;

    public function __construct(
        public readonly string $yearMonth,
        public readonly ?string $invoiceDate = null,
        public readonly ?string $dbConnection = null,
    ) {}

    public function handle(InvoiceService $service): void
    {
        // Aplikasi multi-company: pin connection sesuai DB target.
        // mysql = Perusahaan A, mysql_b = Perusahaan B.
        $conn = $this->dbConnection ?: CompanyContext::CONNECTION_A;
        DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);

        try {
            $count = $service->bulkGenerate($this->yearMonth, $this->invoiceDate);
            Log::info("BulkGenerateInvoicesJob [{$conn}]: {$count} invoice dibuat untuk {$this->yearMonth}");
        } finally {
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            config(['database.default' => CompanyContext::CONNECTION_A]);
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error("BulkGenerateInvoicesJob gagal untuk {$this->yearMonth}: " . $e->getMessage());
    }
}

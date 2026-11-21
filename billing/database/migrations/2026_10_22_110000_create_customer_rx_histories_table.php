<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat redaman (rx_power ONU) per pelanggan — direkam command
 * customers:record-rx-history pada tgl 1, 5, 10, 15, 20, 25; disimpan maks 1 bulan.
 * Dibuat di kedua DB perusahaan (A & B) karena tabel customers terpisah per DB.
 */
return new class extends Migration
{
    private array $conns = ['mysql', 'mysql_b'];

    public function up(): void
    {
        foreach ($this->conns as $c) {
            if (Schema::connection($c)->hasTable('customer_rx_histories')) continue;
            Schema::connection($c)->create('customer_rx_histories', function (Blueprint $t) {
                $t->id();
                $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $t->date('recorded_on');
                $t->decimal('rx_power', 6, 2)->nullable();   // dBm, null = ONU tak terbaca/offline
                $t->decimal('tx_power', 6, 2)->nullable();
                $t->string('onu_status', 20)->nullable();
                $t->timestamp('synced_at')->nullable();       // waktu data ONU terakhir disinkron dari OLT
                $t->timestamps();
                // Satu rekaman per pelanggan per tanggal — upsert idempoten walau
                // scheduler terpanggil dua kali.
                $t->unique(['customer_id', 'recorded_on']);
                $t->index('recorded_on');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->conns as $c) {
            Schema::connection($c)->dropIfExists('customer_rx_histories');
        }
    }
};

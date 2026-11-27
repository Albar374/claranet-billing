<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KUALITAS KONEKSI: peringatan koneksi tidak stabil (flapping) / offline lama per pelanggan,
 * dibuat scheduler quality:scan tiap 15 menit. Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('quality_alerts')) {
            Schema::create('quality_alerts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->string('type', 20);                        // flapping | long_offline
                $t->json('detail')->nullable();                // jumlah putus, jendela, penyebab, dst.
                $t->string('status', 20)->default('open');     // open | ticket_created | dismissed
                $t->unsignedBigInteger('ticket_id')->nullable();
                $t->unsignedBigInteger('handled_by')->nullable();
                $t->timestamps();
                $t->index(['status', 'created_at']);
                $t->index(['customer_id', 'type', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_alerts');
    }
};

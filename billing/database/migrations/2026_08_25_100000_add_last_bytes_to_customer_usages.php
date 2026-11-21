<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akumulasi pemakaian bulanan: `bytes_in`/`bytes_out` kini menyimpan TOTAL
 * akumulasi (di-reset tiap bulan), sedangkan `last_bytes_in`/`last_bytes_out`
 * menyimpan nilai counter sesi PPPoE terakhir untuk menghitung delta. Ini
 * mencegah "Pemakaian Tersimpan" hilang saat pelanggan konek ulang (counter
 * sesi PPPoE mulai dari 0 lagi setiap koneksi baru).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_usages', function (Blueprint $table) {
            $table->unsignedBigInteger('last_bytes_in')->default(0)->after('bytes_out');
            $table->unsignedBigInteger('last_bytes_out')->default(0)->after('last_bytes_in');
        });
    }

    public function down(): void
    {
        Schema::table('customer_usages', function (Blueprint $table) {
            $table->dropColumn(['last_bytes_in', 'last_bytes_out']);
        });
    }
};

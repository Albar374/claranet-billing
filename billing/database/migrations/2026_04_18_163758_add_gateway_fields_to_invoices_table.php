<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // Waktu expired order DOKU (untuk reuse URL yang masih valid)
            $table->timestamp('gateway_expires_at')->nullable()->after('gateway_order_id');
            // Bank code yang dipilih (untuk validasi reuse VA)
            $table->string('gateway_bank_code', 20)->nullable()->after('gateway_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['gateway_expires_at', 'gateway_bank_code']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reseller_withdrawals', function (Blueprint $table) {
            $table->string('surat_signed_file')->nullable()->after('proof_image');
            $table->string('kwitansi_admin_file')->nullable()->after('surat_signed_file');
            $table->string('kwitansi_signed_file')->nullable()->after('kwitansi_admin_file');
        });
    }

    public function down(): void
    {
        Schema::table('reseller_withdrawals', function (Blueprint $table) {
            $table->dropColumn(['surat_signed_file', 'kwitansi_admin_file', 'kwitansi_signed_file']);
        });
    }
};

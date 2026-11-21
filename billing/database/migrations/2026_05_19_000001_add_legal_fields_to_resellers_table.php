<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            // Identitas legal
            $table->string('npwp', 30)->nullable()->after('nik');
            $table->string('npwp_file')->nullable()->after('pks_file');
            $table->string('ktp_file')->nullable()->after('npwp_file');
            // Rekening bank — bank_account sudah ada (= nomor rekening), tinggal tambah nama bank
            $table->string('bank_name', 100)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            $table->dropColumn(['npwp', 'npwp_file', 'ktp_file', 'bank_name']);
        });
    }
};

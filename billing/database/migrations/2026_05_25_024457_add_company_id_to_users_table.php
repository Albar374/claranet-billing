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
        Schema::table('users', function (Blueprint $table) {
            // null  = staf bersama (teknisi/gudang/sales) — bisa lihat semua perusahaan
            // 1     = admin / user perusahaan A (DB default: mysql)
            // 2     = admin / user perusahaan B (DB: mysql_b)
            $table->unsignedTinyInteger('company_id')->nullable()->default(null)->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('company_id');
        });
    }
};

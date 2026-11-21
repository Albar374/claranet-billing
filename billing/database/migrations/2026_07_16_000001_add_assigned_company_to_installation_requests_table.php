<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_requests', function (Blueprint $table) {
            // Perusahaan tujuan saat request diproses admin: 'a' (mysql) atau 'b' (mysql_b).
            // NULL = belum diproses / belum ditentukan. InstallationRequest di-pin ke mysql
            // (data sales tunggal), kolom ini menandai ke DB mana calon pelanggan dibuat.
            if (!Schema::hasColumn('installation_requests', 'assigned_company')) {
                $table->string('assigned_company', 1)->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('installation_requests', function (Blueprint $table) {
            if (Schema::hasColumn('installation_requests', 'assigned_company')) {
                $table->dropColumn('assigned_company');
            }
        });
    }
};

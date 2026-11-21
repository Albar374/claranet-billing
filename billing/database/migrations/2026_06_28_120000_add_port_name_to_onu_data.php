<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            // Nama PON port (mis. "OLT-10-RAWAILAT-BARU") dari config OLT.
            $table->string('port_name', 191)->nullable()->after('port');
        });
    }

    public function down(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            $table->dropColumn('port_name');
        });
    }
};

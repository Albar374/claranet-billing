<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odps', function (Blueprint $table) {
            $table->foreignId('reseller_id')->nullable()->after('odc_id')
                  ->constrained('resellers')->nullOnDelete();
        });

        Schema::table('odcs', function (Blueprint $table) {
            $table->foreignId('reseller_id')->nullable()->after('zone_id')
                  ->constrained('resellers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('odps', function (Blueprint $table) {
            $table->dropForeign(['reseller_id']);
            $table->dropColumn('reseller_id');
        });

        Schema::table('odcs', function (Blueprint $table) {
            $table->dropForeign(['reseller_id']);
            $table->dropColumn('reseller_id');
        });
    }
};

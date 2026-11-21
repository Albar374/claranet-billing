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
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('pppoe_profiles', 'priority')) {
                $table->tinyInteger('priority')->nullable()->after('burst_time');
            }
            if (!Schema::hasColumn('pppoe_profiles', 'limit_at_up')) {
                $table->string('limit_at_up')->nullable()->after('priority');
            }
            if (!Schema::hasColumn('pppoe_profiles', 'limit_at_down')) {
                $table->string('limit_at_down')->nullable()->after('limit_at_up');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            $cols = array_filter(
                ['priority', 'limit_at_up', 'limit_at_down'],
                fn($col) => Schema::hasColumn('pppoe_profiles', $col)
            );
            if ($cols) $table->dropColumn(array_values($cols));
        });
    }
};

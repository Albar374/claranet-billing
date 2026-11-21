<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            $table->string('burst_limit_up')->nullable()->after('rate_limit_down');
            $table->string('burst_limit_down')->nullable()->after('burst_limit_up');
            $table->string('burst_threshold_up')->nullable()->after('burst_limit_down');
            $table->string('burst_threshold_down')->nullable()->after('burst_threshold_up');
            $table->string('burst_time')->nullable()->after('burst_threshold_down');
        });
    }

    public function down(): void
    {
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'burst_limit_up', 'burst_limit_down',
                'burst_threshold_up', 'burst_threshold_down',
                'burst_time',
            ]);
        });
    }
};

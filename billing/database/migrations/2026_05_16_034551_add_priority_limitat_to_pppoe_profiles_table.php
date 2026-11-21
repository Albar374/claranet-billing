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
            $table->tinyInteger('priority')->nullable()->after('burst_time');
            $table->string('limit_at_up')->nullable()->after('priority');
            $table->string('limit_at_down')->nullable()->after('limit_at_up');
        });
    }

    public function down(): void
    {
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            $table->dropColumn(['priority', 'limit_at_up', 'limit_at_down']);
        });
    }
};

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
        Schema::table('staff_notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('reseller_id')->nullable()->after('user_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('staff_notifications', function (Blueprint $table) {
            $table->dropColumn('reseller_id');
        });
    }
};

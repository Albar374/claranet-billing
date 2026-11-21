<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->json('technician_ids')->nullable()->after('technician_id');
            $table->unsignedBigInteger('new_odp_id')->nullable()->after('new_olt_sn');
            $table->foreign('new_odp_id')->references('id')->on('odps')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->dropForeign(['new_odp_id']);
            $table->dropColumn(['technician_ids', 'new_odp_id']);
        });
    }
};

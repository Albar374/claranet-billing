<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->string('new_olt_category', 10)->nullable()->after('new_olt_type'); // gpon / epon
            $table->json('new_olt_config')->nullable()->after('new_olt_category');     // gemport, tcont, vlan, etc.
        });
    }

    public function down(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->dropColumn(['new_olt_category', 'new_olt_config']);
        });
    }
};

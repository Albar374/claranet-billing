<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mikrotik_devices', function (Blueprint $table) {
            if (!Schema::hasColumn('mikrotik_devices', 'ssh_port')) {
                $table->unsignedSmallInteger('ssh_port')->nullable()->default(22)->after('port');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mikrotik_devices', function (Blueprint $table) {
            if (Schema::hasColumn('mikrotik_devices', 'ssh_port')) {
                $table->dropColumn('ssh_port');
            }
        });
    }
};

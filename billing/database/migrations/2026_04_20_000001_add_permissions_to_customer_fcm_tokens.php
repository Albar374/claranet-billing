<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_fcm_tokens', function (Blueprint $table) {
            $table->boolean('perm_camera')->default(false)->after('longitude');
            $table->boolean('perm_storage')->default(false)->after('perm_camera');
        });
    }

    public function down(): void
    {
        Schema::table('customer_fcm_tokens', function (Blueprint $table) {
            $table->dropColumn(['perm_camera', 'perm_storage']);
        });
    }
};

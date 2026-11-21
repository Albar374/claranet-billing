<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation_requests', function (Blueprint $table) {
            $table->string('house_photo', 500)->nullable()->after('maps_pin');
            $table->string('id_card_photo', 500)->nullable()->after('house_photo');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('sales_token', 32)->nullable()->unique()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('installation_requests', function (Blueprint $table) {
            $table->dropColumn(['house_photo', 'id_card_photo']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sales_token');
        });
    }
};

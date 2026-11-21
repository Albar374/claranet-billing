<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('photo_modem', 255)->nullable()->after('closed_at');
            $table->string('photo_odp', 255)->nullable()->after('photo_modem');
            $table->string('photo_fo_power', 255)->nullable()->after('photo_odp');
            $table->string('photo_speedtest', 255)->nullable()->after('photo_fo_power');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('photo_house')->nullable()->after('ktp_photo');
            $table->string('photo_modem')->nullable()->after('photo_house');
            $table->string('photo_odp')->nullable()->after('photo_modem');
            $table->string('photo_fo_power')->nullable()->after('photo_odp');
            $table->string('photo_speedtest')->nullable()->after('photo_fo_power');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['photo_house','photo_modem','photo_odp','photo_fo_power','photo_speedtest']);
        });
    }
};

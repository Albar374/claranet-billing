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
        Schema::table('customer_fcm_tokens', function (Blueprint $table) {
            $table->string('device_name',   150)->nullable()->after('platform');
            $table->string('device_brand',   80)->nullable()->after('device_name');
            $table->string('device_model',  100)->nullable()->after('device_brand');
            $table->string('android_version', 30)->nullable()->after('device_model');
            $table->string('app_version',    20)->nullable()->after('android_version');
            $table->string('app_build',      10)->nullable()->after('app_version');
            $table->string('ip_address',     45)->nullable()->after('app_build');
            $table->decimal('latitude',  10, 7)->nullable()->after('ip_address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->timestamp('last_login_at')->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('customer_fcm_tokens', function (Blueprint $table) {
            $table->dropColumn([
                'device_name','device_brand','device_model','android_version',
                'app_version','app_build','ip_address','latitude','longitude','last_login_at',
            ]);
        });
    }
};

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
        Schema::table('notification_channels', function (Blueprint $table) {
            $table->string('qiscus_template_name', 100)->nullable()->after('is_active');
            $table->string('qiscus_template_namespace', 100)->nullable()->after('qiscus_template_name');
            $table->string('qiscus_language_code', 10)->default('id')->after('qiscus_template_namespace');
        });
    }

    public function down(): void
    {
        Schema::table('notification_channels', function (Blueprint $table) {
            $table->dropColumn(['qiscus_template_name', 'qiscus_template_namespace', 'qiscus_language_code']);
        });
    }
};

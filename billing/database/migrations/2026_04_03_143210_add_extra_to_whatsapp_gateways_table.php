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
        Schema::table('whatsapp_gateways', function (Blueprint $table) {
            $table->json('extra')->nullable()->after('sender_number');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_gateways', function (Blueprint $table) {
            $table->dropColumn('extra');
        });
    }
};

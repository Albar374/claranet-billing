<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales_leads')) return;
        Schema::table('sales_leads', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_leads', 'existing_isp')) {
                $table->string('existing_isp', 150)->nullable()->after('notes');
            }
            if (!Schema::hasColumn('sales_leads', 'existing_fee')) {
                $table->unsignedBigInteger('existing_fee')->nullable()->after('existing_isp');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales_leads')) return;
        Schema::table('sales_leads', function (Blueprint $table) {
            $table->dropColumn(['existing_isp', 'existing_fee']);
        });
    }
};

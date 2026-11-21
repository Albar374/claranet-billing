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
        Schema::table('prospect_customers', function (Blueprint $table) {
            $table->string('suggested_customer_id', 30)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            $table->dropColumn('suggested_customer_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom `sales_name` di prospect_customers: nama sales yang diketik MANUAL (tidak ada di
 * daftar user). Bila sales dipilih dari daftar → sales_id terisi, sales_name null.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prospect_customers') && !Schema::hasColumn('prospect_customers', 'sales_name')) {
            Schema::table('prospect_customers', function (Blueprint $table) {
                $table->string('sales_name', 150)->nullable()->after('sales_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prospect_customers') && Schema::hasColumn('prospect_customers', 'sales_name')) {
            Schema::table('prospect_customers', function (Blueprint $table) {
                $table->dropColumn('sales_name');
            });
        }
    }
};

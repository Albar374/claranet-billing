<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom `sales_name` menyimpan nama sales mentah dari import Excel.
 * Tujuannya: jika nama sales TIDAK cocok dengan user di sistem (sales_id NULL),
 * datanya tetap tersimpan agar bisa dilihat di detail customer.
 *
 * Saat sales cocok dengan user, kedua kolom (sales_id + sales_name) diisi.
 *
 * Auto-replicated ke mysql_b lewat AppServiceProvider::autoMigrate().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'sales_name')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('sales_name', 150)->nullable()->after('sales_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'sales_name')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('sales_name');
            });
        }
    }
};

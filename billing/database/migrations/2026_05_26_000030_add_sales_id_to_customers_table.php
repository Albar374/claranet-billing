<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'sales_id')) {
            Schema::table('customers', function (Blueprint $table) {
                // FK ke users.id (sales role). nullOnDelete supaya pelanggan tidak ikut
                // terhapus saat akun sales dihapus.
                $table->foreignId('sales_id')
                    ->nullable()
                    ->after('reseller_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'sales_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropForeign(['sales_id']);
                $table->dropColumn('sales_id');
            });
        }
    }
};

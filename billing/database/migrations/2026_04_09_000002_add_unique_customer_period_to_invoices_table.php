<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hapus duplikat sebelum menambah constraint (simpan yang id terkecil per customer+periode)
        DB::statement('
            DELETE i1 FROM invoices i1
            INNER JOIN invoices i2
                ON i2.customer_id = i1.customer_id
                AND i2.period_start = i1.period_start
                AND i2.id < i1.id
        ');

        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['customer_id', 'period_start'], 'invoices_customer_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoices_customer_period_unique');
        });
    }
};

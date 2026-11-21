<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('customers', 'tax_enabled')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('tax_enabled');
            });
        }
        if (Schema::hasColumn('prospect_customers', 'tax_enabled')) {
            Schema::table('prospect_customers', function (Blueprint $table) {
                $table->dropColumn('tax_enabled');
            });
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'tax_enabled')) {
                $table->boolean('tax_enabled')->default(false);
            }
        });
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (!Schema::hasColumn('prospect_customers', 'tax_enabled')) {
                $table->boolean('tax_enabled')->default(false);
            }
        });
    }
};

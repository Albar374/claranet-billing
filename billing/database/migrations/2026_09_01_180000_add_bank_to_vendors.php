<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data rekening vendor untuk pencairan bagi hasil. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('bank_name', 60)->nullable()->after('address');
            $table->string('bank_account', 60)->nullable()->after('bank_name');
            $table->string('bank_holder', 150)->nullable()->after('bank_account');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'bank_account', 'bank_holder']);
        });
    }
};

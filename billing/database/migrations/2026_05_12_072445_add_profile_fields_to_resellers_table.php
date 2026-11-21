<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            $table->string('owner_name')->nullable()->after('name');
            $table->string('nik', 20)->nullable()->after('owner_name');
            $table->string('whatsapp', 30)->nullable()->after('phone');
            $table->string('bank_account')->nullable()->after('address');
            $table->string('pks_file')->nullable()->after('bank_account');
        });
    }

    public function down(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            $table->dropColumn(['owner_name', 'nik', 'whatsapp', 'bank_account', 'pks_file']);
        });
    }
};

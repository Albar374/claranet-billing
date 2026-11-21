<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            $table->string('onu_name', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            $table->string('onu_name', 100)->nullable()->change();
        });
    }
};

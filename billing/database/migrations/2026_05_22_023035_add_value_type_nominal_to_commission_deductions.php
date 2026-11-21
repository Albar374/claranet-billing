<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_deductions', function (Blueprint $table) {
            $table->enum('value_type', ['percent', 'nominal'])->default('percent')->after('percent');
            $table->decimal('nominal', 15, 2)->default(0)->after('value_type');
        });
    }

    public function down(): void
    {
        Schema::table('commission_deductions', function (Blueprint $table) {
            $table->dropColumn(['value_type', 'nominal']);
        });
    }
};

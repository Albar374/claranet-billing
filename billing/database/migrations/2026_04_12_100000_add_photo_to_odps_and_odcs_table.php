<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odps', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('notes');
        });

        Schema::table('odcs', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('odps', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
        Schema::table('odcs', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};

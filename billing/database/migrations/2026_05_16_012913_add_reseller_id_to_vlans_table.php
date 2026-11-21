<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vlans', function (Blueprint $table) {
            $table->unsignedBigInteger('reseller_id')->nullable()->after('id');
            $table->foreign('reseller_id')->references('id')->on('resellers')->onDelete('cascade');
            $table->index('reseller_id');
        });
    }

    public function down(): void
    {
        Schema::table('vlans', function (Blueprint $table) {
            $table->dropForeign(['reseller_id']);
            $table->dropIndex(['reseller_id']);
            $table->dropColumn('reseller_id');
        });
    }
};

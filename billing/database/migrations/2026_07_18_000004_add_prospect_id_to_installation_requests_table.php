<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('installation_requests')) return;
        Schema::table('installation_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('installation_requests', 'prospect_id')) {
                // ID prospect_customers (di DB assigned_company) hasil "toPending".
                // Tanpa FK karena prospect berada di DB perusahaan tujuan (a/b).
                $table->unsignedBigInteger('prospect_id')->nullable()->after('assigned_company');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('installation_requests')) return;
        Schema::table('installation_requests', function (Blueprint $table) {
            $table->dropColumn('prospect_id');
        });
    }
};

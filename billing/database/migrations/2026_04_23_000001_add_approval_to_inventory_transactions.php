<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('returned_at');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');
            $table->timestamp('rejected_at')->nullable()->after('approved_by');
            $table->text('rejected_reason')->nullable()->after('rejected_at');
        });

        // Backfill: anggap semua transaksi lama sudah diapprove supaya tidak terlihat "pending"
        DB::table('inventory_transactions')->whereNull('approved_at')
            ->update(['approved_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'approved_by', 'rejected_at', 'rejected_reason']);
        });
    }
};

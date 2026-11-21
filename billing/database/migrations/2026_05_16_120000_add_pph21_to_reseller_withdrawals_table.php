<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reseller_withdrawals', function (Blueprint $table) {
            $table->decimal('pph21_amount', 15, 2)->default(0)->after('amount');
            $table->decimal('net_amount', 15, 2)->nullable()->after('pph21_amount');
        });
    }

    public function down(): void
    {
        Schema::table('reseller_withdrawals', function (Blueprint $table) {
            $table->dropColumn(['pph21_amount', 'net_amount']);
        });
    }
};

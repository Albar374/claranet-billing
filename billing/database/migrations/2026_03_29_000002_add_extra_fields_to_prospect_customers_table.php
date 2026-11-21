<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (!Schema::hasColumn('prospect_customers', 'id_card_photo')) {
                $table->string('id_card_photo')->nullable()->after('id_card');
            }
            if (!Schema::hasColumn('prospect_customers', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('installation_address');
            }
            if (!Schema::hasColumn('prospect_customers', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('prospect_customers', 'sales_id')) {
                $table->foreignId('sales_id')->nullable()->constrained('users')->nullOnDelete()->after('created_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            $table->dropForeign(['sales_id']);
            $table->dropColumn(['id_card_photo', 'latitude', 'longitude', 'sales_id']);
        });
    }
};

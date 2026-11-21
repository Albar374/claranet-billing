<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 500)->nullable();
            $table->boolean('is_device_swap')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('repair_type_id')->nullable()->after('complaint_type_id')->constrained('repair_types')->nullOnDelete();
            // For device swap: old device = inventory_transaction id that customer currently holds
            $table->unsignedBigInteger('old_device_trx_id')->nullable()->after('repair_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropForeign(['repair_type_id']);
            $table->dropColumn(['repair_type_id', 'old_device_trx_id']);
        });
        Schema::dropIfExists('repair_types');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_point_logs')) return;
        Schema::create('customer_point_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->integer('points'); // positive = tambah, negative = kurang
            $table->string('type', 30)->default('manual'); // manual, bonus, referral, invoice_paid
            $table->string('description', 200)->nullable();
            $table->nullableMorphs('pointable'); // invoice, ticket, etc.
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_point_logs');
    }
};

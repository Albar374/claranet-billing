<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedInteger('total_points')->default(0)->after('notes');
        });

        Schema::create('customer_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('points'); // positive = earn, negative = redeem/adjust
            $table->decimal('amount', 12, 2)->nullable(); // pembayaran yang menghasilkan poin (untuk earn)
            $table->string('source', 50)->default('payment'); // payment | adjustment | redeem
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_points');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('total_points');
        });
    }
};

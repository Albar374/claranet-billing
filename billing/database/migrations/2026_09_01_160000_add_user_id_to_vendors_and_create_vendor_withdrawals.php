<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor bisa ditautkan ke user teknisi (checkbox "Vendor" saat tambah/edit user):
 *  - vendors.user_id → user teknisi pemilik vendor (nullable; vendor manual admin tetap null).
 * Pencairan bagi hasil vendor (mirror reseller_withdrawals): vendor_withdrawals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->after('id')->index();
        });

        Schema::create('vendor_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('status', 20)->default('pending'); // pending|processing|completed|rejected
            $table->text('notes')->nullable();
            $table->string('proof_image')->nullable();          // bukti transfer (admin upload saat selesai)
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['vendor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_withdrawals');
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn('user_id');
        });
    }
};

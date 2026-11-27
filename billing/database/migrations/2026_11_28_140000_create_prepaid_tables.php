<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PAKET PRABAYAR — pelanggan prabayar membeli masa aktif (mis. 1/7/30 hari) dari Saldo.
 *  - customers.billing_type : postpaid (default, ditagih bulanan) | prepaid (tidak ditagih bulanan)
 *  - prepaid_products       : produk masa aktif (package_id null = berlaku untuk paket apa pun;
 *                             diisi = hanya ditawarkan ke pelanggan berpaket tsb, kecepatan dari paket)
 *  - prepaid_periods        : masa aktif yang dibeli/diberikan (active → expired/cancelled);
 *                             pembelian saat masih aktif disambung dari expires_at sebelumnya.
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'billing_type')) {
            Schema::table('customers', function (Blueprint $t) {
                $t->string('billing_type', 10)->default('postpaid')->index();
            });
        }

        if (!Schema::hasTable('prepaid_products')) {
            Schema::create('prepaid_products', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->text('description')->nullable();
                $t->unsignedBigInteger('package_id')->nullable()->index();
                $t->unsignedInteger('days')->default(30);
                $t->decimal('price', 12, 2)->default(0);
                $t->boolean('is_active')->default(true);
                $t->integer('sort')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('prepaid_periods')) {
            Schema::create('prepaid_periods', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('product_id')->nullable()->index();
                $t->string('product_name', 120)->nullable();      // snapshot nama produk
                $t->unsignedInteger('days')->default(0);
                $t->decimal('price', 12, 2)->default(0);
                $t->timestamp('started_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->string('status', 20)->default('active');      // active | expired | cancelled
                $t->string('source', 20)->default('portal');      // portal | app | admin
                $t->unsignedBigInteger('wallet_transaction_id')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('note', 255)->nullable();
                $t->timestamp('reminded_at')->nullable();         // pengingat H-1 terkirim
                $t->timestamps();
                $t->index(['status', 'expires_at']);
                $t->index(['customer_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prepaid_periods');
        Schema::dropIfExists('prepaid_products');
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'billing_type')) {
            Schema::table('customers', function (Blueprint $t) {
                $t->dropIndex(['billing_type']);
                $t->dropColumn('billing_type');
            });
        }
    }
};

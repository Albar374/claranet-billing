<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POIN LOYALITAS — memperluas sistem poin yang SUDAH ADA (customer_points + customers.total_points,
 * poin per kelipatan pembayaran dari InvoiceService::pay), tidak membuat ledger baru:
 *  - customer_points.ref        : kunci idempoten per pelanggan (mis. "ontime:123", "redeem:5") — unik
 *  - customer_points.expires_at : kapan poin baris ini hangus (null = tidak hangus)
 *  - customer_points.remaining  : sisa poin baris "earn" yang belum terpakai/hangus (FIFO, null = tidak dilacak)
 *  - loyalty_rewards            : katalog hadiah (saldo | boost | invoice_discount)
 *  - loyalty_redemptions        : riwayat penukaran poin
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_points')) {
            $add = [
                'ref'        => !Schema::hasColumn('customer_points', 'ref'),
                'expires_at' => !Schema::hasColumn('customer_points', 'expires_at'),
                'remaining'  => !Schema::hasColumn('customer_points', 'remaining'),
            ];
            if (in_array(true, $add, true)) {
                Schema::table('customer_points', function (Blueprint $t) use ($add) {
                    if ($add['ref'])        $t->string('ref', 100)->nullable();
                    if ($add['expires_at']) $t->timestamp('expires_at')->nullable();
                    if ($add['remaining'])  $t->integer('remaining')->nullable();
                });
            }
            if (!Schema::hasIndex('customer_points', 'customer_points_customer_ref_unique')) {
                Schema::table('customer_points', function (Blueprint $t) {
                    $t->unique(['customer_id', 'ref'], 'customer_points_customer_ref_unique');
                });
            }
            if (!Schema::hasIndex('customer_points', 'customer_points_remaining_expires_index')) {
                Schema::table('customer_points', function (Blueprint $t) {
                    $t->index(['remaining', 'expires_at'], 'customer_points_remaining_expires_index');
                });
            }
        }

        if (!Schema::hasTable('loyalty_rewards')) {
            Schema::create('loyalty_rewards', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->string('description', 500)->nullable();
                $t->string('type', 20)->default('saldo');                 // saldo | boost | invoice_discount
                $t->unsignedInteger('points')->default(100);              // biaya poin
                $t->unsignedInteger('value')->default(0);                 // Rp (saldo / potongan invoice)
                $t->unsignedBigInteger('speed_boost_id')->nullable();     // type boost
                $t->boolean('is_active')->default(true);
                $t->integer('sort')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('loyalty_redemptions')) {
            Schema::create('loyalty_redemptions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('reward_id')->nullable()->index();
                $t->string('reward_name', 120)->nullable();               // snapshot
                $t->string('type', 20);
                $t->unsignedInteger('points');
                $t->unsignedInteger('value')->default(0);
                $t->string('status', 20)->default('pending');             // pending | done | failed
                $t->string('source', 20)->default('portal');              // portal | app | admin
                $t->string('result_ref', 120)->nullable();                // WalletTransaction:1 / CustomerBoost:2 / PromoCredit:3
                $t->string('error', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['customer_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_redemptions');
        Schema::dropIfExists('loyalty_rewards');
        if (Schema::hasTable('customer_points')) {
            try {
                Schema::table('customer_points', function (Blueprint $t) {
                    $t->dropUnique('customer_points_customer_ref_unique');
                });
            } catch (\Throwable) {}
            try {
                Schema::table('customer_points', function (Blueprint $t) {
                    $t->dropIndex('customer_points_remaining_expires_index');
                });
            } catch (\Throwable) {}
            foreach (['ref', 'expires_at', 'remaining'] as $col) {
                if (Schema::hasColumn('customer_points', $col)) {
                    Schema::table('customer_points', fn (Blueprint $t) => $t->dropColumn($col));
                }
            }
        }
    }
};

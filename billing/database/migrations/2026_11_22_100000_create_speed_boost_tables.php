<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur SPEED BOOST — tambahan kecepatan sementara, dibayar dari Saldo pelanggan.
 *  - speed_boosts    : produk boost (rate limit "50M", durasi jam, harga)
 *  - customer_boosts : boost yang dibeli/diberikan ke pelanggan (aktif → expired/cancelled/failed)
 *    network_mode/network_target : apa yang DITERAPKAN ke jaringan (static|radius|mikrotik + nama
 *    queue/group/profil boost) — dipakai revert untuk memastikan hanya membatalkan boost miliknya
 *    sendiri (bila sudah diganti isolir/ubah paket, revert tidak menimpa).
 * Per perusahaan (koneksi default, seperti tabel saldo). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('speed_boosts')) {
            Schema::create('speed_boosts', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->text('description')->nullable();
                $t->string('rate_limit_up', 20)->nullable();     // format MikroTik, mis. "50M"
                $t->string('rate_limit_down', 20)->nullable();
                $t->string('mikrotik_profile', 100)->nullable(); // profil PPPoE boost (MikroTik non-RADIUS); null = dibuat otomatis
                $t->unsignedInteger('duration_hours')->default(24);
                $t->decimal('price', 12, 2)->default(0);
                $t->boolean('is_active')->default(true);
                $t->integer('sort_order')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('customer_boosts')) {
            Schema::create('customer_boosts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('speed_boost_id')->index();
                $t->enum('status', ['active', 'expired', 'cancelled', 'failed'])->default('active');
                $t->timestamp('starts_at')->nullable();
                $t->timestamp('ends_at')->nullable();
                $t->decimal('price', 12, 2)->default(0);
                $t->unsignedBigInteger('wallet_transaction_id')->nullable();
                $t->string('source', 20)->default('portal');     // portal | app | admin
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('network_mode', 20)->nullable();      // static | radius | mikrotik
                $t->string('network_target', 120)->nullable();   // queue / group RADIUS / profil boost
                $t->text('error')->nullable();
                $t->timestamp('reverted_at')->nullable();
                $t->timestamps();
                $t->index(['status', 'ends_at']);
                $t->index(['customer_id', 'status']);
            });
        } else {
            Schema::table('customer_boosts', function (Blueprint $t) {
                if (!Schema::hasColumn('customer_boosts', 'network_mode'))   $t->string('network_mode', 20)->nullable();
                if (!Schema::hasColumn('customer_boosts', 'network_target')) $t->string('network_target', 120)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_boosts');
        Schema::dropIfExists('speed_boosts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FUP & NIGHT BOOST (App\Support\Features\Fup\Fup).
 *  - fup_rules            : aturan per paket (kuota bulanan GB → kecepatan throttle; jendela malam dengan
 *                           kecepatan lebih tinggi + opsi pemakaian malam tidak dihitung)
 *  - fup_topups           : produk tambahan kuota (GB) dibeli dari Saldo
 *  - customer_fup_topups  : pembelian/pemberian tambahan kuota untuk periode tagihan berjalan
 *  - fup_usages           : meteran pemakaian per pelanggan per periode tagihan (sampel radacct tiap run fup:run)
 *  - customer_fup_states  : status jaringan yang sedang diterapkan FUP (throttle/night) + kursor sampel radacct
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fup_rules')) {
            Schema::create('fup_rules', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('package_id')->unique();
                $t->boolean('is_active')->default(true);
                $t->decimal('quota_gb', 10, 2)->nullable();           // null/0 = tanpa kuota
                $t->string('throttle_rate_up', 20)->nullable();        // mis. 2M
                $t->string('throttle_rate_down', 20)->nullable();      // mis. 5M
                $t->boolean('night_enabled')->default(false);
                $t->string('night_start', 5)->nullable();              // HH:MM
                $t->string('night_end', 5)->nullable();                // HH:MM (boleh melewati tengah malam)
                $t->string('night_rate_up', 20)->nullable();
                $t->string('night_rate_down', 20)->nullable();
                $t->boolean('night_uncounted')->default(false);        // pemakaian di jendela malam tidak dihitung kuota
                $t->boolean('night_for_throttled')->default(true);     // kecepatan malam juga berlaku saat throttle
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('fup_topups')) {
            Schema::create('fup_topups', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->text('description')->nullable();
                $t->unsignedBigInteger('package_id')->nullable()->index(); // null = semua paket ber-FUP
                $t->decimal('gb', 10, 2)->default(10);
                $t->decimal('price', 12, 2)->default(0);
                $t->unsignedInteger('days')->default(0);               // 0 = sampai akhir periode tagihan
                $t->boolean('is_active')->default(true);
                $t->integer('sort')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('customer_fup_topups')) {
            Schema::create('customer_fup_topups', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('fup_topup_id')->nullable()->index();
                $t->string('name', 120)->nullable();                   // snapshot nama produk
                $t->date('period_start');
                $t->decimal('gb', 10, 2)->default(0);
                $t->decimal('price', 12, 2)->default(0);
                $t->timestamp('expires_at')->nullable();
                $t->string('source', 20)->default('portal');           // portal | app | admin
                $t->unsignedBigInteger('wallet_transaction_id')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('note', 255)->nullable();
                $t->timestamps();
                $t->index(['customer_id', 'period_start']);
            });
        }

        if (!Schema::hasTable('fup_usages')) {
            Schema::create('fup_usages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id');
                $t->date('period_start');
                $t->date('period_end');                                // eksklusif (awal periode berikutnya)
                $t->unsignedBigInteger('counted_bytes')->default(0);   // dihitung ke kuota
                $t->unsignedBigInteger('night_bytes')->default(0);     // jendela malam (tidak dihitung)
                $t->timestamp('warned_at')->nullable();                // notifikasi fup_warning terkirim
                $t->timestamp('throttled_at')->nullable();             // notifikasi fup_throttled terkirim (reset saat top-up)
                $t->timestamps();
                $t->unique(['customer_id', 'period_start']);
            });
        }

        if (!Schema::hasTable('customer_fup_states')) {
            Schema::create('customer_fup_states', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->unique();
                $t->string('applied', 10)->nullable();                 // null | throttle | night
                $t->string('network_mode', 10)->nullable();            // static | radius | mikrotik
                $t->string('network_target', 100)->nullable();         // group/profil/queue yang dipasang FUP
                $t->string('applied_rate', 60)->nullable();
                $t->unsignedBigInteger('applied_package_id')->nullable();
                $t->timestamp('applied_at')->nullable();
                $t->text('cursor')->nullable();                        // JSON {radacctid: bytes}
                $t->timestamp('sampled_at')->nullable();
                $t->text('error')->nullable();
                $t->timestamps();
                $t->index('applied');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_fup_states');
        Schema::dropIfExists('fup_usages');
        Schema::dropIfExists('customer_fup_topups');
        Schema::dropIfExists('fup_topups');
        Schema::dropIfExists('fup_rules');
    }
};

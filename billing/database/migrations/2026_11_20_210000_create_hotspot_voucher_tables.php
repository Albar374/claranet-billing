<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher Hotspot MikroTik (gaya Mikhmon/PHPNuxBill):
 *  - hotspot_voucher_profiles : profil/paket voucher (router, user-profile hotspot, durasi, kuota, harga)
 *  - hotspot_voucher_batches  : batch generate (qty, status kirim ke router)
 *  - hotspot_vouchers         : kode voucher individual + status (baru/terjual/aktif/terpakai/kadaluarsa)
 *  - hotspot_voucher_sales    : penjualan (admin/kasir atau mitra) → pendapatan
 *
 * Tanpa foreign key (pola multi-perusahaan mysql / mysql_b). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hotspot_voucher_profiles')) {
            Schema::create('hotspot_voucher_profiles', function (Blueprint $t) {
                $t->id();
                $t->string('name', 100);
                $t->unsignedBigInteger('mikrotik_device_id')->nullable()->index();
                $t->string('hotspot_profile', 100)->default('default'); // /ip/hotspot/user/profile
                $t->string('hotspot_server', 100)->nullable();          // null/all = semua server
                $t->string('limit_uptime', 30)->nullable();             // format RouterOS: 3h, 1d, 1w2d
                $t->unsignedInteger('validity_hours')->nullable();      // masa berlaku sejak login pertama
                $t->unsignedInteger('quota_mb')->nullable();            // limit-bytes-total (opsional)
                $t->decimal('price', 12, 2)->default(0);                // harga jual ke end-user
                $t->decimal('mitra_price', 12, 2)->default(0);          // harga untuk mitra
                $t->unsignedTinyInteger('code_length')->default(6);
                $t->string('code_format', 20)->default('num');          // num|upper|lower|alnum_upper|alnum_lower|mixed
                $t->string('prefix', 10)->nullable();
                $t->string('user_mode', 10)->default('voucher');        // voucher (user=pass) | userpass
                $t->string('login_url', 191)->nullable();               // http://hotspot.lan/login (untuk QR)
                $t->string('color', 20)->nullable();                    // warna kartu
                $t->boolean('mitra_enabled')->default(true);
                $t->boolean('is_active')->default(true);
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('hotspot_voucher_batches')) {
            Schema::create('hotspot_voucher_batches', function (Blueprint $t) {
                $t->id();
                $t->string('code', 40)->unique();                       // VC-YYMMDD-XXXX (juga comment di router)
                $t->unsignedBigInteger('profile_id')->index();
                $t->unsignedBigInteger('reseller_id')->nullable()->index(); // batch dibuat untuk mitra
                $t->unsignedInteger('qty')->default(0);
                $t->string('push_status', 20)->default('pending');      // pending|partial|pushed|failed
                $t->timestamp('pushed_at')->nullable();
                $t->text('push_message')->nullable();
                $t->timestamp('synced_at')->nullable();
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('hotspot_vouchers')) {
            Schema::create('hotspot_vouchers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('batch_id')->index();
                $t->unsignedBigInteger('profile_id')->index();
                $t->unsignedBigInteger('reseller_id')->nullable()->index();
                $t->unsignedBigInteger('sale_id')->nullable()->index();
                $t->string('username', 64)->unique();
                $t->string('password', 64);
                $t->string('status', 20)->default('baru')->index();     // baru|terjual|aktif|terpakai|kadaluarsa
                $t->decimal('price', 12, 2)->default(0);
                $t->decimal('mitra_price', 12, 2)->default(0);
                $t->boolean('pushed')->default(false)->index();
                $t->timestamp('sold_at')->nullable();
                $t->timestamp('first_used_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->unsignedInteger('uptime_seconds')->default(0);
                $t->unsignedBigInteger('bytes_used')->default(0);
                $t->string('last_mac', 32)->nullable();
                $t->timestamp('last_synced_at')->nullable();
                $t->timestamps();
                $t->index(['profile_id', 'status']);
            });
        }

        if (!Schema::hasTable('hotspot_voucher_sales')) {
            Schema::create('hotspot_voucher_sales', function (Blueprint $t) {
                $t->id();
                $t->string('sale_number', 40)->unique();                // VS-YYYYMM-####
                $t->string('channel', 20)->default('admin');            // admin | mitra
                $t->unsignedBigInteger('profile_id')->nullable()->index();
                $t->unsignedBigInteger('reseller_id')->nullable()->index();
                $t->string('buyer_name', 120)->nullable();
                $t->string('buyer_phone', 30)->nullable();
                $t->unsignedInteger('qty')->default(0);
                $t->decimal('unit_price', 12, 2)->default(0);
                $t->decimal('total', 14, 2)->default(0);
                $t->string('payment_status', 20)->default('paid')->index(); // paid | unpaid
                $t->string('payment_method', 30)->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->unsignedBigInteger('finance_transaction_id')->nullable();
                $t->unsignedBigInteger('sold_by')->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
                $t->index(['channel', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_voucher_sales');
        Schema::dropIfExists('hotspot_vouchers');
        Schema::dropIfExists('hotspot_voucher_batches');
        Schema::dropIfExists('hotspot_voucher_profiles');
    }
};

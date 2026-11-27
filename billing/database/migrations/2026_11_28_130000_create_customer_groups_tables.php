<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AKUN INDUK (corporate / multi-lokasi): satu pemilik (PIC) dengan banyak akun layanan.
 *  - customer_groups         : data akun induk + mode tagihan (consolidated|separate) + notify_members.
 *  - customer_group_members  : anggota (customer_id unik → satu pelanggan hanya di satu akun induk).
 * Invoice tetap per layanan; tagihan gabungan = rekap invoice anggota per periode.
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_groups')) {
            Schema::create('customer_groups', function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->string('pic_name')->nullable();
                $t->string('pic_phone', 30)->nullable();
                $t->string('pic_email')->nullable();
                $t->text('address')->nullable();
                $t->string('npwp', 30)->nullable();
                $t->string('billing_mode', 20)->default('consolidated'); // consolidated|separate
                $t->boolean('notify_members')->default(true);
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('last_sent_at')->nullable();
                $t->timestamps();
                $t->index('name');
            });
        }

        if (!Schema::hasTable('customer_group_members')) {
            Schema::create('customer_group_members', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('group_id')->index();
                $t->unsignedBigInteger('customer_id')->unique();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_group_members');
        Schema::dropIfExists('customer_groups');
    }
};

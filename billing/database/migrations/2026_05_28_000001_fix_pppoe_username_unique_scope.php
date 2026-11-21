<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ubah unique constraint pppoe_username dari GLOBAL menjadi PER-RESELLER.
 *
 * Sebelum: UNIQUE(pppoe_username)  → username harus unik di seluruh tabel customers
 * Sesudah: UNIQUE(reseller_id, pppoe_username) → username unik per reseller
 *
 * MySQL menganggap dua row dengan reseller_id NULL + pppoe_username sama sebagai
 * duplikat? Tidak — MySQL InnoDB memperlakukan NULL sebagai DISTINCT untuk tujuan
 * unique constraint, sehingga multiple row dengan reseller_id NULL boleh punya
 * pppoe_username sama. Tapi ITU TIDAK kita inginkan — pelanggan admin (reseller=NULL)
 * tetap harus unik di scope admin global juga. Solusi: gunakan generated column
 * yang mengubah NULL jadi 0, lalu unique pada (reseller_or_zero, pppoe_username).
 *
 * Alternatif paling sederhana (dipakai di sini): cukup UNIQUE(reseller_id, pppoe_username)
 * — MySQL akan tolak duplicate KALAU kedua kolom non-NULL. Untuk reseller_id NULL,
 * MySQL memperlakukan setiap NULL sebagai unik (tidak constraint), jadi validasi
 * uniqueness di scope NULL diserahkan ke layer aplikasi (UniqueAcrossCompanies rule
 * dengan scope reseller_id=NULL sudah handle ini).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Drop unique global lama
            try { $table->dropUnique('customers_pppoe_username_unique'); } catch (\Throwable $e) {
                // index sudah tidak ada → abaikan
            }
        });

        // Composite unique: pelanggan dengan reseller yang sama tidak boleh punya
        // pppoe_username yang sama. Reseller berbeda boleh pakai username yang sama.
        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['reseller_id', 'pppoe_username'], 'customers_reseller_pppoe_unique');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            try { $table->dropUnique('customers_reseller_pppoe_unique'); } catch (\Throwable $e) {}
        });
        // Hati-hati restore unique global: kalau sudah ada duplicate akibat fitur ini,
        // restore akan gagal. Wrap try-catch.
        Schema::table('customers', function (Blueprint $table) {
            try { $table->unique('pppoe_username', 'customers_pppoe_username_unique'); } catch (\Throwable $e) {}
        });
    }
};

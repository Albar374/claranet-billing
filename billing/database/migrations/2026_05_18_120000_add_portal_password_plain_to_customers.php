<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah kolom portal_password_plain — disimpan terenkripsi (Laravel encrypted cast)
 * agar admin & reseller bisa "show password" pelanggan di halaman detail tanpa harus
 * reset password setiap kali pelanggan lupa.
 *
 * Kolom utama `portal_password` tetap berisi hash bcrypt untuk verifikasi login.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'portal_password_plain')) {
                // Pakai text supaya muat hasil enkripsi (jauh lebih panjang dari plain).
                $table->text('portal_password_plain')->nullable()->after('portal_password');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'portal_password_plain')) {
                $table->dropColumn('portal_password_plain');
            }
        });
    }
};

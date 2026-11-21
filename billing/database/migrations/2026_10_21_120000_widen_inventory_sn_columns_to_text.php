<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SN barang disimpan sebagai string dipisah koma. Kolom `sn` dulu varchar(255)
 * → hanya muat ±15 SN ONT (16 karakter) per transaksi. Validasi form sudah
 * mengizinkan 2000 karakter, jadi barang masuk / penyerahan ONT dalam jumlah
 * banyak lolos validasi lalu GAGAL saat INSERT ("Data too long for column 'sn'",
 * STRICT_TRANS_TABLES) — dan karena stock_current sudah di-update lebih dulu,
 * mirror ke DB B sempat menulis stok baru sementara DB A di-rollback (A/B selisih).
 *
 * Ubah ke TEXT (tetap nullable). Tidak ada index pada kolom ini. Kedua DB (A & B)
 * karena tabel inventory di-mirror.
 */
return new class extends Migration
{
    private array $conns = ['mysql', 'mysql_b'];
    private array $tables = ['inventory_transactions', 'inventory_items'];

    public function up(): void
    {
        foreach ($this->conns as $c) {
            foreach ($this->tables as $table) {
                if (Schema::connection($c)->hasTable($table) && Schema::connection($c)->hasColumn($table, 'sn')) {
                    Schema::connection($c)->table($table, function (Blueprint $t) {
                        $t->text('sn')->nullable()->change();
                    });
                }
            }
        }
    }

    public function down(): void
    {
        // Sengaja tidak memotong data: kembali ke varchar(255) hanya aman bila
        // tak ada SN yang lebih panjang dari 255 karakter.
        foreach ($this->conns as $c) {
            foreach ($this->tables as $table) {
                if (Schema::connection($c)->hasTable($table) && Schema::connection($c)->hasColumn($table, 'sn')) {
                    Schema::connection($c)->table($table, function (Blueprint $t) {
                        $t->string('sn', 255)->nullable()->change();
                    });
                }
            }
        }
    }
};

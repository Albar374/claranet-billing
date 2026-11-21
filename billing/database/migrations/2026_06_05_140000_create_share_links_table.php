<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tabel share_links: kumpulan tombol "linktree-style" yang ditampilkan di
     * halaman public /links — bisa di-share ke mana saja sebagai landing page
     * mini berisi link-link penting (sosmed, brosur, paket, dll).
     */
    public function up(): void
    {
        Schema::create('share_links', function (Blueprint $table) {
            $table->id();
            $table->string('label', 100);                          // teks tombol
            $table->string('icon', 80)->nullable();                 // contoh: 'fa-brands fa-whatsapp'
            $table->string('url', 500);                             // tujuan link
            $table->string('color', 20)->nullable();                // warna utama (mis. 'blue', 'green'), null = default
            $table->boolean('target_blank')->default(true);         // buka tab baru
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_links');
    }
};

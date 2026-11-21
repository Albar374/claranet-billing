<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Template broadcast Qiscus yang bisa dikelola dari halaman Pengumuman.
 * Dipakai untuk broadcast WA (WABA/Qiscus) ke pelanggan berdasarkan target
 * (semua/isolir/dismantle/per-status) + filter zona.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcast_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);                                  // Label internal
            $table->string('qiscus_template_name', 150);                  // Nama template WABA di Qiscus
            $table->string('qiscus_template_namespace', 191)->nullable();
            $table->string('qiscus_language_code', 10)->default('id');
            $table->json('qiscus_template_params')->nullable();           // urutan nama variabel body
            $table->text('body')->nullable();                            // preview/isi teks (referensi)
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_templates');
    }
};

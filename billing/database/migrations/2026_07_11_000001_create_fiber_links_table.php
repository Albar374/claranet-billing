<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kabel fiber optik di Peta Jaringan — garis manual berwarna antara dua titik
 * infrastruktur (ODC/ODP/OLT/POP), bebas kombinasi (mis. ODP→ODP kaskade).
 * Waypoints (titik belok jalur kabel) disimpan di DB agar permanen & terlihat
 * sama oleh semua admin (menggantikan localStorage per-browser).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiber_links', function (Blueprint $table) {
            $table->id();
            $table->string('from_type', 10);              // odc|odp|olt|pop
            $table->unsignedBigInteger('from_id');
            $table->string('to_type', 10);
            $table->unsignedBigInteger('to_id');
            $table->string('color', 20)->default('#2563eb'); // hex warna kabel
            $table->string('label', 100)->nullable();        // nama kabel opsional
            $table->json('waypoints')->nullable();           // [[lat,lng], ...] termasuk kedua ujung
            $table->timestamps();
            $table->index(['from_type', 'from_id']);
            $table->index(['to_type', 'to_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiber_links');
    }
};

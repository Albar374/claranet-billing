<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * JB/Closure — titik sambungan kabel fiber (joint box) di Peta Jaringan.
 * Hanya hidup di peta (tanpa halaman CRUD sendiri); bisa jadi ujung kabel fiber.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('joint_boxes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('joint_boxes');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CCTV: grup kamera (id grup di mesin) yang boleh dilihat tiap user billing.
 * Tidak ada baris untuk user = boleh semua grup (allowedGroups kosong di token SSO).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cctv_user_groups')) return;

        Schema::create('cctv_user_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('group_id', 64);
            $table->timestamps();

            $table->unique(['user_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cctv_user_groups');
    }
};

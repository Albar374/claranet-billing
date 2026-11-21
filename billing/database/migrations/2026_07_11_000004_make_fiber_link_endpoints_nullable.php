<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kabel fiber bebas: tarik jalur dengan menitik poin di peta tanpa harus
 * berujung di ODP/ODC — ujung kabel (from/to) jadi nullable, jalur murni
 * dari waypoints (minimal 2 titik, divalidasi di controller).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiber_links', function (Blueprint $table) {
            $table->string('from_type', 10)->nullable()->change();
            $table->unsignedBigInteger('from_id')->nullable()->change();
            $table->string('to_type', 10)->nullable()->change();
            $table->unsignedBigInteger('to_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('fiber_links', function (Blueprint $table) {
            $table->string('from_type', 10)->nullable(false)->change();
            $table->unsignedBigInteger('from_id')->nullable(false)->change();
            $table->string('to_type', 10)->nullable(false)->change();
            $table->unsignedBigInteger('to_id')->nullable(false)->change();
        });
    }
};

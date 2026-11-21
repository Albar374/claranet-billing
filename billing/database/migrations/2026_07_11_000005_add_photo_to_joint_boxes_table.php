<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foto JB/Closure — selaras kolom photo di odcs/odps. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('joint_boxes', 'photo')) return;
        Schema::table('joint_boxes', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('joint_boxes', 'photo')) return;
        Schema::table('joint_boxes', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};

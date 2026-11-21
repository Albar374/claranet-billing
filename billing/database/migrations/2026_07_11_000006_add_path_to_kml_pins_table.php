<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Garis KML (LineString) — path [[lat,lng],...]. Null = pin titik biasa. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('kml_pins', 'path')) return;
        Schema::table('kml_pins', function (Blueprint $table) {
            $table->json('path')->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('kml_pins', 'path')) return;
        Schema::table('kml_pins', function (Blueprint $table) {
            $table->dropColumn('path');
        });
    }
};

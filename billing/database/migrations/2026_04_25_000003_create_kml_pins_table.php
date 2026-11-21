<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kml_pins', function (Blueprint $table) {
            $table->id();
            $table->string('layer', 100)->index();   // group by source file/layer name
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->decimal('latitude',  10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('color', 20)->nullable();   // optional, from KML <color> or user-set
            $table->string('icon', 100)->nullable();   // optional
            $table->string('source_file', 200)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kml_pins');
    }
};

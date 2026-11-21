<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_repair_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('repair_type_id')->constrained('repair_types')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['ticket_id', 'repair_type_id']);
        });

        // Copy existing single repair_type_id values into the pivot
        DB::table('tickets')
            ->whereNotNull('repair_type_id')
            ->orderBy('id')
            ->each(function ($row) {
                DB::table('ticket_repair_types')->insertOrIgnore([
                    'ticket_id'      => $row->id,
                    'repair_type_id' => $row->repair_type_id,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_repair_types');
    }
};

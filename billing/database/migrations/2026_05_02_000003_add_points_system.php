<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add points to repair_types (skip if column already exists)
        if (!Schema::hasColumn('repair_types', 'points')) {
            Schema::table('repair_types', function (Blueprint $table) {
                $table->unsignedTinyInteger('points')->default(0)->after('is_active');
            });
        }

        // Create point_logs table (skip if already exists)
        if (!Schema::hasTable('point_logs')) {
            Schema::create('point_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->nullableMorphs('pointable');
                $table->string('ticket_type', 20);
                $table->smallInteger('points');
                $table->string('description', 200)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('point_logs');
        Schema::table('repair_types', function (Blueprint $table) {
            $table->dropColumn('points');
        });
    }
};

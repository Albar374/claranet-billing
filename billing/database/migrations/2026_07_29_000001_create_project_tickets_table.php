<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_tickets')) {
            Schema::create('project_tickets', function (Blueprint $table) {
                $table->id();
                $table->string('project_number')->unique();
                $table->string('name');
                $table->string('client_name')->nullable();   // nama klien/pihak project (bebas)
                $table->string('location')->nullable();
                $table->text('description')->nullable();
                $table->string('priority')->default('medium'); // low|medium|high|critical
                $table->string('status')->default('open');     // open|in_progress|done|cancelled
                $table->date('start_date')->nullable();
                $table->date('target_date')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        // Pivot teknisi yang ditugaskan ke project (tanpa FK lintas-schema; index saja).
        if (! Schema::hasTable('project_ticket_technicians')) {
            Schema::create('project_ticket_technicians', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_ticket_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamps();
                $table->unique(['project_ticket_id', 'user_id'], 'proj_tech_unique');
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_ticket_technicians');
        Schema::dropIfExists('project_tickets');
    }
};

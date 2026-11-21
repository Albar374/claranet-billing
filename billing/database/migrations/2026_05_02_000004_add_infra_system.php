<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Link installation tickets to ODP
        if (!Schema::hasColumn('tickets', 'odp_id')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->foreignId('odp_id')->nullable()->after('customer_id')
                      ->constrained('odps')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('infra_update_requests')) Schema::create('infra_update_requests', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['odp', 'odc']);
            $table->unsignedBigInteger('record_id')->nullable(); // null = create new
            $table->enum('action', ['create', 'update']);
            $table->json('old_data')->nullable();
            $table->json('new_data');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('infra_update_requests');
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('odp_id');
        });
    }
};

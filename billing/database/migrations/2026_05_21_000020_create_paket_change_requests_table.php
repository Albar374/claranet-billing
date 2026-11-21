<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paket_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
            // entity_type: 'package' | 'profile' | 'pool'
            $table->string('entity_type', 20);
            // action: 'create' | 'update' | 'delete'
            $table->string('action', 10);
            // entity_id: target id (null saat create)
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('new_data')->nullable();
            $table->json('old_data')->nullable();
            $table->string('status', 20)->default('pending'); // pending/approved/rejected
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reseller_id', 'status']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paket_change_requests');
    }
};

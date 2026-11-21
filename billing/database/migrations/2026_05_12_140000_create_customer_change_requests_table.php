<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customer_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            // create | update | set_off | unset_off | set_inactive | set_active
            $table->string('request_type', 30);
            $table->json('old_data')->nullable();
            $table->json('new_data');
            // pending | approved | rejected
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();        // catatan reseller
            $table->text('admin_notes')->nullable();  // catatan admin saat approve/reject
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['reseller_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_change_requests');
    }
};

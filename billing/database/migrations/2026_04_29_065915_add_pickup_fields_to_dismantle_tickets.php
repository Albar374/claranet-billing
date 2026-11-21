<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('dismantle_tickets', function (Blueprint $table) {
            $table->timestamp('pickup_at')->nullable()->after('completed_at');
            $table->string('pickup_action')->nullable()->after('pickup_at'); // stok_saya | kembalikan_gudang
            $table->text('pickup_notes')->nullable()->after('pickup_action');
            $table->string('action_resolution')->nullable()->after('pickup_notes'); // approved | rejected
            $table->unsignedBigInteger('action_resolved_by')->nullable()->after('action_resolution');
            $table->timestamp('action_resolved_at')->nullable()->after('action_resolved_by');
            $table->text('action_resolution_notes')->nullable()->after('action_resolved_at');
            $table->foreign('action_resolved_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dismantle_tickets', function (Blueprint $table) {
            $table->dropForeign(['action_resolved_by']);
            $table->dropColumn([
                'pickup_at', 'pickup_action', 'pickup_notes',
                'action_resolution', 'action_resolved_by', 'action_resolved_at', 'action_resolution_notes'
            ]);
        });
    }
};

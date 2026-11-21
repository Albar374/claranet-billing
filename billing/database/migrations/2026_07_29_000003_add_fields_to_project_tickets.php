<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('project_tickets', 'type')) {
                $table->string('type')->default('umum')->after('name'); // umum|odp|odc
            }
            if (! Schema::hasColumn('project_tickets', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('location');
            }
            if (! Schema::hasColumn('project_tickets', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            foreach (['photo_1', 'photo_2', 'photo_3', 'photo_4', 'photo_5'] as $col) {
                if (! Schema::hasColumn('project_tickets', $col)) {
                    $table->string($col)->nullable();
                }
            }
        });

        // Rencana/kebutuhan barang project yang dipilih admin (bukan konsumsi stok).
        if (! Schema::hasTable('project_ticket_items')) {
            Schema::create('project_ticket_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_ticket_id');
                $table->unsignedBigInteger('inventory_item_id');
                $table->integer('qty')->default(1);
                $table->timestamps();
                $table->index('project_ticket_id');
                $table->index('inventory_item_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_ticket_items');
        Schema::table('project_tickets', function (Blueprint $table) {
            foreach (['type', 'latitude', 'longitude', 'photo_1', 'photo_2', 'photo_3', 'photo_4', 'photo_5'] as $col) {
                if (Schema::hasColumn('project_tickets', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

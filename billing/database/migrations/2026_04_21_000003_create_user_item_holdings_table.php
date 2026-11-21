<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_item_holdings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->integer('qty')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_item_holdings');
    }
};

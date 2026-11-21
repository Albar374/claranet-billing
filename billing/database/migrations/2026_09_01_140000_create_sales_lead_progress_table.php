<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan progres (follow-up) untuk tiap SalesLead. Ditampilkan sebagai timeline
 * di halaman Detail Lead; sales bisa mem-post progres kapan saja. Di-pin ke DB A
 * (mysql) mengikuti SalesLead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_lead_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_lead_id')->constrained('sales_leads')->cascadeOnDelete();
            $table->string('status', 30)->nullable();   // snapshot status lead saat progres dicatat
            $table->text('note');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['sales_lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_lead_progress');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BAYAR OTOMATIS: log pengingat "saldo kurang" (command wallet:autopay-reminder).
 * Unique (invoice_id, days_before) = anti-dobel: satu pengingat per invoice per hari-ke (H-3, H-1, …).
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wallet_autopay_reminders')) return;
        Schema::create('wallet_autopay_reminders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->index();
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedSmallInteger('days_before');
            $t->date('due_date')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->decimal('shortfall', 15, 2)->default(0);
            $t->timestamps();
            $t->unique(['invoice_id', 'days_before']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_autopay_reminders');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PERAWATAN BERKALA ASET — jadwal perawatan rutin aset jaringan.
 *  - maintenance_plans      : rencana per aset. Aset polimorfik ringan: asset_type pop|odc|odp|router|olt|other
 *                             + asset_id (null untuk "other") + asset_label (snapshot nama / teks bebas mis. "Genset POP A").
 *                             Interval interval_value × interval_unit (day|week|month). checklist = JSON template
 *                             [{label, require_photo, require_value, unit}]. Penanggung jawab: assigned_user_id ATAU
 *                             assigned_role (tim = nama role). next_due_at = jatuh tempo berikutnya.
 *  - maintenance_tasks      : tugas per jatuh tempo (dibuat maintenance:generate N hari sebelum due).
 *                             status pending → overdue (lewat due) → done | cancelled. Unik (plan_id, due_date) = idempotent.
 *  - maintenance_task_items : salinan checklist per tugas + hasil (ok|not_ok), nilai angka, foto, catatan,
 *                             ticket_id (tiket perbaikan untuk item "tidak ok").
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('maintenance_plans')) {
            Schema::create('maintenance_plans', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150);
                $t->string('asset_type', 20)->index();                 // pop | odc | odp | router | olt | other
                $t->unsignedBigInteger('asset_id')->nullable();
                $t->string('asset_label', 150)->nullable();
                $t->unsignedSmallInteger('interval_value')->default(1);
                $t->string('interval_unit', 10)->default('month');     // day | week | month
                $t->json('checklist')->nullable();
                $t->unsignedBigInteger('assigned_user_id')->nullable()->index();
                $t->string('assigned_role', 100)->nullable();
                $t->date('next_due_at')->nullable();
                $t->date('last_done_at')->nullable();
                $t->boolean('is_active')->default(true);
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['is_active', 'next_due_at']);
                $t->index(['asset_type', 'asset_id']);
            });
        }

        if (!Schema::hasTable('maintenance_tasks')) {
            Schema::create('maintenance_tasks', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('plan_id')->nullable();
                $t->string('title', 150);
                $t->string('asset_type', 20);
                $t->unsignedBigInteger('asset_id')->nullable();
                $t->string('asset_label', 150)->nullable();
                $t->date('due_date');
                $t->string('status', 20)->default('pending');          // pending | overdue | done | cancelled
                $t->unsignedBigInteger('assigned_user_id')->nullable()->index();
                $t->string('assigned_role', 100)->nullable();
                $t->unsignedSmallInteger('items_ok')->default(0);
                $t->unsignedSmallInteger('items_not_ok')->default(0);
                $t->text('notes')->nullable();
                $t->timestamp('notified_at')->nullable();
                $t->timestamp('overdue_notified_at')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->unsignedBigInteger('completed_by')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['plan_id', 'due_date']);
                $t->index(['status', 'due_date']);
                $t->index(['asset_type', 'asset_id']);
            });
        }

        if (!Schema::hasTable('maintenance_task_items')) {
            Schema::create('maintenance_task_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('task_id')->index();
                $t->unsignedSmallInteger('position')->default(0);
                $t->string('label', 200);
                $t->boolean('require_photo')->default(false);
                $t->boolean('require_value')->default(false);
                $t->string('value_unit', 20)->nullable();
                $t->string('result', 10)->nullable();                  // ok | not_ok
                $t->decimal('value', 14, 3)->nullable();
                $t->string('photo', 255)->nullable();
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('ticket_id')->nullable();
                $t->unsignedBigInteger('checked_by')->nullable();
                $t->timestamp('checked_at')->nullable();
                $t->timestamps();
                $t->index(['task_id', 'position']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_task_items');
        Schema::dropIfExists('maintenance_tasks');
        Schema::dropIfExists('maintenance_plans');
    }
};

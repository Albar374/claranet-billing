<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status Page & Insiden Gangguan Massal.
 *  - incidents            : insiden (judul, tingkat, status, global/area, estimasi selesai)
 *  - incident_areas       : area terdampak (zone | pop | olt | odc | odp)
 *  - incident_updates     : timeline update (status + pesan + progres broadcast WA)
 *  - incident_customers   : snapshot pelanggan terdampak (banner portal, broadcast, tautan tiket)
 *  - incident_tickets     : tiket gangguan yang ditautkan ke insiden (otomatis / manual)
 *  - credit_notes         : kompensasi (potongan invoice berikutnya / saldo)
 * Tanpa foreign key ke customers/tickets (data multi-perusahaan & aman saat hapus). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('incidents')) {
            Schema::create('incidents', function (Blueprint $t) {
                $t->id();
                $t->string('code', 30)->nullable()->index();
                $t->string('title', 200);
                $t->text('description')->nullable();
                $t->string('severity', 20)->default('major');        // minor | major | critical | maintenance
                $t->string('status', 20)->default('investigating');  // investigating | identified | monitoring | resolved
                $t->boolean('is_global')->default(false);
                $t->boolean('is_public')->default(true);
                $t->json('zone_ids')->nullable();                     // zona turunan (untuk status page)
                $t->unsignedInteger('affected_count')->default(0);
                $t->timestamp('started_at')->nullable();
                $t->timestamp('eta_at')->nullable();
                $t->timestamp('resolved_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->index(['status', 'started_at']);
            });
        }

        if (!Schema::hasTable('incident_areas')) {
            Schema::create('incident_areas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('incident_id')->index();
                $t->string('area_type', 10);                          // zone | pop | olt | odc | odp
                $t->unsignedBigInteger('area_id');
                $t->string('area_name', 150)->nullable();
                $t->index(['area_type', 'area_id']);
            });
        }

        if (!Schema::hasTable('incident_updates')) {
            Schema::create('incident_updates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('incident_id')->index();
                $t->string('status', 20);
                $t->text('message')->nullable();
                $t->boolean('notify_wa')->default(false);
                $t->unsignedInteger('wa_total')->default(0);
                $t->unsignedInteger('wa_sent')->default(0);
                $t->unsignedInteger('wa_failed')->default(0);
                $t->string('wa_state', 15)->nullable();              // queued | running | done | failed
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('incident_customers')) {
            Schema::create('incident_customers', function (Blueprint $t) {
                $t->unsignedBigInteger('incident_id');
                $t->unsignedBigInteger('customer_id');
                $t->primary(['incident_id', 'customer_id']);
                $t->index('customer_id');
            });
        }

        if (!Schema::hasTable('incident_tickets')) {
            Schema::create('incident_tickets', function (Blueprint $t) {
                $t->unsignedBigInteger('incident_id');
                $t->unsignedBigInteger('ticket_id');
                $t->string('linked_by', 10)->default('auto');        // auto | manual
                $t->timestamp('created_at')->nullable();
                $t->primary(['incident_id', 'ticket_id']);
                $t->index('ticket_id');
            });
        }

        if (!Schema::hasTable('credit_notes')) {
            Schema::create('credit_notes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('incident_id')->nullable()->index();
                $t->string('source', 30)->default('incident');       // incident | manual
                $t->unsignedSmallInteger('days')->default(0);
                $t->decimal('amount', 14, 2)->default(0);
                $t->decimal('remaining', 14, 2)->default(0);
                $t->string('method', 10)->default('invoice');        // invoice | wallet
                $t->string('status', 12)->default('pending');        // pending | applied | cancelled
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('applied_invoice_id')->nullable();
                $t->timestamp('applied_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['customer_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        foreach (['credit_notes', 'incident_tickets', 'incident_customers', 'incident_updates', 'incident_areas', 'incidents'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};

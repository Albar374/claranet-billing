<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RETENSI PELANGGAN:
 *  - churn_scores        : snapshot skor risiko berhenti per pelanggan aktif (dihitung ulang churn:score tiap malam).
 *  - churn_followups     : log tindak lanjut CS/owner (hubungi WA, tandai dihubungi, tiket cek jaringan, promo).
 *  - termination_credits : kredit sisa masa aktif saat pelanggan berhenti di tengah periode (menunggu keputusan admin).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('churn_scores')) {
            Schema::create('churn_scores', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->unique();
                $t->unsignedTinyInteger('score')->default(0);
                $t->string('level', 10)->default('rendah')->index(); // rendah | sedang | tinggi
                $t->json('reasons')->nullable();                      // [{code,text,points}]
                $t->timestamp('computed_at')->nullable();
                $t->timestamps();
                $t->index(['level', 'score']);
            });
        }

        if (!Schema::hasTable('churn_followups')) {
            Schema::create('churn_followups', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('action', 30);                             // contacted | wa | ticket | promo | note
                $t->string('note', 500)->nullable();
                $t->unsignedTinyInteger('score')->nullable();         // skor saat ditindaklanjuti
                $t->timestamps();
                $t->index(['customer_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('termination_credits')) {
            Schema::create('termination_credits', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('invoice_id')->nullable();
                $t->date('stop_date')->nullable();
                $t->date('period_start')->nullable();
                $t->date('period_end')->nullable();
                $t->unsignedSmallInteger('total_days')->default(0);
                $t->unsignedSmallInteger('days_unused')->default(0);
                $t->decimal('base_amount', 15, 2)->default(0);        // nominal dasar (dibayar − biaya admin)
                $t->decimal('amount', 15, 2)->default(0);
                $t->string('status', 20)->default('pending')->index(); // pending | credited | refunded_cash | rejected
                $t->unsignedBigInteger('wallet_transaction_id')->nullable();
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamps();
                $t->unique(['customer_id', 'invoice_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('termination_credits');
        Schema::dropIfExists('churn_followups');
        Schema::dropIfExists('churn_scores');
    }
};

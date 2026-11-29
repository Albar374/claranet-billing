<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AUDIT & ANTI-KECURANGAN — temuan (findings) hasil pemindaian berbasis aturan (audit:scan tiap jam).
 *  - rule_key    : aturan pemicu (discount_customer, discount_invoice, invoice_deleted, invoice_cancelled,
 *                  payment_cancelled, cash_spike, cash_after_hours, collector_shortfall, collector_undeposited,
 *                  reseller_setoran, missing_invoice, package_price_down, package_downgrade, duplicate_reference)
 *  - dedup_key   : rule|subjek|periode — UNIQUE, jadi pemindaian ulang tidak pernah menduplikasi temuan
 *  - subject_*   : model yang diperiksa (App\Models\Invoice + id, dst.), label snapshot
 *  - actor_*     : user pelaku (snapshot nama, karena users ada di DB A)
 *  - status      : open | ok (wajar) | ditindaklanjuti; reviewer + catatan
 *  - digested_at : sudah masuk ringkasan WA harian owner
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('audit_findings')) {
            Schema::create('audit_findings', function (Blueprint $t) {
                $t->id();
                $t->string('rule_key', 40)->index();
                $t->string('severity', 10)->default('medium');     // low | medium | high
                $t->string('dedup_key', 191)->unique();
                $t->string('subject_type', 150)->nullable();
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->string('subject_label', 190)->nullable();
                $t->unsignedBigInteger('customer_id')->nullable()->index();
                $t->unsignedBigInteger('actor_user_id')->nullable()->index();
                $t->string('actor_name', 150)->nullable();
                $t->decimal('amount', 15, 2)->nullable();
                $t->string('period', 20)->nullable();
                $t->string('title', 190);
                $t->json('details')->nullable();
                $t->timestamp('occurred_at')->nullable();
                $t->string('status', 20)->default('open');          // open | ok | ditindaklanjuti
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->string('reviewer_name', 150)->nullable();
                $t->text('review_note')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->timestamp('digested_at')->nullable();
                $t->timestamps();
                $t->index(['status', 'created_at']);
                $t->index(['rule_key', 'status']);
                $t->index(['subject_type', 'subject_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_findings');
    }
};
